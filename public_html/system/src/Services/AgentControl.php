<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/**
 * AI credits and on/off switches for each customer's agents.
 *
 * - Every AI call is costed (see AI::track) and added to agent_spend for that customer and agent.
 * - Credits = estimated US dollar cost x "credits per dollar" (Integrations > AI usage; 100 by default, so 1 credit is about 1 cent).
 * - Monthly allowance, first match wins: the amount our team set for this customer and agent,
 *   then "ai_credits" in the plan's limits, then the default in Integrations. 0 means no limit.
 * - Our team can pause any customer's agent; the customer can stop and start their own agents.
 *   A pause by our team wins: the customer cannot start an agent we paused.
 */
final class AgentControl
{
    /** Usage levels (percent) at which the customer gets an email, once a month each. */
    private const WARN_LEVELS = [80, 100];

    private static array $names = [];

    public static function creditsPerUsd(): float
    {
        $r = (float) Settings::get('ai_credits_per_usd', '100');
        return $r > 0 ? $r : 100.0;
    }

    public static function period(): string
    {
        return date('Y-m');
    }

    public static function resetsOn(): string
    {
        return date('j F Y', strtotime('first day of next month'));
    }

    public static function row(int $customerId, int $agentId): ?array
    {
        return DB::first("SELECT * FROM agent_controls WHERE owner_type = 'customer' AND owner_id = ? AND agent_id = ?", [$customerId, $agentId]);
    }

    private static function save(int $customerId, int $agentId, array $data): void
    {
        $data['updated_at'] = now();
        if (self::row($customerId, $agentId)) {
            DB::update('agent_controls', $data, "owner_type = 'customer' AND owner_id = :o AND agent_id = :a", ['o' => $customerId, 'a' => $agentId]);
        } else {
            DB::insert('agent_controls', $data + ['owner_type' => 'customer', 'owner_id' => $customerId, 'agent_id' => $agentId]);
        }
    }

    private static function agentName(int $agentId): string
    {
        return self::$names[$agentId] ??= (string) (DB::value('SELECT name FROM agents WHERE id = ?', [$agentId]) ?: 'This agent');
    }

    // ------------------------------------------------------------ allowance and usage

    /** @return array{0:int,1:string} [credits per month (0 = no limit), where it comes from: custom|plan|default|none] */
    public static function allowance(int $customerId, int $agentId, ?array $row = null): array
    {
        $row ??= self::row($customerId, $agentId);
        if ($row && $row['monthly_credits'] !== null) {
            return [max(0, (int) $row['monthly_credits']), 'custom'];
        }
        $limits = Entitlements::forAgent($customerId, $agentId);
        if ($limits && isset($limits['ai_credits']) && (int) $limits['ai_credits'] > 0) {
            return [(int) $limits['ai_credits'], 'plan'];
        }
        $d = (int) Settings::get('ai_credits_default', '0');
        return $d > 0 ? [$d, 'default'] : [0, 'none'];
    }

    /** Credits used this month (or in $period, YYYY-MM). */
    public static function used(int $customerId, int $agentId, ?string $period = null): float
    {
        $usd = (float) (DB::value("SELECT cost FROM agent_spend WHERE period = ? AND owner_type = 'customer' AND owner_id = ? AND agent_id = ?", [$period ?? self::period(), $customerId, $agentId]) ?? 0);
        return $usd * self::creditsPerUsd();
    }

    /** Everything a dashboard needs about one customer's agent. */
    public static function status(int $customerId, int $agentId): array
    {
        $row = self::row($customerId, $agentId);
        [$allowance, $source] = self::allowance($customerId, $agentId, $row);
        $used = self::used($customerId, $agentId);
        $out = $allowance > 0 && $used >= $allowance;
        $adminPaused = (bool) ($row['admin_paused'] ?? 0);
        $ownerPaused = (bool) ($row['owner_paused'] ?? 0);
        return [
            'allowance' => $allowance,
            'source' => $source,
            'custom' => $row && $row['monthly_credits'] !== null ? (int) $row['monthly_credits'] : null,
            'used' => $used,
            'used_display' => (int) ceil($used),
            'left' => $allowance > 0 ? max(0, $allowance - (int) ceil($used)) : null,
            'pct' => $allowance > 0 ? (int) min(100, round($used / $allowance * 100)) : null,
            'admin_paused' => $adminPaused,
            'admin_note' => (string) ($row['admin_note'] ?? ''),
            'owner_paused' => $ownerPaused,
            'paused_by' => (string) ($row['paused_by'] ?? ''),
            'paused_at' => $row['paused_at'] ?? null,
            'out' => $out,
            'state' => $adminPaused ? 'admin_paused' : ($ownerPaused ? 'stopped' : ($out ? 'no_credits' : 'running')),
            'resets' => self::resetsOn(),
        ];
    }

    /** Why this agent may not work right now, or null when it may. Our own (internal) agents are never limited. */
    public static function blocked(string $ownerType, int $ownerId, int $agentId): ?string
    {
        if ($ownerType !== 'customer' || $ownerId <= 0 || $agentId <= 0) {
            return null;
        }
        try {
            $row = self::row($ownerId, $agentId);
            if ($why = self::pauseReason($row, $agentId)) {
                return $why;
            }
            [$allowance] = self::allowance($ownerId, $agentId, $row);
            if ($allowance > 0 && self::used($ownerId, $agentId) >= $allowance) {
                return self::agentName($agentId) . ' has used this month\'s AI credits. It starts again on ' . self::resetsOn() . ', or ask us for more credits.';
            }
        } catch (\Throwable $e) {
            Log::error('Agent control check: ' . $e->getMessage()); // never stop work because the check itself failed
        }
        return null;
    }

    /** Only the on/off switches (for work that costs no AI credits, such as publishing approved posts). */
    public static function paused(string $ownerType, int $ownerId, int $agentId): ?string
    {
        if ($ownerType !== 'customer') {
            return null;
        }
        try {
            return self::pauseReason(self::row($ownerId, $agentId), $agentId);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function pauseReason(?array $row, int $agentId): ?string
    {
        if (!$row) {
            return null;
        }
        if ((int) $row['admin_paused']) {
            return self::agentName($agentId) . ' is paused by the ' . Settings::get('company_name', 'British AI Agents') . ' team. Contact us to turn it back on.';
        }
        if ((int) $row['owner_paused']) {
            return self::agentName($agentId) . ' is stopped. Start it again from your dashboard.';
        }
        return null;
    }

    // ------------------------------------------------------------ changes

    public static function setAllowance(int $customerId, int $agentId, ?int $credits): void
    {
        self::save($customerId, $agentId, ['monthly_credits' => $credits === null ? null : max(0, $credits), 'notified_period' => null, 'notified_level' => 0]);
    }

    public static function setAdminPause(int $customerId, int $agentId, bool $paused, string $note = ''): void
    {
        self::save($customerId, $agentId, ['admin_paused' => $paused ? 1 : 0, 'admin_note' => $paused ? (mb_substr(trim($note), 0, 255) ?: null) : null]);
    }

    public static function setOwnerPause(int $customerId, int $agentId, bool $paused, string $by): void
    {
        self::save($customerId, $agentId, ['owner_paused' => $paused ? 1 : 0, 'paused_by' => $paused ? mb_substr($by, 0, 150) : null, 'paused_at' => $paused ? now() : null]);
    }

    // ------------------------------------------------------------ metering

    /** Add the cost of one AI call to the owner's monthly spend for this agent. */
    public static function record(string $ownerType, int $ownerId, int $agentId, float $usd): void
    {
        if ($agentId <= 0) {
            return;
        }
        $period = self::period();
        $n = DB::run('UPDATE agent_spend SET calls = calls + 1, cost = cost + ?, updated_at = ? WHERE period = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?',
            [round($usd, 6), now(), $period, $ownerType, $ownerId, $agentId]);
        if (!$n) {
            DB::insert('agent_spend', ['period' => $period, 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agentId, 'calls' => 1, 'cost' => round($usd, 6), 'updated_at' => now()]);
        }
        if ($ownerType === 'customer') {
            self::warnIfNeeded($ownerId, $agentId);
        }
    }

    /** Email the customer once at 80% and once when credits run out, each month. */
    private static function warnIfNeeded(int $customerId, int $agentId): void
    {
        $row = self::row($customerId, $agentId);
        [$allowance] = self::allowance($customerId, $agentId, $row);
        if ($allowance <= 0) {
            return;
        }
        $pct = self::used($customerId, $agentId) / $allowance * 100;
        $done = ($row['notified_period'] ?? '') === self::period() ? (int) $row['notified_level'] : 0;
        $level = 0;
        foreach (self::WARN_LEVELS as $l) {
            if ($pct >= $l) {
                $level = $l;
            }
        }
        if ($level <= $done) {
            return;
        }
        self::save($customerId, $agentId, ['notified_period' => self::period(), 'notified_level' => $level]);
        $c = DB::first('SELECT name, email FROM customers WHERE id = ?', [$customerId]);
        if (!$c) {
            return;
        }
        $agent = self::agentName($agentId);
        $subject = $level >= 100 ? "$agent has used this month's AI credits" : "$agent has used {$level}% of this month's AI credits";
        try {
            Mailer::send($c['email'], $subject, View::render('emails/credits', ['customer' => $c, 'agent' => $agent, 'level' => $level, 'allowance' => $allowance, 'resets' => self::resetsOn()]));
            $team = Settings::get('notify_email');
            if ($level >= 100 && $team) {
                Mailer::send($team, "Credits used up: $agent for {$c['name']}", '<p>' . e($c['name']) . ' (' . e($c['email']) . ') has used all ' . number_format($allowance) . ' AI credits for ' . e($agent) . ' this month. The agent is paused until ' . e(self::resetsOn()) . '.</p><p><a href="' . e(url('/admin/customers/' . $customerId)) . '">Open the customer</a> to add credits.</p>');
            }
        } catch (\Throwable $e) {
            Log::error('Credits email: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------ lists

    /** The agents a customer subscribes to (one row per agent), with their status. */
    public static function forCustomer(int $customerId): array
    {
        $out = [];
        foreach (Entitlements::subscriptions($customerId, true) as $s) {
            $aid = (int) $s['agent_id'];
            if ($aid && !isset($out[$aid])) {
                $out[$aid] = ['agent_id' => $aid, 'agent_name' => $s['agent_name'], 'agent_slug' => $s['agent_slug'], 'agent_hue' => $s['agent_hue'], 'plan_name' => $s['plan_name']] + self::status($customerId, $aid);
            }
        }
        return $out;
    }
}
