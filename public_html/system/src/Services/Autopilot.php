<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/**
 * Work the agents do on their own, driven by the scheduled task (every 10 minutes).
 * Each run does a small amount of work so shared hosting never times out:
 *  1. publish posts that are due,
 *  2. write next week's posts for ONE brand whose autopilot day has come,
 *  3. Lead Scout: once a day fetch new companies, then draft a few introductions per run.
 */
final class Autopilot
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    private const DRAFTS_PER_RUN = 3;
    private static float $deadline = 0;

    private static function timeLeft(): float
    {
        return self::$deadline - microtime(true);
    }

    // ------------------------------------------------------------ Ray (inbox)

    private static function inboxAutopilot(): array
    {
        $log = [];
        $boxes = DB::select('SELECT m.*, a.instructions, a.slug AS agent_slug FROM mailboxes m JOIN agents a ON a.id = m.agent_id
            WHERE m.active = 1 ORDER BY m.last_sync_at IS NOT NULL, m.last_sync_at LIMIT 20');
        foreach ($boxes as $mb) {
            if (self::timeLeft() < 25) {
                break;
            }
            $ownerKey = $mb['owner_type'] === 'internal' ? 'internal' : 'c' . $mb['owner_id'];
            if ($mb['owner_type'] === 'customer') {
                $limits = Entitlements::forAgent((int) $mb['owner_id'], (int) $mb['agent_id']);
                if (!$limits) {
                    DB::update('mailboxes', ['sync_error' => 'Paused: no active subscription.', 'last_sync_at' => now()], 'id = :id', ['id' => $mb['id']]);
                    continue;
                }
                if (($why = AgentControl::blocked('customer', (int) $mb['owner_id'], (int) $mb['agent_id'])) !== null) {
                    DB::update('mailboxes', ['sync_error' => 'Paused: ' . $why, 'last_sync_at' => now()], 'id = :id', ['id' => $mb['id']]);
                    continue;
                }
                $cap = (int) ($limits['emails_per_month'] ?? 500);
                if (Entitlements::usage($ownerKey, 'emails') >= $cap) {
                    DB::update('mailboxes', ['sync_error' => 'Paused: monthly email allowance used. It resets on the 1st, or upgrade your plan.', 'last_sync_at' => now()], 'id = :id', ['id' => $mb['id']]);
                    continue;
                }
            }
            try {
                $n = InboxEngine::sync($mb, (string) $mb['instructions'], 5);
                if ($n > 0) {
                    Entitlements::addUsage($ownerKey, 'emails', $n);
                    $log[] = "Mailbox {$mb['id']}: $n new emails sorted";
                }
            } catch (\Throwable $e) {
                DB::update('mailboxes', ['sync_error' => mb_substr($e->getMessage(), 0, 250), 'last_sync_at' => now()], 'id = :id', ['id' => $mb['id']]);
                $log[] = "Mailbox {$mb['id']} failed: " . $e->getMessage();
            }
        }
        // Learn (or refresh, monthly) one mailbox owner's writing style per run.
        if (self::timeLeft() > 40) {
            $due = DB::first("SELECT m.* FROM mailboxes m WHERE m.active = 1 AND m.use_voice = 1 AND m.sync_error IS NULL AND m.last_sync_at IS NOT NULL
                AND (m.voice_at IS NULL OR m.voice_at < ?) ORDER BY m.voice_at IS NULL DESC, m.voice_at LIMIT 1", [date('Y-m-d H:i:s', strtotime('-30 days'))]);
            if ($due && \App\Services\AgentControl::blocked((string) $due['owner_type'], (int) $due['owner_id'], (int) $due['agent_id']) === null) {
                try {
                    InboxEngine::learnVoice($due);
                    $log[] = "Mailbox {$due['id']}: writing style learned";
                } catch (\Throwable $e) {
                    // Try again next month rather than every run (for example when there is no sent email yet).
                    DB::update('mailboxes', ['voice_at' => now()], 'id = :id', ['id' => $due['id']]);
                    $log[] = "Mailbox {$due['id']}: could not learn style: " . $e->getMessage();
                }
            }
        }
        if (self::timeLeft() > 20) {
            $log = array_merge($log, InboxEngine::runChasers(5));
        }
        // Morning summaries, once a day after 7am.
        if ((int) date('G') >= 7) {
            foreach (DB::select('SELECT m.*, a.slug AS agent_slug FROM mailboxes m JOIN agents a ON a.id = m.agent_id WHERE m.active = 1 AND m.digest = 1 AND (m.last_digest_at IS NULL OR m.last_digest_at < ?)', [date('Y-m-d')]) as $mb) {
                $link = $mb['owner_type'] === 'internal' ? url('/admin/marketing/' . $mb['agent_slug'] . '/mailboxes/' . $mb['id']) : url('/app/agents/' . $mb['agent_slug'] . '/mailboxes/' . $mb['id']);
                try {
                    InboxEngine::digest($mb, $link);
                    $log[] = "Mailbox {$mb['id']}: morning summary sent";
                } catch (\Throwable $e) {
                    $log[] = "Summary for mailbox {$mb['id']} failed: " . $e->getMessage();
                }
            }
        }
        if (\App\Core\Settings::get('retention_date') !== date('Y-m-d')) {
            InboxEngine::retention();
            \App\Core\Settings::set('retention_date', date('Y-m-d'));
        }
        return $log;
    }

    public static function run(bool $force = false): array
    {
        if (!self::lock()) {
            return ['Another run is still working. Skipped.'];
        }
        @set_time_limit(300);
        ignore_user_abort(true);
        $log = [];
        self::$deadline = microtime(true) + 50; // stay well inside hosting time limits
        try {
            \App\Core\Keep::backfill(); // once: copy pictures made before the safe copy existed
            $ended = \App\Core\DB::run("UPDATE subscriptions SET status = 'ended', updated_at = ? WHERE status = 'free' AND current_period_end IS NOT NULL AND current_period_end < ?", [now(), now()]);
            if ($ended) {
                $log[] = "Free access ended for $ended subscription(s).";
            }
            $log = array_merge($log, SocialEngine::publishDue(self::$deadline - 25));
            $log = array_merge($log, self::inboxAutopilot());
            if (self::timeLeft() > 25) {
                $log = array_merge($log, AssistantEngine::dueTasks(self::$deadline - 15));
            }
            if (self::timeLeft() > 20) {
                $log = array_merge($log, self::socialAutopilot($force));
            }
            $log = array_merge($log, Dialer::run(self::$deadline));
            if (self::timeLeft() > 15) {
                $log = array_merge($log, LeadFinder::run(self::$deadline - 5, $force));
            }
        } catch (\Throwable $e) {
            Log::error('Autopilot: ' . $e->getMessage());
            $log[] = 'Error: ' . $e->getMessage();
        } finally {
            self::unlock();
        }
        Settings::set('autopilot_last_run', now());
        return $log;
    }

    // ------------------------------------------------------------ Mark

    /** Brands whose weekly run is due: right day, after 7am UK, not run in the last 5 days. */
    public static function dueBrands(bool $force = false): array
    {
        $rows = DB::select('SELECT b.*, a.instructions, a.name AS agent_name, a.slug AS agent_slug, a.status AS agent_status FROM brands b
            JOIN agents a ON a.id = b.agent_id WHERE b.autopilot = 1 ORDER BY b.last_autopilot_at IS NOT NULL, b.last_autopilot_at');
        $today = (int) date('N');
        $out = [];
        foreach ($rows as $b) {
            $recent = $b['last_autopilot_at'] && strtotime($b['last_autopilot_at']) > time() - 5 * 86400;
            if ($force ? !$recent : ((int) $b['autopilot_day'] === $today && (int) date('G') >= 7 && !$recent)) {
                $out[] = $b;
            }
        }
        return $out;
    }

    private static function socialAutopilot(bool $force): array
    {
        $log = [];
        foreach (self::dueBrands($force) as $b) {
            // Mark first, so a failure never causes a loop of retries every 10 minutes.
            DB::update('brands', ['last_autopilot_at' => now(), 'autopilot_error' => null], 'id = :id', ['id' => $b['id']]);

            $ownerKey = $b['owner_type'] === 'internal' ? 'internal' : 'c' . $b['owner_id'];
            $count = (int) $b['posts_per_week'];
            if ($b['owner_type'] === 'customer') {
                $limits = Entitlements::forAgent((int) $b['owner_id'], (int) $b['agent_id']);
                if (!$limits) {
                    DB::update('brands', ['autopilot_error' => 'Paused: no active subscription.'], 'id = :id', ['id' => $b['id']]);
                    $log[] = "Brand {$b['id']}: skipped, no active subscription";
                    continue;
                }
                if (($why = AgentControl::blocked('customer', (int) $b['owner_id'], (int) $b['agent_id'])) !== null) {
                    DB::update('brands', ['last_autopilot_at' => $b['last_autopilot_at'], 'autopilot_error' => 'Paused: ' . $why], 'id = :id', ['id' => $b['id']]);
                    $log[] = "Brand {$b['id']}: skipped, agent paused or out of credits";
                    continue;
                }
                $count = min($count, max(0, (int) $limits['posts_per_month'] - Entitlements::usage($ownerKey, 'posts')));
                if ($count <= 0) {
                    DB::update('brands', ['autopilot_error' => 'Paused: monthly post allowance used.'], 'id = :id', ['id' => $b['id']]);
                    $log[] = "Brand {$b['id']}: skipped, allowance used";
                    continue;
                }
            }
            try {
                $before = (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM posts WHERE brand_id = ?', [$b['id']]);
                $n = SocialEngine::generate($b, (string) $b['instructions'], $count, (string) $b['themes']);
                Entitlements::addUsage($ownerKey, 'posts', $n);
                if ((int) $b['auto_schedule'] === 1) {
                    DB::run("UPDATE posts SET status = 'scheduled', updated_at = ? WHERE brand_id = ? AND id > ? AND status = 'draft'", [now(), $b['id'], $before]);
                }
                $posts = DB::select('SELECT platform, content, scheduled_for FROM posts WHERE brand_id = ? AND id > ? ORDER BY scheduled_for, id', [$b['id'], $before]);
                self::notifyBrand($b, $n, $posts);
                $log[] = "Brand {$b['id']}: {$n} posts written" . ((int) $b['auto_schedule'] === 1 ? ' and scheduled' : ' for approval');
            } catch (\Throwable $e) {
                // Try again in about an hour (only while it is still the brand's autopilot day), not next week.
                DB::update('brands', ['autopilot_error' => mb_substr($e->getMessage(), 0, 250) . ' Trying again in an hour.',
                    'last_autopilot_at' => date('Y-m-d H:i:s', time() - 5 * 86400 + 3600)], 'id = :id', ['id' => $b['id']]);
                Log::error("Autopilot brand {$b['id']}: " . $e->getMessage());
                $log[] = "Brand {$b['id']} failed: " . $e->getMessage();
            }
            break; // one brand per run keeps each run short
        }
        return $log;
    }

    /**
     * Who to email about a brand's posts: the customer who owns it, or the team for our own brands.
     * Returns [email, first name, link to the brand's posts] or null when there is nobody to tell.
     */
    public static function recipient(array $b, string $status): ?array
    {
        $slug = $b['agent_slug'] ?? (string) DB::value('SELECT slug FROM agents WHERE id = ?', [$b['agent_id']]);
        $path = '/brands/' . $b['id'] . '?status=' . $status;
        if ($b['owner_type'] === 'internal') {
            $to = Settings::get('notify_email') ?: Settings::get('contact_email');
            return $to ? [$to, 'team', url('/admin/marketing/' . $slug . $path)] : null;
        }
        $c = DB::first('SELECT name, email FROM customers WHERE id = ?', [$b['owner_id']]);
        if (!$c || !$c['email']) {
            return null;
        }
        return [$c['email'], explode(' ', (string) $c['name'])[0], url('/app/agents/' . $slug . $path)];
    }

    private static function notifyBrand(array $b, int $n, array $posts = []): void
    {
        $r = self::recipient($b, (int) $b['auto_schedule'] ? 'scheduled' : 'draft');
        if (!$r) {
            return;
        }
        [$to, $name, $link] = $r;
        $subject = (int) $b['auto_schedule']
            ? $b['agent_name'] . ' scheduled ' . $n . ' posts for ' . $b['name']
            : $b['agent_name'] . ' wrote ' . $n . ' posts for ' . $b['name'] . ': ready for your approval';
        if (!Mailer::send($to, $subject, View::render('emails/autopilot-posts', ['b' => $b, 'n' => $n, 'name' => $name, 'link' => $link, 'posts' => $posts]))) {
            Log::error("Autopilot email for brand {$b['id']} to $to was not sent.");
        }
    }

    // ------------------------------------------------------------ Locking

    private static function lock(): bool
    {
        $file = BASE_PATH . '/storage/cache/autopilot.lock';
        if (is_file($file) && filemtime($file) > time() - 900) {
            return false;
        }
        return (bool) @file_put_contents($file, (string) getmypid());
    }

    private static function unlock(): void
    {
        @unlink(BASE_PATH . '/storage/cache/autopilot.lock');
    }
}
