<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Log;
use App\Core\Request;
use App\Services\Comms;
use App\Services\Twilio;
use App\Services\WhatsAppMeta;

/**
 * Webhooks for phone calls (Twilio Voice) and WhatsApp (Twilio or Meta).
 * Calls work turn by turn: the caller speaks, Twilio turns speech into text, the agent answers in a British voice.
 */
final class VoiceController
{
    private const MAX_TURNS = 30;

    // ------------------------------------------------------------ TwiML helpers

    private function twiml(string $inner): void
    {
        header('Content-Type: text/xml; charset=UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?><Response>' . $inner . '</Response>';
    }

    private function say(array $line, string $text): string
    {
        $voice = array_key_exists((string) $line['voice'], Twilio::VOICES) ? $line['voice'] : 'Polly.Amy-Neural';
        return '<Say voice="' . Twilio::x($voice) . '" language="en-GB">' . Twilio::x($text) . '</Say>';
    }

    private function gather(array $line, int $convId, string $prompt, int $silence = 0): string
    {
        $action = url('/voice/turn?c=' . $convId . ($silence ? '&s=' . $silence : ''));
        return '<Gather input="speech" action="' . Twilio::x($action) . '" method="POST" language="en-GB" speechTimeout="auto" speechModel="phone_call" timeout="6" actionOnEmptyResult="true">'
            . $this->say($line, $prompt) . '</Gather>';
    }

    private function guard(): bool
    {
        if (!Twilio::validRequest()) {
            http_response_code(403);
            Log::error('Twilio webhook with a bad signature: ' . ($_SERVER['REQUEST_URI'] ?? ''));
            echo 'Forbidden';
            return false;
        }
        return true;
    }

    private function conv(): ?array
    {
        $id = (int) Request::query('c');
        $sid = (string) ($_POST['CallSid'] ?? '');
        $c = $id ? DB::first('SELECT * FROM conversations WHERE id = ?', [$id]) : null;
        if (!$c && $sid !== '') {
            $c = DB::first('SELECT * FROM conversations WHERE call_sid = ? ORDER BY id DESC LIMIT 1', [$sid]);
        }
        if ($c && $sid !== '' && $c['call_sid'] && $c['call_sid'] !== $sid) {
            return null;
        }
        return $c;
    }

    // ------------------------------------------------------------ calls

    /** Someone rings a number assigned to Grace or Max. */
    public function inbound(): void
    {
        if (!$this->guard()) {
            return;
        }
        $line = Comms::lineByNumber((string) ($_POST['To'] ?? ''), 'voice');
        if (!$line) {
            $this->twiml('<Say voice="Polly.Amy-Neural" language="en-GB">Sorry, this number is not in service.</Say><Hangup/>');
            return;
        }
        $agent = Comms::agentOf($line);
        $from = Comms::phone((string) ($_POST['From'] ?? '')) ?: (string) ($_POST['From'] ?? 'unknown');
        $conv = Comms::conversation($line, $from, 'in', (string) ($_POST['CallSid'] ?? ''));
        $transfer = Comms::phone((string) $line['transfer_number']);
        if (($why = \App\Services\AgentControl::blocked((string) $line['owner_type'], (int) $line['owner_id'], (int) $line['agent_id'])) !== null) {
            Comms::add($conv, 'note', $why . ' The call was ' . ($transfer ? 'put through to your team.' : 'not answered by the agent.'));
            $this->twiml($transfer ? '<Dial callerId="' . Twilio::x((string) $line['number']) . '">' . Twilio::x($transfer) . '</Dial>' : $this->say($line, 'Sorry, we cannot take your call right now. Please try again later.') . '<Hangup/>');
            return;
        }
        if (Comms::allowance($line)['left'] <= 0) {
            Comms::add($conv, 'note', 'Monthly call minutes used up: the call was ' . ($transfer ? 'put through to your team.' : 'not answered by the agent.'));
            $this->twiml($transfer ? '<Dial callerId="' . Twilio::x((string) $line['number']) . '">' . Twilio::x($transfer) . '</Dial>' : $this->say($line, 'Sorry, we cannot take your call right now. Please try again later.') . '<Hangup/>');
            return;
        }
        $open = Comms::opening($line, $agent);
        Comms::add($conv, 'out', $open);
        $record = (int) $line['record_calls'] ? '<Say voice="' . Twilio::x((string) $line['voice']) . '" language="en-GB">This call may be recorded.</Say>' : '';
        $this->twiml($record . $this->gather($line, (int) $conv['id'], $open));
        if ((int) $line['record_calls'] && !empty($_POST['CallSid'])) {
            $this->startRecording((string) $_POST['CallSid'], (int) $conv['id']);
        }
    }

    private function startRecording(string $callSid, int $convId): void
    {
        try {
            \App\Core\Http::request('POST', rtrim(\App\Core\Settings::get('twilio_api_base', 'https://api.twilio.com'), '/') . '/2010-04-01/Accounts/' . rawurlencode(Twilio::sid()) . '/Calls/' . rawurlencode($callSid) . '/Recordings.json',
                ['Authorization: Basic ' . base64_encode(Twilio::sid() . ':' . \App\Core\Crypt::decrypt(\App\Core\Settings::get('twilio_token'))), 'Content-Type: application/x-www-form-urlencoded'],
                http_build_query(['RecordingStatusCallback' => url('/voice/recording?c=' . $convId)]), 10);
        } catch (\Throwable $e) {
            Log::error('Recording: ' . $e->getMessage());
        }
    }

    /** Max's outbound call is answered (by a person or a voicemail). */
    public function outbound(): void
    {
        if (!$this->guard()) {
            return;
        }
        $conv = $this->conv();
        $line = $conv ? DB::first('SELECT * FROM comm_lines WHERE id = ?', [$conv['line_id']]) : null;
        if (!$conv || !$line) {
            $this->twiml('<Hangup/>');
            return;
        }
        $agent = Comms::agentOf($line);
        [$campaign, $contact] = $this->campaignOf($conv);
        $answeredBy = (string) ($_POST['AnsweredBy'] ?? '');
        if (str_starts_with($answeredBy, 'machine') || $answeredBy === 'fax') {
            DB::update('conversations', ['outcome' => 'voicemail'], 'id = :id', ['id' => $conv['id']]);
            $biz = trim((string) $line['business_name']) ?: 'us';
            $msg = "Hello, this is {$agent['name']}, a virtual assistant calling for $biz. Sorry we missed you. We'll try again another time.";
            Comms::add($conv, 'out', $msg);
            $this->twiml($answeredBy === 'fax' ? '<Hangup/>' : '<Pause length="1"/>' . $this->say($line, $msg) . '<Hangup/>');
            return;
        }
        $open = Comms::opening($line, $agent, $campaign, $contact);
        Comms::add($conv, 'out', $open);
        $this->twiml($this->gather($line, (int) $conv['id'], $open));
    }

    private function campaignOf(array $conv): array
    {
        if (!$conv['campaign_contact_id']) {
            return [null, null];
        }
        $contact = DB::first('SELECT * FROM campaign_contacts WHERE id = ?', [$conv['campaign_contact_id']]);
        $campaign = $contact ? DB::first('SELECT * FROM call_campaigns WHERE id = ?', [$contact['campaign_id']]) : null;
        return [$campaign, $contact];
    }

    /** The caller has spoken (or stayed silent): the agent answers. */
    public function turn(): void
    {
        if (!$this->guard()) {
            return;
        }
        $conv = $this->conv();
        $line = $conv ? DB::first('SELECT * FROM comm_lines WHERE id = ?', [$conv['line_id']]) : null;
        if (!$conv || !$line) {
            $this->twiml('<Hangup/>');
            return;
        }
        $heard = trim((string) ($_POST['SpeechResult'] ?? ''));
        $silence = (int) Request::query('s');
        if ($heard === '') {
            if ($silence >= 1) {
                Comms::add($conv, 'note', 'The caller went quiet, so the call was ended.');
                $this->twiml($this->say($line, 'I can\'t hear anything, so I\'ll say goodbye for now. Thank you for calling.') . '<Hangup/>');
                return;
            }
            $this->twiml($this->gather($line, (int) $conv['id'], 'Sorry, I didn\'t catch that. Could you say it again?', $silence + 1));
            return;
        }
        Comms::add($conv, 'in', $heard);
        DB::run('UPDATE conversations SET turns = turns + 1 WHERE id = ?', [$conv['id']]);
        $agent = Comms::agentOf($line);
        [$campaign, $contact] = $this->campaignOf($conv);
        if ((int) $conv['turns'] + 1 >= self::MAX_TURNS) {
            $bye = 'Thank you, I have all I need. A member of the team will follow up. Goodbye.';
            Comms::add($conv, 'out', $bye);
            $this->twiml($this->say($line, $bye) . '<Hangup/>');
            return;
        }
        $r = Comms::voiceTurn($line, $conv, $agent, $campaign, $contact);
        $set = [];
        if ($r['name'] !== '' && !$conv['contact_name']) {
            $set['contact_name'] = $r['name'];
        }
        if ($r['outcome'] !== '') {
            $set['outcome'] = $r['outcome'];
        }
        Comms::add($conv, 'out', $r['say']);
        $caller = $conv['direction'] === 'in' ? Comms::phone((string) ($_POST['From'] ?? '')) : (string) $conv['contact'];
        switch ($r['action']) {
            case 'transfer':
                $set['outcome'] = 'transferred';
                DB::update('conversations', $set, 'id = :id', ['id' => $conv['id']]);
                Comms::add($conv, 'note', 'Put through to ' . $line['transfer_number'] . '.');
                $this->twiml($this->say($line, $r['say']) . '<Dial callerId="' . Twilio::x((string) $line['number']) . '" timeout="25">' . Twilio::x(Comms::phone((string) $line['transfer_number'])) . '</Dial>'
                    . $this->say($line, 'Sorry, no one could answer. I\'ve passed your details to the team and they will call you back. Goodbye.') . '<Hangup/>');
                return;
            case 'end':
                $set['outcome'] = $set['outcome'] ?? 'completed';
                if ($set['outcome'] === 'opted_out') {
                    Comms::optOut($line, (string) $conv['contact']);
                }
                DB::update('conversations', $set, 'id = :id', ['id' => $conv['id']]);
                $this->twiml($this->say($line, $r['say']) . '<Hangup/>');
                return;
            case 'send_link':
                if ($caller !== '') {
                    try {
                        Twilio::message((string) $line['number'], $caller, (trim((string) $line['business_name']) ?: 'Booking') . ': book a time here ' . trim((string) $line['booking_link']));
                        Comms::add($conv, 'note', 'Booking link sent by text to ' . $caller . '.');
                        $set['outcome'] = $set['outcome'] ?? 'booked';
                    } catch (\Throwable $e) {
                        Comms::add($conv, 'note', 'Could not text the booking link: ' . $e->getMessage());
                    }
                }
                break;
        }
        if ($set) {
            DB::update('conversations', $set, 'id = :id', ['id' => $conv['id']]);
        }
        $this->twiml($this->gather($line, (int) $conv['id'], $r['say']));
    }

    /** Twilio reports the call has ended: write the summary and email it. */
    public function status(): void
    {
        if (!$this->guard()) {
            return;
        }
        $status = (string) ($_POST['CallStatus'] ?? '');
        $conv = $this->conv();
        if ($conv && in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            try {
                Comms::finishCall($conv, (int) ($_POST['CallDuration'] ?? 0), $status);
            } catch (\Throwable $e) {
                Log::error('Call status: ' . $e->getMessage());
            }
        }
        $this->twiml('');
    }

    public function recording(): void
    {
        if (!$this->guard()) {
            return;
        }
        $conv = $this->conv();
        if ($conv && !empty($_POST['RecordingUrl'])) {
            DB::update('conversations', ['recording_url' => (string) $_POST['RecordingUrl']], 'id = :id', ['id' => $conv['id']]);
        }
        $this->twiml('');
    }

    // ------------------------------------------------------------ WhatsApp

    /** WhatsApp messages through Twilio. */
    public function whatsappTwilio(): void
    {
        if (!$this->guard()) {
            return;
        }
        $from = (string) ($_POST['From'] ?? '');
        if (!str_starts_with($from, 'whatsapp:')) {
            $this->twiml(''); // a plain text message to a phone number: not handled
            return;
        }
        $line = Comms::lineByNumber((string) ($_POST['To'] ?? ''), 'whatsapp');
        if (!$line) {
            $this->twiml('');
            return;
        }
        $media = [];
        for ($i = 0; $i < min(10, (int) ($_POST['NumMedia'] ?? 0)); $i++) {
            if (!empty($_POST['MediaUrl' . $i])) {
                $media[] = ['twilio', (string) $_POST['MediaUrl' . $i]];
            }
        }
        $this->twiml('');
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        self::incoming($line, Comms::phone($from), (string) ($_POST['ProfileName'] ?? ''), (string) ($_POST['Body'] ?? ''), $media);
    }

    /** Meta checks the webhook address once when you add it. */
    public function metaVerify(): void
    {
        header('Content-Type: text/plain');
        if (Request::query('hub_mode') === 'subscribe' && hash_equals(WhatsAppMeta::verifyToken(), Request::query('hub_verify_token'))) {
            echo Request::query('hub_challenge');
            return;
        }
        http_response_code(403);
        echo 'Forbidden';
    }

    /** WhatsApp messages through Meta's Cloud API. */
    public function metaWebhook(): void
    {
        $payload = (string) file_get_contents('php://input');
        if (!WhatsAppMeta::validSignature($payload)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        echo 'OK';
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $data = json_decode($payload, true) ?: [];
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $ch) {
                $v = (array) ($ch['value'] ?? []);
                $phoneId = (string) ($v['metadata']['phone_number_id'] ?? '');
                $line = $phoneId !== '' ? DB::first("SELECT * FROM comm_lines WHERE meta_phone_id = ? AND channel = 'whatsapp' AND active = 1 LIMIT 1", [$phoneId]) : null;
                if (!$line) {
                    continue;
                }
                $names = [];
                foreach ((array) ($v['contacts'] ?? []) as $ct) {
                    $names[(string) ($ct['wa_id'] ?? '')] = (string) ($ct['profile']['name'] ?? '');
                }
                foreach ((array) ($v['messages'] ?? []) as $m) {
                    $type = (string) ($m['type'] ?? '');
                    $text = (string) ($m['text']['body'] ?? $m[$type]['caption'] ?? ($type === 'button' ? ($m['button']['text'] ?? '') : ''));
                    $media = [];
                    if (in_array($type, ['image', 'document', 'audio', 'video', 'sticker'], true) && !empty($m[$type]['id'])) {
                        $media[] = ['meta', (string) $m[$type]['id']];
                    }
                    self::incoming($line, Comms::phone((string) ($m['from'] ?? '')), $names[(string) ($m['from'] ?? '')] ?? '', $text, $media);
                }
            }
        }
    }

    /** Save what the customer sent, then let Brian reply (unless a person has taken over). */
    public static function incoming(array $line, string $contact, string $name, string $text, array $media): void
    {
        if ($contact === '') {
            return;
        }
        $isNew = !DB::value("SELECT 1 FROM conversations WHERE line_id = ? AND contact = ? AND status <> 'closed'", [$line['id'], $contact]);
        $conv = Comms::conversation($line, $contact, 'in');
        if ($name !== '' && !$conv['contact_name']) {
            DB::update('conversations', ['contact_name' => mb_substr($name, 0, 150)], 'id = :id', ['id' => $conv['id']]);
            $conv['contact_name'] = $name;
        }
        $files = [];
        foreach ($media as [$src, $ref]) {
            try {
                $m = $src === 'twilio' ? Twilio::media($ref) : WhatsAppMeta::media($line, $ref);
                if ($m['status'] < 300 && ($saved = Comms::storeMedia((int) $conv['id'], $m['body'], $m['type']))) {
                    $files[] = $saved;
                }
            } catch (\Throwable $e) {
                Log::error('WhatsApp media: ' . $e->getMessage());
            }
        }
        Comms::add($conv, 'in', $text, $files ?: null);
        $agent = Comms::agentOf($line);
        $link = Comms::link($line, (int) $conv['id']);
        $who = trim(($conv['contact_name'] ?: '') . ' ' . $contact);

        if ($conv['status'] === 'handover' || !(int) $line['active']) {
            if (!$conv['notified_at'] || strtotime((string) $conv['notified_at']) < time() - 1800) {
                DB::update('conversations', ['notified_at' => now()], 'id = :id', ['id' => $conv['id']]);
                Comms::notify($line, 'New WhatsApp message from ' . $who, 'A customer is waiting for your reply', ['From' => $who], $text, $link);
            }
            return;
        }
        if (($why = \App\Services\AgentControl::blocked((string) $line['owner_type'], (int) $line['owner_id'], (int) $line['agent_id'])) !== null) {
            DB::update('conversations', ['status' => 'handover'], 'id = :id', ['id' => $conv['id']]);
            Comms::add($conv, 'note', $why . ' Please answer this one yourself.');
            Comms::notify($line, 'WhatsApp message needs you: ' . $who, $agent['name'] . ' is not replying right now', ['From' => $who], $text, $link);
            return;
        }
        if (Comms::allowance($line)['left'] <= 0) {
            DB::update('conversations', ['status' => 'handover'], 'id = :id', ['id' => $conv['id']]);
            Comms::add($conv, 'note', 'Monthly replies used up, so ' . $agent['name'] . ' did not reply. Please answer this one yourself.');
            Comms::notify($line, 'WhatsApp message needs you: ' . $who, $agent['name'] . '\'s replies for this month are used up', ['From' => $who], $text, $link);
            return;
        }
        try {
            $r = Comms::chatTurn($line, $conv, $agent);
        } catch (\Throwable $e) {
            Log::error('WhatsApp AI: ' . $e->getMessage());
            $r = ['reply' => '', 'handover' => true, 'reason' => 'The assistant could not answer', 'name' => ''];
        }
        if ($r['name'] !== '' && !$conv['contact_name']) {
            DB::update('conversations', ['contact_name' => $r['name']], 'id = :id', ['id' => $conv['id']]);
        }
        if ($r['reply'] !== '') {
            self::send($line, $conv, $r['reply'], null);
            Comms::addUsage($line, 1);
        }
        if ($r['handover']) {
            DB::update('conversations', ['status' => 'handover', 'notified_at' => now()], 'id = :id', ['id' => $conv['id']]);
            Comms::add($conv, 'note', 'Handed over to the team: ' . ($r['reason'] ?: 'needs a person') . '.');
            Comms::notify($line, 'WhatsApp: ' . $who . ' needs a person', $agent['name'] . ' handed a conversation to you', ['From' => $who, 'Why' => $r['reason']], $text, $link);
        } elseif ($isNew) {
            DB::update('conversations', ['notified_at' => now()], 'id = :id', ['id' => $conv['id']]);
            Comms::notify($line, 'New WhatsApp enquiry from ' . $who, $agent['name'] . ' is answering a new enquiry', ['From' => $who], $text . ($r['reply'] !== '' ? "\n\n" . $agent['name'] . ' replied: ' . $r['reply'] : ''), $link);
        }
    }

    /** Send a WhatsApp message on a line and keep a copy in the conversation. */
    public static function send(array $line, array $conv, string $text, ?string $by): bool
    {
        $error = null;
        try {
            if ($line['provider'] === 'meta') {
                WhatsAppMeta::send($line, (string) $conv['contact'], $text);
            } else {
                Twilio::message('whatsapp:' . $line['number'], 'whatsapp:' . $conv['contact'], $text);
            }
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 250);
            Log::error('WhatsApp send: ' . $error);
        }
        Comms::add($conv, $by ? 'staff' : 'out', $text, null, $by, $error);
        return $error === null;
    }
}
