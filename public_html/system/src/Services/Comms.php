<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/**
 * Shared engine for Brian (WhatsApp), Grace (AI receptionist) and Max (call centre):
 * lines, conversations, AI replies, summaries, alerts, usage and the do-not-call list.
 */
final class Comms
{
    public const KINDS = ['whatsapp' => 'whatsapp', 'receptionist' => 'voice', 'call_centre' => 'voice'];
    public const OUTCOMES = [
        'interested' => 'Interested', 'callback' => 'Call back', 'booked' => 'Booked or confirmed', 'message' => 'Message taken',
        'not_interested' => 'Not interested', 'opted_out' => 'Asked not to be called', 'wrong_number' => 'Wrong number',
        'no_answer' => 'No answer', 'voicemail' => 'Voicemail', 'transferred' => 'Put through', 'completed' => 'Completed', 'failed' => 'Call failed',
    ];

    // ------------------------------------------------------------ lines

    public static function line(string $ownerType, int $ownerId, array $agent): array
    {
        $l = DB::first('SELECT * FROM comm_lines WHERE owner_type = ? AND owner_id = ? AND agent_id = ?', [$ownerType, $ownerId, $agent['id']]);
        if ($l) {
            return $l;
        }
        $channel = self::KINDS[$agent['kind']] ?? 'voice';
        $id = DB::insert('comm_lines', [
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agent['id'], 'channel' => $channel,
            'provider' => 'twilio', 'voice' => $agent['kind'] === 'call_centre' ? 'Polly.Brian-Neural' : 'Polly.Amy-Neural',
            'active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($ownerType === 'customer') {
            // Tell our team a customer needs a number.
            $c = DB::first('SELECT name, company, email FROM customers WHERE id = ?', [$ownerId]);
            $to = Settings::get('notify_email') ?: Settings::get('contact_email');
            if ($c && $to !== '') {
                try {
                    Mailer::send($to, 'Number needed: ' . $agent['name'] . ' for ' . ($c['company'] ?: $c['name']), View::render('emails/comms', [
                        'heading' => ($c['company'] ?: $c['name']) . ' has started using ' . $agent['name'],
                        'rows' => ['Customer' => trim($c['name'] . ', ' . $c['email'], ', '), 'Agent' => agent_title($agent['name'], $agent['role'])],
                        'text' => 'Give them a ' . ($channel === 'whatsapp' ? 'WhatsApp' : 'phone') . ' number in Admin > Phone numbers.',
                        'link' => url('/admin/numbers'), 'agent' => $agent,
                    ]));
                } catch (\Throwable $e) {
                    Log::error('Number alert: ' . $e->getMessage());
                }
            }
        }
        return DB::first('SELECT * FROM comm_lines WHERE id = ?', [$id]);
    }

    public static function lineByNumber(string $number, string $channel): ?array
    {
        $n = self::phone($number);
        return $n === '' ? null : DB::first('SELECT * FROM comm_lines WHERE number = ? AND channel = ? AND active = 1 ORDER BY id LIMIT 1', [$n, $channel]);
    }

    public static function agentOf(array $line): array
    {
        return Catalog::agentById((int) $line['agent_id']) ?? ['name' => 'Assistant', 'role' => 'Assistant', 'kind' => 'receptionist', 'instructions' => '', 'id' => 0];
    }

    public static function ownerKey(array $line): string
    {
        return $line['owner_type'] === 'internal' ? 'internal' : 'c' . (int) $line['owner_id'];
    }

    /** UK-friendly: "07700 900123" → "+447700900123". Empty string when it is not a phone number. */
    public static function phone(string $raw): string
    {
        $n = preg_replace('/[^0-9+]/', '', preg_replace('/^(whatsapp|tel|sms):/i', '', trim($raw)));
        if (str_starts_with($n, '00')) {
            $n = '+' . substr($n, 2);
        } elseif (str_starts_with($n, '0')) {
            $n = '+44' . substr($n, 1);
        } elseif ($n !== '' && $n[0] !== '+') {
            $n = '+' . $n;
        }
        return preg_match('/^\+[1-9]\d{7,14}$/', $n) ? $n : '';
    }

    // ------------------------------------------------------------ limits and usage

    /** Monthly allowance for a line: minutes for calls, replies for WhatsApp. */
    public static function allowance(array $line): array
    {
        $metric = $line['channel'] === 'whatsapp' ? 'wa_messages' : 'call_minutes';
        $limitKey = $line['channel'] === 'whatsapp' ? 'messages_per_month' : 'minutes_per_month';
        $used = Entitlements::usage(self::ownerKey($line), $metric . ':' . $line['agent_id']);
        if ($line['owner_type'] === 'internal') {
            return ['used' => $used, 'limit' => 0, 'left' => PHP_INT_MAX, 'metric' => $metric];
        }
        $lim = Entitlements::forAgent((int) $line['owner_id'], (int) $line['agent_id']);
        if (!$lim) {
            return ['used' => $used, 'limit' => 0, 'left' => 0, 'metric' => $metric];
        }
        $limit = (int) ($lim[$limitKey] ?? ($line['channel'] === 'whatsapp' ? 500 : 300));
        return ['used' => $used, 'limit' => $limit, 'left' => max(0, $limit - $used), 'metric' => $metric];
    }

    public static function addUsage(array $line, int $n): void
    {
        if ($n > 0) {
            Entitlements::addUsage(self::ownerKey($line), ($line['channel'] === 'whatsapp' ? 'wa_messages' : 'call_minutes') . ':' . $line['agent_id'], $n);
        }
    }

    // ------------------------------------------------------------ do not call

    public static function optOut(array $line, string $phone): void
    {
        $p = self::phone($phone);
        if ($p !== '' && !self::optedOut($line, $p)) {
            DB::insert('opt_outs', ['owner_key' => self::ownerKey($line), 'phone' => $p, 'created_at' => now()]);
        }
    }

    public static function optedOut(array $line, string $phone): bool
    {
        return (bool) DB::value('SELECT 1 FROM opt_outs WHERE owner_key = ? AND phone = ?', [self::ownerKey($line), self::phone($phone)]);
    }

    // ------------------------------------------------------------ conversations

    public static function conversation(array $line, string $contact, string $direction = 'in', ?string $callSid = null): array
    {
        if ($line['channel'] === 'whatsapp') {
            $c = DB::first("SELECT * FROM conversations WHERE line_id = ? AND contact = ? AND status <> 'closed' ORDER BY id DESC LIMIT 1", [$line['id'], $contact]);
            if ($c) {
                return $c;
            }
        }
        $id = DB::insert('conversations', ['line_id' => $line['id'], 'channel' => $line['channel'], 'direction' => $direction, 'contact' => $contact,
            'status' => 'open', 'call_sid' => $callSid, 'last_at' => now(), 'created_at' => now()]);
        return DB::first('SELECT * FROM conversations WHERE id = ?', [$id]);
    }

    public static function add(array $conv, string $role, string $body, ?array $media = null, ?string $by = null, ?string $error = null): void
    {
        DB::insert('conv_messages', ['conversation_id' => $conv['id'], 'role' => $role, 'body' => $body, 'media' => $media ? json_encode($media) : null, 'sent_by' => $by, 'error' => $error, 'created_at' => now()]);
        $set = ['last_at' => now()];
        if ($role === 'in') {
            $set['last_in_at'] = now();
        }
        DB::update('conversations', $set, 'id = :id', ['id' => $conv['id']]);
    }

    public static function messages(int $convId): array
    {
        return DB::select('SELECT * FROM conv_messages WHERE conversation_id = ? ORDER BY id', [$convId]);
    }

    private static function transcript(int $convId, string $themLabel, string $usLabel, int $last = 30): string
    {
        $rows = array_slice(self::messages($convId), -$last);
        $out = [];
        foreach ($rows as $m) {
            if ($m['role'] === 'note') {
                continue;
            }
            $who = $m['role'] === 'in' ? $themLabel : ($m['role'] === 'staff' ? 'Team member' : $usLabel);
            $media = $m['media'] ? ' [sent ' . count((array) json_decode((string) $m['media'], true)) . ' file(s)]' : '';
            $out[] = $who . ': ' . trim((string) $m['body']) . $media;
        }
        return implode("\n", $out);
    }

    // ------------------------------------------------------------ the AI

    private static function brief(array $line, array $agent): string
    {
        $biz = trim((string) $line['business_name']) ?: 'the business';
        $parts = ["Business: $biz."];
        foreach (['about' => 'About the business', 'hours' => 'Opening hours', 'faqs' => 'Approved answers (use these, word for word where possible)', 'rules' => 'Topics you must NOT handle yourself: hand over to a person'] as $k => $label) {
            if (trim((string) $line[$k]) !== '') {
                $parts[] = "$label:\n" . trim((string) $line[$k]);
            }
        }
        if (trim((string) ($agent['instructions'] ?? '')) !== '') {
            $parts[] = "Extra instructions from the business:\n" . trim((string) $agent['instructions']);
        }
        return implode("\n\n", $parts);
    }

    private const SAFETY = "Never invent facts, prices, availability, deadlines or promises: if you do not know, say a member of the team will confirm. "
        . "Never give legal, tax, medical or financial advice. Never ask for card details, passwords or bank details. Use British English.";

    /** One reply on a phone call. @return array{say:string, action:string, outcome:string, name:string, reason:string} */
    public static function voiceTurn(array $line, array $conv, array $agent, ?array $campaign = null, ?array $contact = null): array
    {
        $biz = trim((string) $line['business_name']) ?: 'the business';
        $canTransfer = self::phone((string) $line['transfer_number']) !== '';
        $canLink = trim((string) $line['booking_link']) !== '';
        $system = "You are {$agent['name']}, a virtual assistant ({$agent['role']}) speaking on the phone for $biz. "
            . 'This is a live phone call: reply in one or two short spoken sentences (under 45 words). No lists, no web addresses, no emojis. Ask one question at a time. '
            . self::SAFETY . "\n\n" . self::brief($line, $agent) . "\n\n"
            . ($campaign
                ? "You made this call. Purpose of the call:\n" . trim((string) $campaign['goal']) . "\nPerson: " . ($contact['name'] ?? 'unknown') . ($contact && trim((string) $contact['notes']) !== '' ? "\nNotes about them: " . $contact['notes'] : '')
                    . "\nIf it is a bad time, offer to call back and end politely. If they say they do not want calls, apologise, confirm they will not be called again and end (outcome opted_out). If it is the wrong person, apologise and end (outcome wrong_number).\n"
                : "You are answering an incoming call. Find out who is calling and why. Take their name and the best number to call back if a person needs to follow up.\n")
            . ($canTransfer ? "If the caller asks for a person, or the topic is urgent or on the hand-over list, use action \"transfer\".\n" : "No one is available to take calls now: take a message instead of transferring.\n")
            . ($canLink ? "If they want to book an appointment, offer to text them a booking link and use action \"send_link\" when they agree.\n" : '')
            . "When the conversation is finished, say a short goodbye and use action \"end\".\n\n"
            . 'Reply as JSON: {"say": "what you say next", "action": "continue|transfer|send_link|end", "outcome": "' . implode('|', array_keys(self::OUTCOMES)) . ' (only when ending)", "name": "caller\'s name if known", "reason": "why they called, a few words"}';
        $prompt = "Call so far:\n" . self::transcript((int) $conv['id'], $campaign ? 'Person' : 'Caller', $agent['name']) . "\n\nWhat do you say next?";
        try {
            $r = AI::as('voice', fn() => AI::json($system, $prompt, 400), true, $line);
        } catch (\Throwable $e) {
            Log::error('Voice AI: ' . $e->getMessage());
            $r = ['say' => $canTransfer ? 'Sorry, I am having trouble hearing you. Let me put you through to the team.' : 'Sorry, I am having a technical problem. Please call back shortly, or leave your name and number after this and the team will call you.', 'action' => $canTransfer ? 'transfer' : 'end', 'outcome' => 'failed'];
        }
        $action = in_array($r['action'] ?? '', ['continue', 'transfer', 'send_link', 'end'], true) ? $r['action'] : 'continue';
        if ($action === 'transfer' && !$canTransfer) {
            $action = 'continue';
        }
        if ($action === 'send_link' && !$canLink) {
            $action = 'continue';
        }
        return [
            'say' => trim((string) ($r['say'] ?? '')) ?: 'Sorry, could you say that again?',
            'action' => $action,
            'outcome' => isset(self::OUTCOMES[$r['outcome'] ?? '']) ? (string) $r['outcome'] : '',
            'name' => mb_substr(trim((string) ($r['name'] ?? '')), 0, 150),
            'reason' => mb_substr(trim((string) ($r['reason'] ?? '')), 0, 200),
        ];
    }

    /** The first words on a call. */
    public static function opening(array $line, array $agent, ?array $campaign = null, ?array $contact = null): string
    {
        $biz = trim((string) $line['business_name']) ?: 'us';
        if ($campaign) {
            $who = trim((string) ($contact['name'] ?? ''));
            return ($who !== '' ? "Hello, is that $who? " : 'Hello. ') . "This is {$agent['name']}, a virtual assistant calling for $biz. Is now a good time for a quick word?";
        }
        $g = trim((string) $line['greeting']);
        return $g !== '' ? $g : "Hello, you've reached $biz. I'm {$agent['name']}, the virtual assistant. How can I help?";
    }

    /** One reply on WhatsApp. @return array{reply:string, handover:bool, reason:string, name:string} */
    public static function chatTurn(array $line, array $conv, array $agent): array
    {
        $biz = trim((string) $line['business_name']) ?: 'the business';
        $system = "You are {$agent['name']}, the WhatsApp assistant for $biz. Reply like a helpful person on WhatsApp: short, warm, clear, under 80 words, no headings. "
            . 'Say you are a virtual assistant if asked or in your first reply. ' . self::SAFETY . "\n\n" . self::brief($line, $agent) . "\n\n"
            . (trim((string) $line['booking_link']) !== '' ? 'Booking link to share when someone wants an appointment: ' . trim((string) $line['booking_link']) . "\n" : '')
            . "If the customer sends documents or photos, thank them and say the team will check them. "
            . "Hand over to a person (handover true) when: the topic is on the hand-over list, they are unhappy or complaining, they ask for a person, or you cannot answer from the facts. When handing over, tell them a member of the team will reply soon.\n\n"
            . 'Reply as JSON: {"reply": "your message", "handover": true|false, "reason": "why, a few words", "name": "customer\'s name if they said it"}';
        $prompt = "Conversation so far:\n" . self::transcript((int) $conv['id'], 'Customer', $agent['name']) . "\n\nWrite the next message.";
        $r = AI::as('whatsapp', fn() => AI::json($system, $prompt, 500), true, $line);
        return [
            'reply' => trim((string) ($r['reply'] ?? '')),
            'handover' => !empty($r['handover']),
            'reason' => mb_substr(trim((string) ($r['reason'] ?? '')), 0, 200),
            'name' => mb_substr(trim((string) ($r['name'] ?? '')), 0, 150),
        ];
    }

    /** A short summary and outcome when a call ends (or a chat is handed over). */
    public static function summarise(array $line, array $conv, array $agent): array
    {
        $text = self::transcript((int) $conv['id'], $conv['channel'] === 'whatsapp' ? 'Customer' : 'Caller', $agent['name'], 60);
        if (trim($text) === '') {
            return ['summary' => 'No conversation took place.', 'outcome' => $conv['outcome'] ?: 'no_answer', 'name' => ''];
        }
        try {
            $r = AI::as($conv['channel'] === 'whatsapp' ? 'whatsapp' : 'voice', fn() => AI::json(
                'You summarise business calls and chats for a busy UK business owner. British English. Be factual: never add anything that was not said.',
                "Transcript:\n$text\n\nReturn JSON: {\"summary\": \"2 to 4 short sentences: who, what they want, what was agreed, any follow-up needed\", \"outcome\": \"" . implode('|', array_keys(self::OUTCOMES)) . "\", \"name\": \"their name if said\", \"follow_up\": \"the one next step for the team, or empty\"}",
                400
            ), true, $line);
        } catch (\Throwable $e) {
            Log::error('Summary: ' . $e->getMessage());
            return ['summary' => 'Summary not available. See the transcript.', 'outcome' => $conv['outcome'] ?: 'completed', 'name' => ''];
        }
        $summary = trim((string) ($r['summary'] ?? ''));
        if (trim((string) ($r['follow_up'] ?? '')) !== '') {
            $summary .= "\nNext step: " . trim((string) $r['follow_up']);
        }
        return ['summary' => $summary, 'outcome' => isset(self::OUTCOMES[$r['outcome'] ?? '']) ? (string) $r['outcome'] : ($conv['outcome'] ?: 'completed'), 'name' => trim((string) ($r['name'] ?? ''))];
    }

    // ------------------------------------------------------------ alerts

    public static function notifyTo(array $line): array
    {
        $to = array_filter(array_map('trim', explode(',', (string) $line['notify_email'])), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if ($to) {
            return array_values($to);
        }
        if ($line['owner_type'] === 'customer') {
            $c = DB::first('SELECT email FROM customers WHERE id = ?', [(int) $line['owner_id']]);
            return $c ? [(string) $c['email']] : [];
        }
        $own = Settings::get('notify_email', Settings::get('contact_email'));
        return $own !== '' ? [$own] : [];
    }

    public static function notify(array $line, string $subject, string $heading, array $rows, string $text, string $link): void
    {
        $agent = self::agentOf($line);
        foreach (self::notifyTo($line) as $to) {
            try {
                Mailer::send($to, $subject, View::render('emails/comms', ['heading' => $heading, 'rows' => $rows, 'text' => $text, 'link' => $link, 'agent' => $agent]));
            } catch (\Throwable $e) {
                Log::error('Comms alert: ' . $e->getMessage());
            }
        }
    }

    public static function link(array $line, int $convId): string
    {
        $agent = self::agentOf($line);
        $base = $line['owner_type'] === 'internal' ? '/admin/marketing/' : '/app/agents/';
        return url($base . $agent['slug'] . '/conversations/' . $convId);
    }

    /** Finish a call: summary, outcome, minutes used, campaign result and the email. */
    public static function finishCall(array $conv, int $seconds, string $status): void
    {
        if ($conv['summary'] !== null && $conv['summary'] !== '') {
            return; // already done (Twilio can send the final status twice)
        }
        $line = DB::first('SELECT * FROM comm_lines WHERE id = ?', [$conv['line_id']]);
        if (!$line) {
            return;
        }
        $agent = self::agentOf($line);
        $answered = in_array($status, ['completed', 'in-progress'], true) && $seconds > 0;
        if (!$answered) {
            $s = ['summary' => $status === 'busy' || $status === 'no-answer' ? 'No answer.' : 'The call did not connect (' . $status . ').', 'outcome' => $conv['outcome'] ?: ($status === 'failed' ? 'failed' : 'no_answer'), 'name' => ''];
        } else {
            $s = self::summarise($line, $conv, $agent);
            if ($conv['outcome']) {
                $s['outcome'] = $conv['outcome']; // the outcome chosen during the call wins
            }
        }
        DB::update('conversations', ['duration' => $seconds, 'summary' => $s['summary'], 'outcome' => $s['outcome'], 'contact_name' => $conv['contact_name'] ?: ($s['name'] ?: null), 'status' => 'closed', 'last_at' => now()], 'id = :id', ['id' => $conv['id']]);
        self::addUsage($line, (int) ceil($seconds / 60));
        if ($s['outcome'] === 'opted_out') {
            self::optOut($line, (string) $conv['contact']);
        }
        if ($conv['campaign_contact_id']) {
            Dialer::recordResult((int) $conv['campaign_contact_id'], $s['outcome'], $s['summary'], $answered);
            return; // campaign calls are reported in the daily results, not one email per call
        }
        if ($answered) {
            $who = trim(($conv['contact_name'] ?: $s['name']) . ' ' . $conv['contact']);
            self::notify($line, 'Call from ' . $who . ': ' . (self::OUTCOMES[$s['outcome']] ?? 'summary'), $agent['name'] . ' answered a call', [
                'Caller' => $who, 'Length' => gmdate($seconds >= 3600 ? 'G:i:s' : 'i:s', $seconds), 'Outcome' => self::OUTCOMES[$s['outcome']] ?? '',
            ], $s['summary'], self::link($line, (int) $conv['id']));
        }
    }

    // ------------------------------------------------------------ files people send

    public static function storeMedia(int $convId, string $bytes, string $type): ?array
    {
        $ext = match (true) {
            str_contains($type, 'pdf') => 'pdf', str_contains($type, 'png') => 'png', str_contains($type, 'jpeg') || str_contains($type, 'jpg') => 'jpg',
            str_contains($type, 'webp') => 'webp', str_contains($type, 'heic') => 'heic', str_contains($type, 'word') => 'docx',
            str_contains($type, 'sheet') || str_contains($type, 'excel') => 'xlsx', str_contains($type, 'csv') => 'csv', str_contains($type, 'audio') || str_contains($type, 'ogg') => 'ogg',
            default => 'bin',
        };
        if ($bytes === '' || strlen($bytes) > 20 * 1024 * 1024) {
            return null;
        }
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        // Kept in the database (private), so replacing the website folder never loses them.
        try {
            Media::put($bytes, $type ?: 'application/octet-stream', 'comms', 0, false, $convId, $name);
        } catch (\Throwable $e) {
            // Very large files on a database with a small upload limit: keep them on disk instead.
            $dir = BASE_PATH . '/storage/comms/' . $convId;
            if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
                return null;
            }
            file_put_contents($dir . '/' . $name, $bytes);
        }
        return ['file' => $name, 'type' => $type, 'size' => strlen($bytes)];
    }
}
