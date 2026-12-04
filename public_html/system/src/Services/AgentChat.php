<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;

/**
 * Talk to an agent in plain words. The agent turns instructions into changes to its own settings,
 * says exactly what it changed, and every change can be undone. Anything it cannot do yet is
 * recorded as a feature request and sent to the British AI Agents team.
 */
final class AgentChat
{
    /** Settings each kind of agent may change about itself: field => [type, description, options]. */
    private const FIELDS = [
        'mailbox' => [
            'label' => ['text', 'Name of this mailbox'],
            'from_name' => ['text', 'Name shown on sent email'],
            'about' => ['longtext', 'About the business: services, hours, booking link, prices to share'],
            'tone' => ['text', 'Tone of voice for replies'],
            'rules' => ['longtext', 'Rules to follow when sorting and replying, one per line. Include who counts as urgent and anything never to say'],
            'signature' => ['longtext', 'Sign-off added to replies'],
            'labels' => ['labels', 'Labels to put on emails: a full list of {"name", "rule"} where rule says which emails get it'],
            'label_mode' => ['enum', 'Show labels in the mail app too: auto = Gmail labels only, folders = Gmail labels or a copy in an Ray folder, off = only in the dashboard', ['auto', 'folders', 'off']],
            'draft_categories' => ['set', 'Kinds of email that get a draft reply (newsletters, notifications and spam never do)', ['enquiry', 'client', 'billing', 'supplier', 'internal', 'other']],
            'draft_priority' => ['enum', 'Which emails get drafts: low = every email needing a reply, normal = normal and urgent only, urgent = urgent only', ['low', 'normal', 'urgent']],
            'reply_length' => ['enum', 'Length of replies', ['short', 'medium', 'detailed']],
            'skip_senders' => ['longtext', 'Senders never to draft for, one per line: an address or a domain like @hmrc.gov.uk'],
            'use_voice' => ['bool', 'Write replies in the owner\'s own style learned from their sent email'],
            'voice' => ['longtext', 'Description of how the owner writes (greeting, sign-off words, length, tone)'],
            'auto_send' => ['bool', 'Send some replies without waiting for approval (only for the kinds in send_categories, and only when sure)'],
            'send_categories' => ['set', 'Kinds of email the agent may answer by itself when auto_send is on', ['enquiry', 'client', 'billing', 'supplier', 'internal', 'other']],
            'save_drafts' => ['bool', 'Also put reply drafts in the mail app Drafts folder'],
            'digest' => ['bool', 'Send a morning summary email'],
            'active' => ['bool', 'Check this mailbox every 10 minutes (false pauses the agent)'],
        ],
        'brand' => [
            'name' => ['text', 'Business or brand name'],
            'website' => ['text', 'Website address'],
            'industry' => ['text', 'Industry'],
            'location' => ['text', 'Where the business works'],
            'services' => ['longtext', 'What the business offers'],
            'audience' => ['longtext', 'Who the posts should reach'],
            'voice' => ['longtext', 'Voice and tone of posts'],
            'avoid' => ['longtext', 'Things never to say or do in posts'],
            'themes' => ['longtext', 'Themes to cover each week'],
            'platforms' => ['set', 'Platforms to write for', ['linkedin', 'facebook', 'instagram', 'x', 'tiktok']],
            'posts_per_week' => ['int', 'Posts written each week, 1 to 21 (7 = one a day)', [1, 21]],
            'autopilot' => ['bool', 'Write next week\'s posts automatically each week'],
            'autopilot_day' => ['int', 'Day autopilot writes: 1 Monday to 7 Sunday', [1, 7]],
            'auto_schedule' => ['bool', 'Schedule posts automatically without waiting for approval'],
            'images' => ['bool', 'Add a branded picture to every post'],
            'brand_color' => ['color', 'Main brand colour for pictures, as #RRGGBB'],
            'accent_color' => ['color', 'Accent colour for pictures, as #RRGGBB'],
            'tagline' => ['text', 'Tagline shown at the top right of pictures'],
            'phone' => ['text', 'Phone number shown on pictures and at the end of posts'],
            'email' => ['text', 'Email address shown on pictures and at the end of posts'],
            'contact_in_text' => ['bool', 'Add phone, email and website to the end of every post'],
        ],
        'finder' => [
            'areas' => ['text', 'Towns, cities or postcode areas to search, comma separated (up to 6)'],
            'sources' => ['set', 'Where to look: local = established local businesses found on the web, overdue = companies with overdue accounts or confirmation statement, new = newly registered companies', ['local', 'overdue', 'new']],
            'keywords' => ['text', 'Types of business to search for, in plain words, comma separated (for example: cafés, builders, hair salons)'],
            'industries' => ['set', 'Industry groups for Companies House searches: trades, food, retail, professional, tech, property, health, transport, cleaning, care, education, hospitality', ['trades', 'food', 'retail', 'professional', 'tech', 'property', 'health', 'transport', 'cleaning', 'care', 'education', 'hospitality']],
            'sic_codes' => ['text', 'Exact Companies House SIC codes, comma separated'],
            'offer' => ['longtext', 'What the owner sells (each lead is scored against this)'],
            'ideal' => ['longtext', 'Their ideal customer'],
            'daily' => ['int', 'Leads to deliver each weekday, 1 to 50', [1, 50]],
            'min_score' => ['int', 'Lowest score (1 to 10) for a lead to count as a best lead and go to BritishCRM', [1, 10]],
            'reachable_only' => ['bool', 'Only deliver leads with an email or phone number'],
            'email_to' => ['text', 'Email address for the daily leads email'],
            'active' => ['bool', 'Look for leads every weekday (false pauses Scout)'],
        ],
    ];

    private const ABLE = [
        'mailbox' => 'You sort new email into categories, add labels, mark what is urgent, write reply drafts in the owner\'s tone, send replies when approved (or straight away for enquiries if allowed), chase people who have not replied (set up on the Chasers page), and send a morning summary.',
        'finder' => 'You find potential customers for the owner: established local businesses found on the web, companies with overdue filings and newly registered companies, all limited companies or LLPs on Companies House. You research each one (website, email, phone, social media), score it against what the owner sells, email the best ones every weekday and send them to BritishCRM when connected. You cannot email the leads yourself; BritishCRM writes and sends first emails.',
        'brand' => 'You plan and write social media posts for LinkedIn, Facebook, Instagram and X, make a branded picture for each, and publish them to connected accounts at their scheduled time. You can write a week of posts automatically each week.',
    ];

    public static function fields(string $type): array
    {
        return self::FIELDS[$type] ?? [];
    }

    public static function notes(string $type, int $targetId, int $limit = 8): array
    {
        return array_reverse(DB::select('SELECT * FROM agent_notes WHERE target_type = ? AND target_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$type, $targetId]));
    }

    private static function current(string $type, array $row): array
    {
        $out = [];
        foreach (self::FIELDS[$type] as $f => $def) {
            $v = $row[$f] ?? null;
            $out[$f] = match ($def[0]) {
                'bool' => (bool) (int) $v,
                'int' => (int) $v,
                'set' => array_values(array_filter(explode(',', (string) $v))),
                'labels' => InboxEngine::labels($row),
                default => (string) $v,
            };
        }
        return $out;
    }

    /** Check and convert one proposed value to what is stored. Null means "not allowed". */
    private static function clean(array $def, mixed $v): mixed
    {
        switch ($def[0]) {
            case 'bool':
                return (is_bool($v) || in_array($v, [0, 1, '0', '1', 'true', 'false'], true)) ? (int) filter_var($v, FILTER_VALIDATE_BOOLEAN) : null;
            case 'int':
                return is_numeric($v) ? max($def[2][0], min($def[2][1], (int) $v)) : null;
            case 'enum':
                return in_array($v, $def[2], true) ? $v : null;
            case 'set':
                $vals = array_values(array_intersect((array) $v, $def[2]));
                return $vals ? implode(',', $vals) : null;
            case 'color':
                return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtoupper($v) : null;
            case 'labels':
                return is_array($v) ? json_encode(InboxEngine::labels(['labels' => json_encode($v)])) : null;
            case 'text':
                return is_string($v) ? mb_substr(trim($v), 0, 190) : null;
            default:
                return is_string($v) ? mb_substr(trim($v), 0, 4000) : null;
        }
    }

    /**
     * Handle one instruction. Returns the saved agent note.
     * $table is the database table holding the settings (mailboxes or brands).
     */
    public static function ask(string $type, string $table, array $row, array $agent, string $ownerType, int $ownerId, string $message, string $who): array
    {
        $message = mb_substr(trim($message), 0, 2000);
        DB::insert('agent_notes', ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agent['id'], 'target_type' => $type, 'target_id' => $row['id'],
            'role' => 'user', 'message' => $message, 'created_at' => now()]);

        $fields = [];
        foreach (self::FIELDS[$type] as $f => $def) {
            $fields[] = "- $f ({$def[0]}" . (isset($def[2]) ? ': ' . implode(', ', (array) $def[2]) : '') . "): {$def[1]}";
        }
        $history = '';
        foreach (array_slice(self::notes($type, (int) $row['id'], 7), 0, -1) as $n) {
            $history .= ($n['role'] === 'user' ? 'Owner: ' : 'You: ') . mb_substr($n['message'], 0, 400) . "\n";
        }
        $prompt = "You are {$agent['name']}, " . role_text((string) $agent['role']) . ". What you do: " . self::ABLE[$type] . "\n\n"
            . "The owner is instructing you in plain words. Your current settings (JSON):\n" . json_encode(self::current($type, $row), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n"
            . "Settings you can change:\n" . implode("\n", $fields) . "\n\n"
            . ($history !== '' ? "Recent conversation:\n$history\n" : '')
            . "Owner's new message: $message\n\n"
            . "Return JSON: {\"reply\": a short, friendly reply in plain UK English saying exactly what you changed or answering the question, \"changes\": an object with only the settings that change and their new full values (for text fields that hold lists of rules, keep the existing rules and add the new one), \"request\": empty string, or a one-line description if they asked for something you cannot do with these settings}.\n"
            . "If they ask for something outside these settings (a new platform, a new ability, connecting an account, changing prices or billing), do not pretend: say it is not something you can do yet, that you have passed the request to the British AI Agents team, and fill in \"request\". Ask a short question if the instruction is unclear instead of guessing.";

        $changes = [];
        $before = [];
        $request = '';
        try {
            AI::label('chat', ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agent['id']]);
            $out = AI::json('You are a helpful AI agent that manages its own settings carefully and honestly.', $prompt, 1500);
            $reply = trim((string) ($out['reply'] ?? '')) ?: 'Done.';
            foreach ((array) ($out['changes'] ?? []) as $f => $v) {
                if (!isset(self::FIELDS[$type][$f])) {
                    continue;
                }
                $clean = self::clean(self::FIELDS[$type][$f], $v);
                if ($clean === null || (string) $clean === (string) ($row[$f] ?? '')) {
                    continue;
                }
                $before[$f] = $row[$f] ?? null;
                $changes[$f] = $clean;
            }
            if ($changes) {
                DB::update($table, $changes + ['updated_at' => now()], 'id = :id', ['id' => $row['id']]);
            }
            $request = mb_substr(trim((string) ($out['request'] ?? '')), 0, 300);
        } catch (\Throwable $e) {
            Log::error('Agent chat: ' . $e->getMessage());
            $reply = $e instanceof AgentBlocked ? $e->getMessage() : 'Sorry, I could not process that just now. Please try again in a minute.';
        }
        $id = DB::insert('agent_notes', ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agent['id'], 'target_type' => $type, 'target_id' => $row['id'],
            'role' => 'agent', 'message' => $reply, 'changes' => ($changes || $request !== '') ? json_encode(['set' => $changes, 'request' => $request], JSON_UNESCAPED_UNICODE) : null,
            'before_state' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null, 'created_at' => now()]);
        if ($request !== '') {
            $to = Settings::get('notify_email') ?: Settings::get('contact_email');
            if ($to) {
                Mailer::send($to, 'Feature request for ' . $agent['name'] . ': ' . mb_strimwidth($request, 0, 60, '...'), '<p><b>' . e($who) . '</b> asked ' . e($agent['name']) . ':</p><blockquote>' . nl2br(e($message)) . '</blockquote><p>Request: ' . e($request) . '</p>');
            }
        }
        return DB::first('SELECT * FROM agent_notes WHERE id = ?', [$id]);
    }

    public static function undo(string $type, string $table, array $row, int $noteId): bool
    {
        $n = DB::first("SELECT * FROM agent_notes WHERE id = ? AND target_type = ? AND target_id = ? AND role = 'agent' AND undone = 0", [$noteId, $type, $row['id']]);
        if (!$n || !$n['before_state']) {
            return false;
        }
        $before = array_intersect_key((array) json_decode($n['before_state'], true), self::FIELDS[$type]);
        if ($before) {
            DB::update($table, $before + ['updated_at' => now()], 'id = :id', ['id' => $row['id']]);
        }
        DB::update('agent_notes', ['undone' => 1], 'id = :id', ['id' => $n['id']]);
        return true;
    }

    /** Human words for a change, for the "What I changed" line. */
    public static function describe(string $type, array $set): array
    {
        $out = [];
        foreach ($set as $f => $v) {
            $label = self::FIELDS[$type][$f][1] ?? $f;
            $label = preg_replace('/[:(,].*$/', '', $label);
            $kind = self::FIELDS[$type][$f][0] ?? 'text';
            $val = match ($kind) {
                'bool' => (int) $v ? 'on' : 'off',
                'labels' => implode(', ', array_column(json_decode((string) $v, true) ?: [], 'name')) ?: 'none',
                'int' => $f === 'autopilot_day' ? (Autopilot::DAYS[(int) $v] ?? $v) : (string) $v,
                default => mb_strimwidth((string) $v, 0, 120, '...'),
            };
            $out[] = trim($label) . ': ' . $val;
        }
        return $out;
    }
}
