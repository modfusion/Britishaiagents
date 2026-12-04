<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\AI;
use App\Services\Catalog;
use App\Services\Comms;
use App\Services\Dialer;
use App\Services\Entitlements;
use App\Services\Twilio;

/**
 * Workspace for Brian (WhatsApp), Grace (AI receptionist) and Max (call centre).
 * Customers: /app/agents/{slug}/...   Our team: /admin/marketing/{slug}/...
 */
final class CommsController
{
    private function ctx(string $slug): array
    {
        $agent = Catalog::agent($slug, false);
        if (!$agent || !isset(Comms::KINDS[$agent['kind']])) {
            throw new HttpException(404);
        }
        if (str_starts_with(Request::path(), '/admin')) {
            $user = Auth::require();
            $ctx = ['agent' => $agent, 'ownerType' => 'internal', 'ownerId' => 0, 'base' => '/admin/marketing/' . $slug, 'layout' => 'admin', 'user' => $user];
        } else {
            $c = CustomerAuth::require();
            if (!Entitlements::forAgent((int) $c['id'], (int) $agent['id'])) {
                Session::flash('error', 'Your plan does not include ' . $agent['name'] . '. Choose a plan to start.');
                redirect('/pricing#' . $slug);
            }
            $ctx = ['agent' => $agent, 'ownerType' => 'customer', 'ownerId' => (int) $c['id'], 'base' => '/app/agents/' . $slug, 'layout' => 'app', 'customer' => $c];
        }
        $ctx['line'] = Comms::line($ctx['ownerType'], $ctx['ownerId'], $agent);
        $ctx['voice'] = $ctx['line']['channel'] === 'voice';
        $ctx['calls'] = $agent['kind'] === 'call_centre';
        return $ctx;
    }

    private function show(array $ctx, string $view, array $data): void
    {
        $data += ['ctx' => $ctx, 'base' => $ctx['base'], 'agent' => $ctx['agent'], 'line' => $ctx['line'], 'allowance' => Comms::allowance($ctx['line'])];
        if ($ctx['layout'] === 'admin') {
            echo View::render($view, $data + ['user' => $ctx['user']], 'layouts/admin');
        } else {
            AppController::render($view, $data);
        }
    }

    private function conv(array $ctx, string $id): array
    {
        return DB::first('SELECT * FROM conversations WHERE id = ? AND line_id = ?', [(int) $id, $ctx['line']['id']]) ?? throw new HttpException(404);
    }

    private function campaign(array $ctx, string $id): array
    {
        return DB::first('SELECT * FROM call_campaigns WHERE id = ? AND line_id = ?', [(int) $id, $ctx['line']['id']]) ?? throw new HttpException(404);
    }

    // ------------------------------------------------------------ conversations

    public function index(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $tab = Request::query('tab', 'all');
        $where = "line_id = ? AND status <> 'test'";
        $params = [$ctx['line']['id']];
        if ($tab === 'handover') {
            $where .= " AND status = 'handover'";
        } elseif ($tab === 'open') {
            $where .= " AND status = 'open'";
        } elseif ($tab === 'out') {
            $where .= " AND direction = 'out'";
        } elseif ($tab === 'in') {
            $where .= " AND direction = 'in'";
        }
        $rows = DB::select("SELECT * FROM conversations WHERE $where ORDER BY last_at DESC LIMIT 100", $params);
        $counts = ['handover' => (int) DB::value("SELECT COUNT(*) FROM conversations WHERE line_id = ? AND status = 'handover'", [$ctx['line']['id']])];
        $this->show($ctx, 'comms/index', ['title' => agent_title($ctx['agent']['name'], $ctx['agent']['role']), 'rows' => $rows, 'tab' => $tab, 'counts' => $counts, 'twilio' => Twilio::configured(), 'aiReady' => AI::configured()]);
    }

    public function conversation(string $slug, string $cid): void
    {
        $ctx = $this->ctx($slug);
        $conv = $this->conv($ctx, $cid);
        $this->show($ctx, 'comms/conversation', ['title' => 'Conversation with ' . ($conv['contact_name'] ?: $conv['contact']), 'conv' => $conv, 'msgs' => Comms::messages((int) $conv['id'])]);
    }

    public function conversationAction(string $slug, string $cid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $conv = $this->conv($ctx, $cid);
        $who = $ctx['layout'] === 'admin' ? (string) ($ctx['user']['name'] ?? 'Team') : (string) ($ctx['customer']['name'] ?? 'Team');
        $back = $ctx['base'] . '/conversations/' . $conv['id'];
        switch ((string) Request::input('action')) {
            case 'reply':
                $text = trim((string) Request::input('message'));
                if ($text === '' || $ctx['voice']) {
                    redirect($back);
                }
                $ok = VoiceController::send($ctx['line'], $conv, mb_substr($text, 0, 3000), $who);
                if ($conv['status'] === 'open') {
                    DB::update('conversations', ['status' => 'handover'], 'id = :id', ['id' => $conv['id']]); // a person is now answering
                }
                Session::flash($ok ? 'status' : 'error', $ok ? 'Sent.' : 'WhatsApp did not accept the message. See the note under it.');
                break;
            case 'resolve':
                DB::update('conversations', ['status' => 'closed'], 'id = :id', ['id' => $conv['id']]);
                Comms::add($conv, 'note', 'Marked as resolved by ' . $who . '.');
                Session::flash('status', 'Resolved. If the customer writes again, ' . $ctx['agent']['name'] . ' answers a new conversation.');
                break;
            case 'handback':
                DB::update('conversations', ['status' => 'open'], 'id = :id', ['id' => $conv['id']]);
                Comms::add($conv, 'note', $who . ' handed the conversation back to ' . $ctx['agent']['name'] . '.');
                Session::flash('status', $ctx['agent']['name'] . ' will answer the next message.');
                break;
            case 'delete':
                DB::run('DELETE FROM conv_messages WHERE conversation_id = ?', [$conv['id']]);
                DB::run('DELETE FROM conversations WHERE id = ?', [$conv['id']]);
                \App\Services\Media::deleteFor('comms', (int) $conv['id']);
                $dir = BASE_PATH . '/storage/comms/' . (int) $conv['id'];
                foreach (glob($dir . '/*') ?: [] as $f) {
                    @unlink($f);
                }
                @rmdir($dir);
                Session::flash('status', 'Conversation deleted.');
                redirect($ctx['base']);
        }
        redirect($back);
    }

    /** Files a customer sent on WhatsApp (private: only the account owner can open them). */
    public function file(string $slug, string $cid, string $name): void
    {
        $ctx = $this->ctx($slug);
        $conv = $this->conv($ctx, $cid);
        $base = basename($name . (Request::query('ext') !== '' ? '.' . preg_replace('/[^a-z0-9]/', '', Request::query('ext')) : ''));
        $types = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $stored = \App\Services\Media::named('comms', (int) $conv['id'], $base);
        $file = BASE_PATH . '/storage/comms/' . (int) $conv['id'] . '/' . $base;
        if (!$stored && !is_file($file)) {
            throw new HttpException(404);
        }
        header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
        header('Content-Disposition: ' . (isset($types[$ext]) ? 'inline' : 'attachment') . '; filename="' . $base . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        if ($stored) {
            echo $stored['bytes'];
        } else {
            readfile($file);
        }
    }

    // ------------------------------------------------------------ setup

    public function setup(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $test = DB::first("SELECT * FROM conversations WHERE line_id = ? AND status = 'test' ORDER BY id DESC LIMIT 1", [$ctx['line']['id']]);
        $this->show($ctx, 'comms/setup', ['title' => 'Set up ' . $ctx['agent']['name'], 'test' => $test, 'testMsgs' => $test ? Comms::messages((int) $test['id']) : [], 'aiReady' => AI::configured()]);
    }

    public function saveSetup(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $d = [];
        foreach (['business_name' => 150, 'greeting' => 400, 'hours' => 255, 'booking_link' => 255, 'notify_email' => 190] as $f => $max) {
            $d[$f] = mb_substr(trim((string) Request::input($f)), 0, $max);
        }
        foreach (['about', 'faqs', 'rules'] as $f) {
            $d[$f] = mb_substr(str_replace("\r", '', trim((string) ($_POST[$f] ?? ''))), 0, 6000);
        }
        $errors = [];
        $t = trim((string) Request::input('transfer_number'));
        $d['transfer_number'] = $t === '' ? null : (Comms::phone($t) ?: null);
        if ($t !== '' && !$d['transfer_number']) {
            $errors['transfer_number'] = 'Enter a phone number such as 07700 900123 or +44 20 7946 0000.';
        }
        if ($d['booking_link'] !== '' && !preg_match('#^https://#i', $d['booking_link'])) {
            $errors['booking_link'] = 'Use the full address, starting with https://';
        }
        foreach (array_filter(array_map('trim', explode(',', $d['notify_email']))) as $em) {
            if (!filter_var($em, FILTER_VALIDATE_EMAIL)) {
                $errors['notify_email'] = 'Enter valid email addresses, separated by commas.';
            }
        }
        $voice = (string) Request::input('voice');
        $d['voice'] = array_key_exists($voice, Twilio::VOICES) ? $voice : $ctx['line']['voice'];
        $d['record_calls'] = !empty($_POST['record_calls']) ? 1 : 0;
        $d['active'] = !empty($_POST['active']) ? 1 : 0;
        if ($ctx['layout'] === 'admin') {
            // Our own line: the team can set the number here too.
            $n = trim((string) Request::input('number'));
            if ($n !== '' && !Comms::phone($n)) {
                $errors['number'] = 'Enter the number in full, for example +44 20 7946 0000.';
            }
            $d['number'] = $n === '' ? null : Comms::phone($n);
        }
        if ($errors) {
            Session::flash('errors', $errors);
            Session::flash('old', $_POST);
            redirect($ctx['base'] . '/setup');
        }
        DB::update('comm_lines', $d + ['updated_at' => now()], 'id = :id', ['id' => $ctx['line']['id']]);
        Session::flash('status', 'Saved. ' . $ctx['agent']['name'] . ' uses these details from the next ' . ($ctx['voice'] ? 'call' : 'message') . '.');
        redirect($ctx['base'] . '/setup');
    }

    /** Try the agent by typing, before customers see it. */
    public function tryIt(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (!empty($_POST['reset'])) {
            foreach (DB::select("SELECT id FROM conversations WHERE line_id = ? AND status = 'test'", [$ctx['line']['id']]) as $t) {
                DB::run('DELETE FROM conv_messages WHERE conversation_id = ?', [$t['id']]);
                DB::run('DELETE FROM conversations WHERE id = ?', [$t['id']]);
            }
            redirect($ctx['base'] . '/setup#try');
        }
        $text = mb_substr(trim((string) Request::input('message')), 0, 600);
        if ($text === '' || !AI::configured()) {
            redirect($ctx['base'] . '/setup#try');
        }
        if (!RateLimiter::hit('commtry:' . $ctx['ownerType'] . $ctx['ownerId'], 60, 3600)) {
            Session::flash('error', 'That is a lot of test messages. Try again in an hour.');
            redirect($ctx['base'] . '/setup#try');
        }
        $line = DB::first('SELECT * FROM comm_lines WHERE id = ?', [$ctx['line']['id']]);
        $test = DB::first("SELECT * FROM conversations WHERE line_id = ? AND status = 'test' ORDER BY id DESC LIMIT 1", [$line['id']]);
        if (!$test) {
            $id = DB::insert('conversations', ['line_id' => $line['id'], 'channel' => $line['channel'], 'direction' => 'in', 'contact' => 'test', 'status' => 'test', 'last_at' => now(), 'created_at' => now()]);
            $test = DB::first('SELECT * FROM conversations WHERE id = ?', [$id]);
            if ($ctx['voice'] && !$ctx['calls']) {
                Comms::add($test, 'out', Comms::opening($line, $ctx['agent']));
            }
        }
        Comms::add($test, 'in', $text);
        try {
            if ($ctx['voice']) {
                $r = Comms::voiceTurn($line, $test, $ctx['agent']);
                Comms::add($test, 'out', $r['say']);
                if ($r['action'] !== 'continue') {
                    $labels = ['transfer' => 'puts the caller through to ' . $line['transfer_number'], 'send_link' => 'texts the booking link', 'end' => 'ends the call'];
                    Comms::add($test, 'note', 'On a real call, ' . $ctx['agent']['name'] . ' now ' . ($labels[$r['action']] ?? $r['action']) . ($r['outcome'] ? ' (outcome: ' . (Comms::OUTCOMES[$r['outcome']] ?? $r['outcome']) . ')' : '') . '.');
                }
            } else {
                $r = Comms::chatTurn($line, $test, $ctx['agent']);
                Comms::add($test, 'out', $r['reply']);
                if ($r['handover']) {
                    Comms::add($test, 'note', 'On WhatsApp, this conversation now goes to your team: ' . ($r['reason'] ?: 'needs a person') . '.');
                }
            }
        } catch (\Throwable $e) {
            Session::flash('error', 'The AI could not answer: ' . $e->getMessage());
        }
        redirect($ctx['base'] . '/setup#try');
    }

    // ------------------------------------------------------------ Max: call lists

    public function campaigns(string $slug): void
    {
        $ctx = $this->ctx($slug);
        if (!$ctx['calls']) {
            throw new HttpException(404);
        }
        $rows = DB::select("SELECT c.*, (SELECT COUNT(*) FROM campaign_contacts x WHERE x.campaign_id = c.id) total,
            (SELECT COUNT(*) FROM campaign_contacts x WHERE x.campaign_id = c.id AND x.status = 'done') done FROM call_campaigns c WHERE c.line_id = ? ORDER BY c.id DESC", [$ctx['line']['id']]);
        $optOuts = DB::select('SELECT * FROM opt_outs WHERE owner_key = ? ORDER BY id DESC LIMIT 200', [Comms::ownerKey($ctx['line'])]);
        $this->show($ctx, 'comms/campaigns', ['title' => 'Call lists', 'rows' => $rows, 'optOuts' => $optOuts]);
    }

    /** @return list<array{name:string, phone:string, notes:string}> */
    private function parseContacts(string $text): array
    {
        $out = [];
        $seen = [];
        foreach (preg_split('/\r?\n/', $text) as $i => $row) {
            if (trim($row) === '') {
                continue;
            }
            $cells = str_getcsv($row, str_contains($row, "\t") ? "\t" : ',', '"', '');
            $phone = '';
            $rest = [];
            foreach ($cells as $cell) {
                $p = Comms::phone((string) $cell);
                if ($phone === '' && $p !== '' && preg_match('/\d{9,}/', preg_replace('/\D/', '', (string) $cell))) {
                    $phone = $p;
                } else {
                    $rest[] = trim((string) $cell);
                }
            }
            if ($phone === '' || isset($seen[$phone])) {
                continue; // header row, bad number or duplicate
            }
            $seen[$phone] = true;
            $out[] = ['name' => mb_substr($rest[0] ?? '', 0, 150), 'phone' => $phone, 'notes' => mb_substr(implode('; ', array_filter(array_slice($rest, 1))), 0, 500)];
            if (count($out) >= 5000) {
                break;
            }
        }
        return $out;
    }

    public function createCampaign(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (!$ctx['calls']) {
            throw new HttpException(404);
        }
        $name = mb_substr(trim((string) Request::input('name')), 0, 150);
        $goal = mb_substr(trim(str_replace("\r", '', (string) ($_POST['goal'] ?? ''))), 0, 3000);
        $text = (string) ($_POST['contacts'] ?? '');
        if (!empty($_FILES['csv']['tmp_name']) && is_uploaded_file($_FILES['csv']['tmp_name']) && (int) $_FILES['csv']['size'] < 2 * 1024 * 1024) {
            $text .= "\n" . (string) file_get_contents($_FILES['csv']['tmp_name']);
        }
        $contacts = $this->parseContacts($text);
        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Give the list a name, such as "Quote follow-ups, March".';
        }
        if (mb_strlen($goal) < 20) {
            $errors['goal'] = 'Say what the calls are for and what Max should find out or offer (at least a sentence).';
        }
        if (!$contacts) {
            $errors['contacts'] = 'Add at least one phone number: paste rows like "Jane Smith, 07700 900123, asked for a quote" or upload a CSV file.';
        }
        if (empty($_POST['consent'])) {
            $errors['consent'] = 'Please confirm you have permission to call these people.';
        }
        $from = preg_match('/^\d{2}:\d{2}$/', (string) Request::input('hours_from')) ? (string) Request::input('hours_from') : '09:30';
        $to = preg_match('/^\d{2}:\d{2}$/', (string) Request::input('hours_to')) ? (string) Request::input('hours_to') : '17:30';
        if ($from >= $to || $from < '08:00' || $to > '21:00') {
            $errors['hours_from'] = 'Choose calling hours between 08:00 and 21:00.';
        }
        if ($errors) {
            Session::flash('errors', $errors);
            Session::flash('old', array_diff_key($_POST, ['_token' => 1]));
            redirect($ctx['base'] . '/campaigns');
        }
        $id = DB::insert('call_campaigns', ['line_id' => $ctx['line']['id'], 'name' => $name, 'goal' => $goal, 'status' => 'draft', 'consent' => 1,
            'hours_from' => $from, 'hours_to' => $to, 'weekdays_only' => !empty($_POST['weekdays_only']) ? 1 : 0, 'max_attempts' => max(1, min(3, (int) Request::input('max_attempts', '2'))),
            'created_at' => now(), 'updated_at' => now()]);
        $skipped = 0;
        foreach ($contacts as $c) {
            if (Comms::optedOut($ctx['line'], $c['phone'])) {
                $skipped++;
                continue;
            }
            DB::insert('campaign_contacts', $c + ['campaign_id' => $id, 'status' => 'pending', 'attempts' => 0, 'updated_at' => now()]);
        }
        Session::flash('status', count($contacts) - $skipped . ' people added' . ($skipped ? ", $skipped skipped because they are on your do-not-call list" : '') . '. Check the list, then press "Start calling".');
        redirect($ctx['base'] . '/campaigns/' . $id);
    }

    public function campaignView(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $c = $this->campaign($ctx, $id);
        $contacts = DB::select('SELECT * FROM campaign_contacts WHERE campaign_id = ? ORDER BY id LIMIT 1000', [$c['id']]);
        $this->show($ctx, 'comms/campaign', ['title' => $c['name'], 'c' => $c, 'contacts' => $contacts, 'inHours' => Dialer::inHours($c), 'twilio' => Twilio::configured()]);
    }

    public function campaignAction(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $c = $this->campaign($ctx, $id);
        $back = $ctx['base'] . '/campaigns/' . $c['id'];
        switch ((string) Request::input('action')) {
            case 'start':
                if (Comms::phone((string) $ctx['line']['number']) === '') {
                    Session::flash('error', 'Your phone number is not set up yet. Our team will assign it and let you know.');
                    redirect($back);
                }
                DB::update('call_campaigns', ['status' => 'running', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
                $msg = Dialer::inHours($c) ? Dialer::startNext($c) : '';
                Session::flash('status', Dialer::inHours($c) ? 'Calling has started' . ($msg !== '' && !str_starts_with($msg, 'calling') ? ': ' . $msg : '. Max makes one call at a time and starts the next as soon as one ends.') : 'Started. Max will begin calling at ' . $c['hours_from'] . '.');
                break;
            case 'pause':
                DB::update('call_campaigns', ['status' => 'paused', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
                Session::flash('status', 'Paused. The call in progress (if any) finishes normally.');
                break;
            case 'delete':
                DB::run('DELETE FROM campaign_contacts WHERE campaign_id = ?', [$c['id']]);
                DB::run('DELETE FROM call_campaigns WHERE id = ?', [$c['id']]);
                Session::flash('status', 'Call list deleted. Calls already made stay under Conversations.');
                redirect($ctx['base'] . '/campaigns');
        }
        redirect($back);
    }

    public function campaignExport(string $slug, string $id): void
    {
        $ctx = $this->ctx($slug);
        $c = $this->campaign($ctx, $id);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="call-results-' . (int) $c['id'] . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Name', 'Phone', 'Notes', 'Status', 'Attempts', 'Outcome', 'Summary', 'Updated'], ',', '"', '');
        foreach (DB::select('SELECT * FROM campaign_contacts WHERE campaign_id = ? ORDER BY id', [$c['id']]) as $r) {
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, [$r['name'], $r['phone'], $r['notes'], $r['status'], $r['attempts'], Comms::OUTCOMES[$r['outcome'] ?? ''] ?? '', $r['summary'], $r['updated_at']]), ',', '"', '');
        }
        fclose($out);
    }

    public function optOuts(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (Request::input('action') === 'remove') {
            DB::run('DELETE FROM opt_outs WHERE owner_key = ? AND id = ?', [Comms::ownerKey($ctx['line']), (int) Request::input('id')]);
            Session::flash('status', 'Removed from your do-not-call list.');
        } else {
            $n = 0;
            foreach (preg_split('/[\r\n,;]+/', (string) ($_POST['numbers'] ?? '')) as $raw) {
                if (($p = Comms::phone($raw)) !== '') {
                    Comms::optOut($ctx['line'], $p);
                    $n++;
                }
            }
            Session::flash('status', $n . ' number' . ($n === 1 ? '' : 's') . ' added to your do-not-call list.');
        }
        redirect($ctx['base'] . '/campaigns#dnc');
    }
}
