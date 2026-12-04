<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** What a customer can use, based on their active subscriptions. */
final class Entitlements
{
    /** Active subscriptions with plan and agent details. */
    public static function subscriptions(int $customerId, bool $activeOnly = false): array
    {
        $sql = 'SELECT s.*, p.name AS plan_name, p.limits, p.price_monthly, p.price_yearly, a.name AS agent_name, a.slug AS agent_slug, a.kind AS agent_kind, a.role AS agent_role, a.hue AS agent_hue
            FROM subscriptions s LEFT JOIN plans p ON p.id = s.plan_id LEFT JOIN agents a ON a.id = s.agent_id WHERE s.customer_id = ?';
        if ($activeOnly) {
            $sql .= " AND s.status IN ('active','trialing','past_due','free')";
        }
        return DB::select($sql . ' ORDER BY s.created_at DESC', [$customerId]);
    }

    /** Combined limits for one agent; null if the customer has no active subscription to it. */
    public static function forAgent(int $customerId, int $agentId): ?array
    {
        $limits = null;
        foreach (self::subscriptions($customerId, true) as $s) {
            if ((int) $s['agent_id'] !== $agentId) {
                continue;
            }
            $l = json_decode((string) $s['limits'], true) ?: [];
            $limits ??= ['brands' => 0, 'posts_per_month' => 0];
            $l += ['brands' => 1, 'posts_per_month' => 30];
            foreach ($l as $k => $v) {
                if (is_numeric($v)) {
                    $limits[$k] = max((int) ($limits[$k] ?? 0), (int) $v);
                }
            }
            $limits['plan'] = $s['plan_name'];
            $limits['status'] = $s['status'];
        }
        return $limits;
    }

    public static function usage(string $ownerKey, string $metric): int
    {
        return (int) (DB::value('SELECT amount FROM usage_counters WHERE owner_key = ? AND metric = ? AND period = ?', [$ownerKey, $metric, date('Y-m')]) ?? 0);
    }

    public static function addUsage(string $ownerKey, string $metric, int $n): void
    {
        $period = date('Y-m');
        $updated = DB::run('UPDATE usage_counters SET amount = amount + ? WHERE owner_key = ? AND metric = ? AND period = ?', [$n, $ownerKey, $metric, $period]);
        if ($updated === 0) {
            DB::insert('usage_counters', ['owner_key' => $ownerKey, 'metric' => $metric, 'period' => $period, 'amount' => $n]);
        }
    }
}
