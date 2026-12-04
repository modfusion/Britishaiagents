<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;

/**
 * Max's call lists: one call at a time per list, in the hours set, never to the do-not-call list.
 * The scheduled task starts calling; each finished call starts the next one straight away.
 */
final class Dialer
{
    public static function inHours(array $c, ?int $ts = null): bool
    {
        $now = new \DateTimeImmutable('@' . ($ts ?? time()));
        $now = $now->setTimezone(new \DateTimeZone('Europe/London'));
        if ((int) $c['weekdays_only'] && (int) $now->format('N') >= 6) {
            return false;
        }
        $hm = $now->format('H:i');
        return $hm >= $c['hours_from'] && $hm < $c['hours_to'] && $hm >= '08:00' && $hm < '21:00';
    }

    /** Called by the scheduled task. */
    public static function run(float $deadline): array
    {
        $log = [];
        if (!Twilio::configured()) {
            return $log;
        }
        foreach (DB::select("SELECT * FROM call_campaigns WHERE status = 'running'") as $c) {
            if (microtime(true) > $deadline) {
                break;
            }
            // A call stuck for over 15 minutes (lost status message) frees the list again.
            DB::run("UPDATE campaign_contacts SET status = 'pending', next_at = ? WHERE campaign_id = ? AND status = 'calling' AND updated_at < ?", [now(), $c['id'], date('Y-m-d H:i:s', time() - 900)]);
            $msg = self::startNext($c);
            if ($msg !== '') {
                $log[] = "Max list {$c['id']}: $msg";
            }
        }
        return $log;
    }

    /** Start the next call on a list, if it is running, in hours and nothing is already ringing. */
    public static function startNext(array $c): string
    {
        $c = DB::first('SELECT * FROM call_campaigns WHERE id = ?', [$c['id']]) ?? $c;
        if ($c['status'] !== 'running' || !(int) $c['consent']) {
            return '';
        }
        if (!self::inHours($c)) {
            return 'outside calling hours';
        }
        if (DB::value("SELECT COUNT(*) FROM campaign_contacts WHERE campaign_id = ? AND status = 'calling'", [$c['id']])) {
            return '';
        }
        $line = DB::first('SELECT * FROM comm_lines WHERE id = ?', [$c['line_id']]);
        if (!$line || !(int) $line['active'] || Comms::phone((string) $line['number']) === '') {
            return 'no phone number assigned yet';
        }
        if (($why = AgentControl::blocked((string) $line['owner_type'], (int) $line['owner_id'], (int) $line['agent_id'])) !== null) {
            return 'waiting: ' . $why; // the list carries on by itself once the agent is back on
        }
        if (Comms::allowance($line)['left'] <= 0) {
            DB::update('call_campaigns', ['status' => 'paused', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
            Comms::notify($line, 'Call list paused: monthly minutes used', 'Your call minutes for this month are used up', ['List' => $c['name']], 'Max has paused this list. It can carry on next month, or upgrade your plan for more minutes.', url(($line['owner_type'] === 'internal' ? '/admin/marketing/' : '/app/agents/') . Comms::agentOf($line)['slug'] . '/campaigns/' . $c['id']));
            return 'paused: minutes used up';
        }
        while (true) {
            $next = DB::first("SELECT * FROM campaign_contacts WHERE campaign_id = ? AND status = 'pending' AND (next_at IS NULL OR next_at <= ?) ORDER BY attempts, id LIMIT 1", [$c['id'], now()]);
            if (!$next) {
                if (!DB::value("SELECT COUNT(*) FROM campaign_contacts WHERE campaign_id = ? AND status IN ('pending','calling')", [$c['id']])) {
                    self::complete($c, $line);
                    return 'finished';
                }
                return '';
            }
            if (Comms::optedOut($line, (string) $next['phone'])) {
                DB::update('campaign_contacts', ['status' => 'done', 'outcome' => 'opted_out', 'summary' => 'On your do-not-call list, so not called.', 'updated_at' => now()], 'id = :id', ['id' => $next['id']]);
                continue;
            }
            break;
        }
        $conv = Comms::conversation($line, (string) $next['phone'], 'out');
        DB::update('conversations', ['campaign_contact_id' => $next['id'], 'contact_name' => $next['name'] ?: null], 'id = :id', ['id' => $conv['id']]);
        DB::update('campaign_contacts', ['status' => 'calling', 'attempts' => (int) $next['attempts'] + 1, 'conversation_id' => $conv['id'], 'updated_at' => now()], 'id = :id', ['id' => $next['id']]);
        try {
            $sid = Twilio::call((string) $line['number'], (string) $next['phone'], url('/voice/outbound?c=' . $conv['id']), url('/voice/status?c=' . $conv['id']));
            DB::update('conversations', ['call_sid' => $sid], 'id = :id', ['id' => $conv['id']]);
            return 'calling ' . $next['phone'];
        } catch (\Throwable $e) {
            Log::error('Dialer: ' . $e->getMessage());
            DB::update('conversations', ['status' => 'closed', 'outcome' => 'failed', 'summary' => 'The call could not be started: ' . $e->getMessage()], 'id = :id', ['id' => $conv['id']]);
            DB::update('campaign_contacts', ['status' => 'done', 'outcome' => 'failed', 'summary' => mb_substr($e->getMessage(), 0, 250), 'updated_at' => now()], 'id = :id', ['id' => $next['id']]);
            DB::update('comm_lines', ['last_error' => mb_substr($e->getMessage(), 0, 250)], 'id = :id', ['id' => $line['id']]);
            return 'could not call: ' . $e->getMessage();
        }
    }

    /** After each call: save the outcome, retry no-answers later, and start the next call. */
    public static function recordResult(int $contactId, string $outcome, string $summary, bool $answered): void
    {
        $cc = DB::first('SELECT * FROM campaign_contacts WHERE id = ?', [$contactId]);
        if (!$cc) {
            return;
        }
        $c = DB::first('SELECT * FROM call_campaigns WHERE id = ?', [$cc['campaign_id']]);
        $retry = !$answered || in_array($outcome, ['no_answer', 'voicemail'], true);
        if ($retry && $c && (int) $cc['attempts'] < (int) $c['max_attempts']) {
            DB::update('campaign_contacts', ['status' => 'pending', 'next_at' => date('Y-m-d H:i:s', time() + 3 * 3600), 'outcome' => $outcome, 'summary' => $summary, 'updated_at' => now()], 'id = :id', ['id' => $contactId]);
        } else {
            DB::update('campaign_contacts', ['status' => 'done', 'outcome' => $outcome, 'summary' => $summary, 'updated_at' => now()], 'id = :id', ['id' => $contactId]);
        }
        if ($c) {
            self::startNext($c);
        }
    }

    private static function complete(array $c, array $line): void
    {
        DB::update('call_campaigns', ['status' => 'done', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
        $rows = [];
        foreach (DB::select('SELECT outcome, COUNT(*) n FROM campaign_contacts WHERE campaign_id = ? GROUP BY outcome', [$c['id']]) as $r) {
            $rows[Comms::OUTCOMES[$r['outcome']] ?? 'Other'] = (string) $r['n'];
        }
        Comms::notify($line, 'Call list finished: ' . $c['name'], 'Max has finished calling "' . $c['name'] . '"', $rows, 'Open the list to see each call\'s outcome and summary, or download the results.', url(($line['owner_type'] === 'internal' ? '/admin/marketing/' : '/app/agents/') . Comms::agentOf($line)['slug'] . '/campaigns/' . $c['id']));
    }
}
