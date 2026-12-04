<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Agents and plans as stored in the database (managed in Admin > Agents). */
final class Catalog
{
    public const KINDS = [
        'social_media' => 'Social Media Manager (self-serve app)',
        'inbox' => 'Email Manager (inbox sorting, reply drafts and chasers)',
        'assistant' => 'Custom agent (your instructions and knowledge, chat and scheduled tasks)',
        'lead_scout' => 'Lead Manager (Companies House prospecting)',
        'whatsapp' => 'WhatsApp Agent (answers WhatsApp messages)',
        'receptionist' => 'AI Receptionist (answers phone calls)',
        'call_centre' => 'Call Centre Agent (calls your lists, answers overflow calls)',
        'service' => 'Done-for-you service (sold through a review call)',
        'external' => 'Separate product with its own website (for example Luca)',
    ];

    /** Kinds with a workspace customers open themselves. */
    public const SELF_SERVE = ['social_media', 'inbox', 'assistant', 'lead_scout', 'whatsapp', 'receptionist', 'call_centre'];

    public static function hydrateAgent(?array $a): ?array
    {
        if (!$a) {
            return null;
        }
        foreach (['handles', 'connects', 'day'] as $k) {
            $a[$k] = json_decode((string) $a[$k], true) ?: [];
        }
        return $a;
    }

    public static function hydratePlan(?array $p): ?array
    {
        if (!$p) {
            return null;
        }
        $p['features'] = json_decode((string) $p['features'], true) ?: [];
        $p['limits'] = json_decode((string) $p['limits'], true) ?: [];
        return $p;
    }

    /** @return array<string,array> keyed by slug */
    public static function agents(bool $publishedOnly = true): array
    {
        $rows = DB::select('SELECT * FROM agents' . ($publishedOnly ? " WHERE status = 'published'" : '') . ' ORDER BY sort, id');
        $out = [];
        foreach ($rows as $r) {
            $out[$r['slug']] = self::hydrateAgent($r);
        }
        return $out;
    }

    public static function agent(string $slug, bool $publishedOnly = true): ?array
    {
        return self::hydrateAgent(DB::first('SELECT * FROM agents WHERE slug = ?' . ($publishedOnly ? " AND status = 'published'" : ''), [$slug]));
    }

    public static function agentById(int $id): ?array
    {
        return self::hydrateAgent(DB::first('SELECT * FROM agents WHERE id = ?', [$id]));
    }

    public static function plans(int $agentId, bool $activeOnly = true): array
    {
        $rows = DB::select('SELECT * FROM plans WHERE agent_id = ?' . ($activeOnly ? " AND status = 'active'" : '') . ' ORDER BY sort, id', [$agentId]);
        return array_map([self::class, 'hydratePlan'], $rows);
    }

    public static function plan(int $id): ?array
    {
        return self::hydratePlan(DB::first('SELECT * FROM plans WHERE id = ?', [$id]));
    }

    /** All active plans grouped by agent slug, for the pricing page. */
    public static function sellable(): array
    {
        $out = [];
        foreach (self::agents() as $slug => $a) {
            $plans = self::plans((int) $a['id']);
            if ($plans) {
                $out[$slug] = ['agent' => $a, 'plans' => $plans];
            }
        }
        return $out;
    }

    public static function lowestPrice(int $agentId): ?int
    {
        $v = DB::value("SELECT MIN(price_monthly) FROM plans WHERE agent_id = ? AND status = 'active' AND price_monthly > 0", [$agentId]);
        return $v === null ? null : (int) $v;
    }
}
