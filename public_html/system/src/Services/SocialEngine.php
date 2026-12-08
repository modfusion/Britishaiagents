<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Http;
use App\Core\Log;

/** The Social Media Manager agent: plans, writes and publishes posts for a brand. */
final class SocialEngine
{
    public const PLATFORMS = ['linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X', 'tiktok' => 'TikTok'];
    public const STATUSES = ['draft' => 'Draft', 'approved' => 'Approved', 'scheduled' => 'Scheduled', 'published' => 'Published', 'rejected' => 'Rejected'];

    /** Upcoming UK dates the agent can write around (fixed calendar dates only). */
    public static function ukCalendar(int $days = 21): array
    {
        $fixed = [
            '01-31' => 'Self Assessment tax return and payment deadline (31 January)',
            '04-05' => 'End of the UK tax year (5 April)',
            '04-06' => 'Start of the new UK tax year (6 April)',
            '07-31' => 'Second Self Assessment payment on account due (31 July)',
            '10-05' => 'Deadline to register for Self Assessment for the last tax year (5 October)',
            '10-31' => 'Paper Self Assessment return deadline (31 October)',
            '12-25' => 'Christmas Day',
            '01-01' => 'New Year\'s Day',
            '02-14' => 'Valentine\'s Day',
            '11-05' => 'Bonfire Night',
        ];
        $out = [];
        for ($i = 0; $i <= $days; $i++) {
            $ts = strtotime("+$i days");
            $k = date('m-d', $ts);
            if (isset($fixed[$k])) {
                $out[] = date('l j F Y', $ts) . ': ' . $fixed[$k];
            }
        }
        return $out;
    }

    /**
     * Generate a batch of draft posts for a brand.
     * @return int number of posts created
     */
    public static function generate(array $brand, string $instructions, int $count, string $focus = '', string $template = ''): int
    {
        $platforms = array_values(array_intersect(explode(',', (string) $brand['platforms']), array_keys(self::PLATFORMS))) ?: ['linkedin'];
        $count = max(1, min($count, 21));
        $recent = DB::select('SELECT topic FROM posts WHERE brand_id = ? AND topic IS NOT NULL ORDER BY created_at DESC LIMIT 30', [$brand['id']]);
        $recentTopics = array_values(array_unique(array_filter(array_column($recent, 'topic'))));

        $profile = "Brand: {$brand['name']}\n"
            . ($brand['website'] ? "Website: {$brand['website']}\n" : '')
            . ($brand['industry'] ? "Industry: {$brand['industry']}\n" : '')
            . ($brand['location'] ? "Location: {$brand['location']}\n" : '')
            . ($brand['services'] ? "Services: {$brand['services']}\n" : '')
            . ($brand['audience'] ? "Audience: {$brand['audience']}\n" : '')
            . ($brand['voice'] ? "Voice and tone: {$brand['voice']}\n" : '')
            . ($brand['avoid'] ? "Never mention or do: {$brand['avoid']}\n" : '')
            . (($brand['brand_type'] ?? '') === 'personal' ? "This is the personal brand of the business owner: write in the first person (\"I\"), as them, with real opinions and lessons, not as a company.\n" : '')
            . (trim((string) ($brand['seo_keywords'] ?? '')) !== '' ? "SEO keywords people search for: {$brand['seo_keywords']}. Work one or two of them naturally into each post's text and hashtags where they fit (never stuff them in), so posts are found in social search and Google.\n" : '');

        $calendar = self::ukCalendar();
        $contactNote = self::contactBlock($brand) !== ''
            ? "Do not put phone numbers, email addresses or the website in the post text: our system adds the contact details at the end of every post automatically.\n"
            : '';
        $prompt = "Today is " . date('l j F Y') . " (UK).\n\n" . $profile
            . "\nWrite $count social media posts for the next week, spread across these platforms: " . implode(', ', array_map(fn($p) => self::PLATFORMS[$p], $platforms)) . ".\n"
            . "Vary the formats: practical tips, myth versus fact, a short explainer, a question to the audience, a behind-the-scenes or values post, and a soft offer.\n"
            . ($focus !== '' ? "This week's focus from the client: $focus\n" : '')
            . ($calendar ? "Relevant dates coming up:\n- " . implode("\n- ", $calendar) . "\n" : '')
            . $contactNote
            . ($recentTopics ? "Avoid repeating these recent topics:\n- " . implode("\n- ", array_slice($recentTopics, 0, 20)) . "\n" : '')
            . "\nReturn a JSON array. Each item: {\"platform\": one of [" . implode(', ', $platforms) . "], \"topic\": short topic label, \"headline\": 2 to 6 punchy words for the post's picture (no hashtags or emoji), \"accent\": 1 to 3 words copied exactly from the headline to show in the accent colour (for example the key benefit or a date), \"subline\": a supporting line of 3 to 7 words for the picture, \"points\": 3 short benefits or steps for the picture, 2 to 4 words each, joined with \" | \", \"cta\": a button label of 2 to 4 words such as Book a Free Consultation or Get Expert Help, \"content\": the full post text, \"hashtags\": up to 4 hashtags as one string, \"image_idea\": one sentence describing a simple branded image}.";

        AI::label('ava', $brand);
        $items = AI::json($instructions ?: 'You are a careful social media manager for UK businesses.', $prompt, 6000);
        if (isset($items['posts']) && is_array($items['posts'])) {
            $items = $items['posts'];
        }
        $created = 0;
        foreach ($items as $it) {
            if (!is_array($it) || empty($it['content'])) {
                continue;
            }
            $platform = in_array($it['platform'] ?? '', $platforms, true) ? $it['platform'] : $platforms[$created % count($platforms)];
            $day = intdiv($created * 7, $count) + 1; // spread evenly over the next 7 days: 7 posts a week = one every day
            $hour = (['linkedin' => '08:30', 'facebook' => '12:30', 'instagram' => '18:00', 'x' => '09:15', 'tiktok' => '19:00'][$platform] ?? '12:00');
            $postId = DB::insert('posts', [
                'brand_id' => $brand['id'],
                'platform' => $platform,
                'topic' => mb_substr((string) ($it['topic'] ?? ''), 0, 250) ?: null,
                'content' => trim((string) $it['content']),
                'hashtags' => mb_substr(trim((string) ($it['hashtags'] ?? '')), 0, 500) ?: null,
                'image_idea' => trim((string) ($it['image_idea'] ?? '')) ?: null,
                'headline' => mb_substr(trim((string) ($it['headline'] ?? '')), 0, 160) ?: null,
                'subline' => mb_substr(trim((string) ($it['subline'] ?? '')), 0, 200) ?: null,
                'accent' => mb_substr(trim((string) ($it['accent'] ?? '')), 0, 120) ?: null,
                'cta' => mb_substr(trim((string) ($it['cta'] ?? '')), 0, 40) ?: null,
                'points' => mb_substr(trim(is_array($it['points'] ?? null) ? implode(' | ', $it['points']) : (string) ($it['points'] ?? '')), 0, 500) ?: null,
                'status' => 'draft',
                'scheduled_for' => date('Y-m-d', strtotime("+$day days")) . ' ' . $hour . ':00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // The poster template: one for the whole week, or a different one for each post.
            $choice = $template !== '' ? $template : (string) ($brand['template'] ?? 'rotate');
            $keys = array_keys(PostImage::TEMPLATES);
            $tpl = isset(PostImage::TEMPLATES[$choice]) ? $choice : $keys[$postId % count($keys)];
            DB::update('posts', ['template' => $tpl], 'id = :id', ['id' => $postId]);
            if ((int) ($brand['images'] ?? 1) === 1) {
                self::refreshImage($postId, $brand);
            }
            if (++$created >= $count) {
                break;
            }
        }
        if ($created === 0) {
            throw new \RuntimeException('No posts came back from the AI. Try again or adjust the brand details.');
        }
        return $created;
    }

    /** Pictures that were lost when the website folder was replaced: draw a few again. */
    public static function redrawLost(int $brandId, int $limit = 4): void
    {
        $lost = DB::select("SELECT id FROM posts WHERE brand_id = ? AND image_path = 'redraw' ORDER BY scheduled_for LIMIT $limit", [$brandId]);
        if (!$lost) {
            return;
        }
        $brand = DB::first('SELECT * FROM brands WHERE id = ?', [$brandId]);
        foreach ($lost as $l) {
            self::refreshImage((int) $l['id'], $brand);
        }
    }

    /** Draw (or redraw) the branded picture for a post. Instagram cannot post without one. */
    public static function refreshImage(int $postId, array $brand): void
    {
        $post = DB::first('SELECT * FROM posts WHERE id = ?', [$postId]);
        if (!$post) {
            return;
        }
        try {
            $path = PostImage::make($post, $brand);
            if ($path) {
                DB::update('posts', ['image_path' => $path, 'updated_at' => now()], 'id = :id', ['id' => $postId]);
            }
        } catch (\Throwable $e) {
            Log::error("Image for post $postId failed: " . $e->getMessage());
        }
    }

    /** Rewrite one post following an instruction. */
    public static function rewrite(array $post, array $brand, string $instructions, string $request): string
    {
        $prompt = "Brand: {$brand['name']}. Voice: " . ($brand['voice'] ?: 'professional and friendly') . ".\n"
            . "Platform: " . (self::PLATFORMS[$post['platform']] ?? $post['platform']) . ".\n\n"
            . "Current post:\n{$post['content']}\n\nRewrite it. Request: " . ($request ?: 'make it clearer and more engaging') . ".\nReturn only the new post text.";
        AI::label('ava', $brand);
        return AI::complete($instructions ?: 'You are a careful social media manager for UK businesses.', $prompt, 1200);
    }

    /**
     * Publish posts whose time has come: straight to the connected account when there is one,
     * otherwise through the brand's webhook (Zapier, Make, n8n). A post that fails twice goes
     * back to "Approved" with the reason, so nothing retries forever.
     */
    public static function publishDue(float $deadline = 0): array
    {
        $log = [];
        $due = DB::select("SELECT p.*, b.webhook_url, b.name AS brand_name, b.phone AS brand_phone, b.email AS brand_email, b.website AS brand_website, b.contact_in_text FROM posts p JOIN brands b ON b.id = p.brand_id
            WHERE p.status = 'scheduled' AND p.scheduled_for <= ?
            AND NOT EXISTS (SELECT 1 FROM agent_controls ac WHERE ac.owner_type = b.owner_type AND ac.owner_id = b.owner_id AND ac.agent_id = b.agent_id AND (ac.admin_paused = 1 OR ac.owner_paused = 1))
            ORDER BY p.scheduled_for LIMIT 30", [now()]);
        $done = []; // brand id => ['published' => [...], 'failed' => [...]] for the confirmation email
        foreach ($due as $p) {
            if ($deadline && microtime(true) > $deadline) {
                break;
            }
            try {
                $acc = SocialAccounts::account((int) $p['brand_id'], $p['platform']);
                $link = null;
                if (($p['image_path'] ?? '') === 'redraw' || ($acc && in_array($p['platform'], ['instagram', 'tiktok'], true) && empty($p['image_path']))) {
                    // Instagram and TikTok cannot post text alone: draw the branded picture now.
                    self::refreshImage((int) $p['id'], DB::first('SELECT * FROM brands WHERE id = ?', [$p['brand_id']]));
                    $p = array_merge($p, DB::first('SELECT image_path FROM posts WHERE id = ?', [$p['id']]) ?? []);
                }
                if ($acc) {
                    $link = SocialAccounts::publish($acc, $p);
                } elseif ($p['webhook_url']) {
                    $res = Http::request('POST', $p['webhook_url'], ['Content-Type: application/json'], json_encode(self::webhookPayload($p)), 20);
                    if ($res['status'] < 200 || $res['status'] >= 300) {
                        throw new \RuntimeException('The publishing webhook answered HTTP ' . $res['status'] . '.');
                    }
                } else {
                    throw new \RuntimeException('Connect ' . (self::PLATFORMS[$p['platform']] ?? $p['platform']) . ' in brand settings so this post can go out.');
                }
                DB::update('posts', ['status' => 'published', 'published_at' => now(), 'publish_error' => null, 'external_url' => $link, 'updated_at' => now()], 'id = :id', ['id' => $p['id']]);
                if ($acc && !empty($acc['error'])) {
                    DB::update('social_accounts', ['error' => null, 'updated_at' => now()], 'id = :id', ['id' => $acc['id']]); // it works again
                }
                $log[] = "Published post {$p['id']} to {$p['platform']}";
                $done[(int) $p['brand_id']]['published'][] = array_merge($p, ['external_url' => $link]);
            } catch (\Throwable $e) {
                $msg = mb_substr($e->getMessage(), 0, 250);
                $giveUp = !empty($p['publish_error']) || str_starts_with($msg, 'Connect ');
                DB::update('posts', ['publish_error' => $msg, 'status' => $giveUp ? 'approved' : 'scheduled', 'updated_at' => now()], 'id = :id', ['id' => $p['id']]);
                if ($acc ?? null) {
                    DB::update('social_accounts', ['error' => $msg, 'updated_at' => now()], 'id = :id', ['id' => $acc['id']]);
                }
                Log::error("Publishing post {$p['id']} failed: " . $msg);
                $log[] = "Post {$p['id']} failed: " . $msg;
                if ($giveUp) {
                    $done[(int) $p['brand_id']]['failed'][] = array_merge($p, ['publish_error' => $msg]);
                }
            }
        }
        foreach ($done as $brandId => $res) {
            $log = array_merge($log, self::notifyPublished($brandId, $res['published'] ?? [], $res['failed'] ?? []));
        }
        return $log;
    }

    /** One email per brand per run: which posts went live (with links), and any that could not be posted. */
    private static function notifyPublished(int $brandId, array $published, array $failed): array
    {
        try {
            $b = DB::first('SELECT b.*, a.name AS agent_name, a.slug AS agent_slug FROM brands b JOIN agents a ON a.id = b.agent_id WHERE b.id = ?', [$brandId]);
            $r = $b ? Autopilot::recipient($b, $failed ? 'approved' : 'published') : null;
            if (!$r) {
                return [];
            }
            [$to, $name, $link] = $r;
            $n = count($published);
            $subject = $n
                ? $b['agent_name'] . ' posted ' . $n . ' ' . ($n === 1 ? 'post' : 'posts') . ' for ' . $b['name'] . ($failed ? ' (' . count($failed) . ' could not be posted)' : '')
                : $b['agent_name'] . ' could not post ' . count($failed) . ' ' . (count($failed) === 1 ? 'post' : 'posts') . ' for ' . $b['name'];
            $html = \App\Core\View::render('emails/posts-published', ['b' => $b, 'name' => $name, 'link' => $link, 'published' => $published, 'failed' => $failed, 'platforms' => self::PLATFORMS]);
            $ok = \App\Core\Mailer::send($to, $subject, $html);
            return [$ok ? "Brand $brandId: confirmation emailed to $to" : "Brand $brandId: confirmation email to $to failed"];
        } catch (\Throwable $e) {
            Log::error("Post confirmation email for brand $brandId: " . $e->getMessage());
            return ["Brand $brandId: confirmation email failed: " . $e->getMessage()];
        }
    }

    /**
     * The contact lines added to the end of posts, for example
     * "📞 Call us: 020 3355 4947 / 📧 Email: info@… / 🌐 www.…". Empty when no details are saved.
     */
    public static function contactBlock(array $brand, string $platform = ''): string
    {
        $phone = trim((string) ($brand['phone'] ?? ''));
        $email = trim((string) ($brand['email'] ?? ''));
        $site = PostImage::site($brand['website'] ?? '');
        $lines = [];
        if ($phone !== '') {
            $lines[] = "📞 Call us: $phone";
        }
        if ($email !== '' && $platform !== 'x') {
            $lines[] = "📧 Email: $email";
        }
        if ($site !== '') {
            $lines[] = "🌐 $site";
        }
        return implode("\n", $lines);
    }

    /**
     * The exact text that gets published: post, contact details (if switched on) and hashtags.
     * Works with a post row joined to its brand (brand_phone, brand_email, brand_website, contact_in_text).
     */
    public static function fullText(array $p): string
    {
        $text = trim((string) $p['content']);
        if ((int) ($p['contact_in_text'] ?? 0) === 1) {
            $block = self::contactBlock(['phone' => $p['brand_phone'] ?? '', 'email' => $p['brand_email'] ?? '', 'website' => $p['brand_website'] ?? ''], (string) $p['platform']);
            // Skip lines the post already contains, so details never appear twice.
            $keep = array_filter(explode("\n", $block), function ($line) use ($text) {
                $value = trim(preg_replace('/^\S+\s+(Call us:|Email:)?/u', '', $line));
                return $value !== '' && mb_stripos(str_replace(' ', '', $text), str_replace(' ', '', $value)) === false;
            });
            if ($keep) {
                $text .= "\n\n" . implode("\n", $keep);
            }
        }
        if (!empty($p['hashtags'])) {
            $text .= "\n\n" . $p['hashtags'];
        }
        if ($p['platform'] === 'x' && mb_strlen($text) > 280) {
            // X is short: keep the post and hashtags, drop the contact lines if they do not fit.
            $text = trim($p['content'] . (!empty($p['hashtags']) ? "\n\n" . $p['hashtags'] : ''));
        }
        return $text;
    }

    public static function webhookPayload(array $p): array
    {
        return [
            'post_id' => (int) $p['id'],
            'brand' => $p['brand_name'] ?? '',
            'platform' => $p['platform'],
            'text' => self::fullText($p),
            'content' => $p['content'],
            'hashtags' => $p['hashtags'],
            'image_url' => !empty($p['image_path']) ? url('/' . $p['image_path']) : null,
            'image_idea' => $p['image_idea'],
            'scheduled_for' => date('c', strtotime((string) $p['scheduled_for'])),
        ];
    }
}
