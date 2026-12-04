<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\View;

/** Ray, the Email Manager: reads, sorts, drafts, sends and chases. */
final class InboxEngine
{
    public const CATEGORIES = [
        'enquiry' => 'New enquiry', 'client' => 'Client', 'billing' => 'Invoices and payments', 'supplier' => 'Supplier',
        'internal' => 'Team', 'newsletter' => 'Newsletter or marketing', 'notification' => 'Notification', 'spam' => 'Spam', 'other' => 'Other',
    ];
    public const STATUSES = ['new' => 'To review', 'replied' => 'Replied', 'auto_sent' => 'Answered by Ray', 'done' => 'Done'];

    // ------------------------------------------------------------ connection

    public static function usesOAuth(array $mb): bool
    {
        return isset(MailOAuth::PROVIDERS[(string) ($mb['auth_type'] ?? '')]);
    }

    /** Google shows app passwords as "abcd efgh ijkl mnop"; the spaces are not part of the password. */
    public static function cleanPassword(string $pass, string $host): string
    {
        $pass = trim($pass);
        return preg_match('/gmail|google|mail\.me\.com|icloud/i', $host) ? (string) preg_replace('/\s+/', '', $pass) : $pass;
    }

    public static function imap(array $mb): Imap
    {
        $imap = new Imap($mb['imap_host'], (int) $mb['imap_port'], $mb['imap_enc']);
        $imap->connect();
        if (self::usesOAuth($mb)) {
            $imap->loginOAuth($mb['email'], MailOAuth::accessToken($mb));
        } else {
            $imap->login($mb['username'], self::cleanPassword(Crypt::decrypt($mb['password']), (string) $mb['imap_host']));
        }
        return $imap;
    }

    public static function smtpConfig(array $mb): array
    {
        if (self::usesOAuth($mb)) {
            return ['host' => $mb['smtp_host'], 'port' => (int) $mb['smtp_port'], 'enc' => $mb['smtp_enc'], 'user' => $mb['email'], 'pass' => '', 'oauth' => MailOAuth::accessToken($mb)];
        }
        return ['host' => $mb['smtp_host'], 'port' => (int) $mb['smtp_port'], 'enc' => $mb['smtp_enc'], 'user' => $mb['username'], 'pass' => self::cleanPassword(Crypt::decrypt($mb['password']), (string) $mb['smtp_host'])];
    }

    /** Check a mailbox works before saving it: log in, open the inbox and find Drafts. */
    public static function test(array $mb): array
    {
        $imap = self::imap($mb);
        try {
            $imap->select('INBOX');
            $drafts = $imap->draftsFolder();
        } finally {
            $imap->logout();
        }
        return ['drafts' => $drafts];
    }

    // ------------------------------------------------------------ reading and sorting

    /** Fetch new messages; sort and draft up to $max of them. Returns number processed. */
    public static function sync(array $mb, string $instructions, int $max = 10): int
    {
        $imap = self::imap($mb);
        $processed = 0;
        try {
            $validity = $imap->select('INBOX');
            $lastUid = (int) $mb['last_uid'];
            if ((int) $mb['uidvalidity'] !== 0 && $validity !== (int) $mb['uidvalidity']) {
                $lastUid = 0; // mailbox was rebuilt by the provider; start again from recent mail
            }
            $uids = array_slice($imap->newUids($lastUid), 0, $max);
            foreach ($uids as $uid) {
                $msg = $imap->fetch($uid);
                $lastUid = max($lastUid, $uid);
                if (!$msg || DB::first('SELECT id FROM emails WHERE mailbox_id = ? AND uid = ?', [$mb['id'], $uid])) {
                    continue;
                }
                $m = Mime::parse($msg['raw']);
                if ($m['from_email'] === strtolower($mb['email'])) {
                    continue; // our own sent copies
                }
                $id = DB::insert('emails', [
                    'mailbox_id' => $mb['id'], 'uid' => $uid,
                    'message_id' => mb_substr($m['message_id'], 0, 255) ?: null,
                    'refs' => mb_substr($m['references'], 0, 4000) ?: null,
                    'from_name' => mb_substr($m['from_name'], 0, 190) ?: null,
                    'from_email' => mb_substr($m['from_email'], 0, 190) ?: null,
                    'reply_to' => mb_substr($m['reply_to'], 0, 190) ?: null,
                    'subject' => mb_substr($m['subject'], 0, 500) ?: '(no subject)',
                    'body' => $m['text'],
                    'received_at' => date('Y-m-d H:i:s', $m['date'] ?: $msg['date']),
                    'automated' => $m['auto'] ? 1 : 0,
                    'status' => 'new',
                    'created_at' => now(),
                ]);
                self::chaserReplyCheck($mb, $m['from_email']);
                self::triage(DB::first('SELECT * FROM emails WHERE id = ?', [$id]), $mb, $instructions);
                $labelled = (string) DB::value('SELECT labels FROM emails WHERE id = ?', [$id]);
                if ($labelled !== '') {
                    self::applyLabels($imap, $mb, $uid, explode(',', $labelled));
                }
                if (!$m['auto']) {
                    $processed++; // only emails the AI read count towards the plan allowance
                }
            }
            DB::update('mailboxes', ['uidvalidity' => $validity, 'last_uid' => $lastUid, 'last_sync_at' => now(), 'sync_error' => null, 'updated_at' => now()], 'id = :id', ['id' => $mb['id']]);
        } finally {
            $imap->logout();
        }
        return $processed;
    }

    /** Categories Ray never drafts replies for, whatever the settings say. */
    public const NEVER_DRAFT = ['newsletter', 'notification', 'spam'];
    public const DEFAULT_DRAFT = ['enquiry', 'client', 'billing', 'supplier', 'internal', 'other'];
    public const LENGTHS = ['short' => 'Short: a few lines', 'medium' => 'Normal: a short paragraph or two', 'detailed' => 'Detailed: as long as the question needs'];
    public const PRIORITIES = ['low' => 'Every email that needs a reply', 'normal' => 'Normal and urgent emails only', 'urgent' => 'Urgent emails only'];
    /** How sure Ray must be before sending a reply by itself (0 to 100). */
    public const SEND_CONFIDENCE = 85;

    public static function draftCategories(array $mb): array
    {
        $raw = (string) ($mb['draft_categories'] ?? implode(',', self::DEFAULT_DRAFT));
        return array_values(array_diff(array_intersect(array_map('trim', explode(',', $raw)), array_keys(self::CATEGORIES)), self::NEVER_DRAFT));
    }

    public static function sendCategories(array $mb): array
    {
        return array_values(array_diff(array_intersect(array_map('trim', explode(',', (string) ($mb['send_categories'] ?? 'enquiry'))), array_keys(self::CATEGORIES)), self::NEVER_DRAFT));
    }

    /** Is this sender on the mailbox's "never draft for" list? Lines can be an address or a domain (@hmrc.gov.uk or hmrc.gov.uk). */
    public static function skippedSender(array $mb, string $from): bool
    {
        $from = strtolower(trim($from));
        if ($from === '') {
            return false;
        }
        foreach (preg_split('/[\r\n,;]+/', strtolower((string) ($mb['skip_senders'] ?? ''))) as $rule) {
            $rule = trim($rule);
            if ($rule === '') {
                continue;
            }
            if (str_contains($rule, '@') && $rule[0] !== '@') {
                if ($from === $rule) {
                    return true;
                }
                continue;
            }
            $domain = ltrim($rule, '@');
            if (str_ends_with($from, '@' . $domain) || str_ends_with($from, '.' . $domain)) {
                return true;
            }
        }
        return false;
    }

    /** Should Ray write a draft for this sorted email? Returns null when yes, or the reason it did not. */
    public static function draftSkipReason(array $mb, array $email): ?string
    {
        if (empty($email['needs_reply'])) {
            return 'No reply needed.';
        }
        if (!in_array($email['category'], self::draftCategories($mb), true)) {
            return 'Ray does not draft replies for ' . strtolower(self::CATEGORIES[$email['category']] ?? 'this kind of') . ' emails in this mailbox.';
        }
        $rank = ['low' => 0, 'normal' => 1, 'urgent' => 2];
        if (($rank[$email['priority']] ?? 1) < ($rank[$mb['draft_priority'] ?? 'low'] ?? 0)) {
            return 'Ray only drafts replies for ' . ($mb['draft_priority'] === 'urgent' ? 'urgent' : 'normal and urgent') . ' emails in this mailbox.';
        }
        if (self::skippedSender($mb, (string) $email['from_email'])) {
            return 'This sender is on the "never draft" list.';
        }
        return null;
    }

    /** Sort one email (fast model) and, when the settings say so, draft a reply (main model). Automated mail is sorted without AI. */
    public static function triage(array $email, array $mb, string $instructions): void
    {
        if ((int) $email['automated'] === 1) {
            DB::update('emails', ['category' => 'newsletter', 'priority' => 'low', 'needs_reply' => 0, 'summary' => 'Automated or bulk email.', 'status' => 'done'], 'id = :id', ['id' => $email['id']]);
            return;
        }
        $labels = self::labels($mb);
        $profile = self::profile($mb) . ($labels ? "Labels you can apply (use only these names):\n" . implode("\n", array_map(fn($l) => '- ' . $l['name'] . ($l['rule'] !== '' ? ': ' . $l['rule'] : ''), $labels)) . "\n" : '');
        $prompt = $profile . "\n\nNew email received " . uk_date($email['received_at'], true) . ":\n"
            . "From: {$email['from_name']} <{$email['from_email']}>\nSubject: {$email['subject']}\n\n" . mb_substr((string) $email['body'], 0, 5000)
            . "\n\nSort this email. Return JSON: {\"category\": one of [" . implode(', ', array_keys(self::CATEGORIES)) . "], \"priority\": \"urgent\" | \"normal\" | \"low\", "
            . "\"needs_reply\": true or false (does a person need to write back?), \"summary\": one sentence of what they want, \"labels\": a list of label names that fit (may be empty)}. "
            . "Urgent means a deadline within 2 days, a complaint, a legal or tax risk, or a client who is clearly waiting. "
            . "\"notification\" is any automatic message from a system or service (receipts, alerts, confirmations, reminders); \"newsletter\" is marketing or promotional email. Spam, newsletters and notifications never need a reply.";
        try {
            $out = AI::as('ella', fn() => AI::json($instructions ?: 'You are a careful email assistant for a UK business.', $prompt, 500), true, $mb);
            $cat = isset(self::CATEGORIES[$out['category'] ?? '']) ? $out['category'] : 'other';
            $needs = !empty($out['needs_reply']) && !in_array($cat, self::NEVER_DRAFT, true);
            $picked = [];
            foreach ((array) ($out['labels'] ?? []) as $n) {
                foreach ($labels as $l) {
                    if (mb_strtolower(trim((string) $n)) === mb_strtolower($l['name'])) {
                        $picked[] = $l['name'];
                    }
                }
            }
            $sorted = [
                'labels' => $picked ? implode(',', array_unique($picked)) : null,
                'category' => $cat,
                'priority' => in_array($out['priority'] ?? '', ['urgent', 'normal', 'low'], true) ? $out['priority'] : 'normal',
                'needs_reply' => $needs ? 1 : 0,
                'summary' => mb_substr((string) ($out['summary'] ?? ''), 0, 500),
                'status' => in_array($cat, ['spam', 'newsletter'], true) ? 'done' : 'new',
                'error' => null,
                'draft_note' => null,
            ];
            DB::update('emails', $sorted, 'id = :id', ['id' => $email['id']]);
            $email = array_merge($email, $sorted);
            if (($why = self::draftSkipReason($mb, $email)) !== null) {
                if ($needs) {
                    DB::update('emails', ['draft_note' => mb_substr($why . ' Press "Write a reply" if you want one.', 0, 255)], 'id = :id', ['id' => $email['id']]);
                }
                return;
            }
            $r = self::writeReply($email, $mb, $instructions);
            DB::update('emails', ['draft' => $r['reply'], 'draft_ray' => $r['reply'], 'confidence' => $r['confidence'], 'draft_note' => $r['missing'] !== '' ? mb_substr('Check: ' . $r['missing'], 0, 255) : null], 'id = :id', ['id' => $email['id']]);
            $email = DB::first('SELECT * FROM emails WHERE id = ?', [$email['id']]);
            $mayAutoSend = (int) $mb['auto_send'] === 1 && in_array($cat, self::sendCategories($mb), true) && $r['confidence'] >= self::SEND_CONFIDENCE && $r['missing'] === '';
            if ($mayAutoSend) {
                self::send($email, $mb, $r['reply'], 'auto_sent');
                DB::update('emails', ['outcome' => 'auto'], 'id = :id', ['id' => $email['id']]);
            } elseif ((int) $mb['save_drafts'] === 1) {
                self::saveToDrafts($email, $mb, $r['reply']);
            }
        } catch (\Throwable $e) {
            DB::update('emails', ['error' => mb_substr($e->getMessage(), 0, 250), 'needs_reply' => 1], 'id = :id', ['id' => $email['id']]);
            Log::error("Ray triage {$email['id']}: " . $e->getMessage());
        }
    }

    /** Earlier messages in the same conversation (theirs and our replies), oldest first, for context. */
    public static function thread(array $email, array $mb, int $max = 4): string
    {
        $ids = array_filter(preg_split('/\s+/', trim((string) $email['refs'])), fn($x) => $x !== '');
        $rows = [];
        if ($ids) {
            $ids = array_slice(array_values(array_unique($ids)), -20);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $rows = DB::select("SELECT * FROM emails WHERE mailbox_id = ? AND id <> ? AND message_id IN ($in) ORDER BY received_at DESC LIMIT $max", array_merge([$mb['id'], $email['id']], $ids));
        }
        if (!$rows && $email['from_email']) {
            // Same person and subject within 60 days, for mail clients that drop the conversation headers.
            $subject = trim((string) preg_replace('/^((re|fw|fwd|aw)\s*:\s*)+/i', '', (string) $email['subject']));
            if ($subject !== '') {
                $rows = DB::select("SELECT * FROM emails WHERE mailbox_id = ? AND id <> ? AND from_email = ? AND received_at >= ? AND received_at <= ? AND (subject = ? OR subject LIKE ?) ORDER BY received_at DESC LIMIT $max",
                    [$mb['id'], $email['id'], $email['from_email'], date('Y-m-d H:i:s', strtotime('-60 days')), (string) $email['received_at'], $subject, '%: ' . $subject]);
            }
        }
        if (!$rows) {
            return '';
        }
        $out = "Earlier in this conversation (oldest first):\n";
        foreach (array_reverse($rows) as $r) {
            $out .= '--- ' . uk_date($r['received_at'], true) . " from {$r['from_name']} <{$r['from_email']}>:\n" . mb_substr(self::stripQuoted((string) $r['body']), 0, 1500) . "\n";
            if (in_array($r['status'], ['replied', 'auto_sent'], true) && $r['draft']) {
                $out .= '--- Our reply' . ($r['replied_at'] ? ' ' . uk_date($r['replied_at'], true) : '') . ":\n" . mb_substr((string) $r['draft'], 0, 1200) . "\n";
            }
        }
        return $out;
    }

    /** Drop quoted earlier messages from an email body. */
    private static function stripQuoted(string $text): string
    {
        $out = [];
        foreach (preg_split('/\r?\n/', $text) as $line) {
            if (preg_match('/^(On .{5,120} wrote:|-----\s*Original Message|From: .+@.+|_{5,})/i', trim($line))) {
                break;
            }
            if (!str_starts_with(ltrim($line), '>')) {
                $out[] = $line;
            }
        }
        return trim(implode("\n", $out));
    }

    /** Write a reply with the main model. Returns ['reply' => text with sign-off, 'confidence' => 0-100, 'missing' => what the owner should check]. */
    public static function writeReply(array $email, array $mb, string $instructions, string $request = '', string $current = ''): array
    {
        $len = ['short' => 'Keep it short: 2 to 4 sentences.', 'medium' => 'Keep it brief: usually under 150 words.', 'detailed' => 'Answer fully, but no longer than needed (under 300 words).'][$mb['reply_length'] ?? 'medium'] ?? '';
        $voice = (int) ($mb['use_voice'] ?? 1) === 1 && trim((string) ($mb['voice'] ?? '')) !== '' ? "How the owner writes (match this style closely):\n" . trim((string) $mb['voice']) . "\n" : '';
        $prompt = self::profile($mb) . $voice . "\n" . self::thread($email, $mb)
            . "\nEmail to answer, received " . uk_date($email['received_at'], true) . ":\nFrom: {$email['from_name']} <{$email['from_email']}>\nSubject: {$email['subject']}\n\n" . mb_substr(self::stripQuoted((string) $email['body']) ?: (string) $email['body'], 0, 6000)
            . ($current !== '' ? "\n\nCurrent draft reply:\n$current" : '')
            . "\n\nWrite the reply" . ($request !== '' ? ", with this change requested by the owner: $request" : '') . ". $len Use British English. "
            . 'Only state facts given above; never invent prices, dates, promises or details. Do not add a sign-off or signature: it is added for you. '
            . 'Return JSON: {"reply": the reply text, "confidence": 0 to 100 (how sure you are the reply is right and complete using only the facts above), '
            . '"missing": a short note of anything the owner must check or fill in, or "" if nothing}.';
        AI::label('ella', $mb);
        $out = AI::json($instructions ?: 'You are a careful email assistant for a UK business.', $prompt, 1600);
        $reply = trim((string) ($out['reply'] ?? ''));
        if ($reply === '') {
            throw new \RuntimeException('The AI did not write a reply. Try again.');
        }
        return ['reply' => self::withSignature($reply, $mb), 'confidence' => max(0, min(100, (int) ($out['confidence'] ?? 0))), 'missing' => mb_substr(trim((string) ($out['missing'] ?? '')), 0, 220)];
    }

    /**
     * Learn how the owner writes from their recent sent email and save a short style guide.
     * Returns the style guide. Uses one main-model call.
     */
    public static function learnVoice(array $mb): string
    {
        $imap = self::imap($mb);
        $samples = [];
        try {
            $folder = $imap->sentFolder();
            if (!$folder) {
                throw new \RuntimeException('Could not find the Sent folder in this mailbox.');
            }
            $imap->select($folder);
            foreach (array_reverse($imap->lastUids(60)) as $uid) {
                $msg = $imap->fetch($uid);
                if (!$msg) {
                    continue;
                }
                $m = Mime::parse($msg['raw']);
                $text = self::stripQuoted((string) $m['text']);
                if (mb_strlen($text) < 40 || $m['auto']) {
                    continue;
                }
                $samples[] = 'Subject: ' . mb_substr((string) $m['subject'], 0, 120) . "\n" . mb_substr($text, 0, 900);
                if (count($samples) >= 25) {
                    break;
                }
            }
        } finally {
            $imap->logout();
        }
        if (count($samples) < 3) {
            throw new \RuntimeException('Not enough sent emails to learn from yet (at least 3 written replies are needed).');
        }
        $prompt = "Here are recent emails written by the owner of this mailbox:\n\n" . implode("\n\n=====\n\n", $samples)
            . "\n\nDescribe how they write so another writer can copy their style. Cover: greeting, sign-off words (not the signature block), typical length, tone and formality, "
            . "sentence style, words and phrases they often use, things they avoid, and British or American spelling. "
            . "Write it as 6 to 10 short bullet points, under 150 words in total. Do not include names of their clients or any private details.";
        AI::label('ella', $mb);
        $voice = trim(AI::complete('You analyse writing style precisely and briefly.', $prompt, 600));
        DB::update('mailboxes', ['voice' => mb_substr($voice, 0, 2000), 'voice_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => $mb['id']]);
        return $voice;
    }

    /** How the drafts Ray wrote were used, for the last $days days, across these mailboxes. */
    public static function draftStats(array $mailboxIds, int $days = 30): array
    {
        $s = ['written' => 0, 'unedited' => 0, 'rewritten' => 0, 'edited' => 0, 'discarded' => 0, 'auto' => 0, 'to_app' => 0, 'waiting' => 0];
        if (!$mailboxIds) {
            return $s + ['as_written_pct' => null];
        }
        $in = implode(',', array_map('intval', $mailboxIds));
        foreach (DB::select("SELECT outcome, status, COUNT(*) n FROM emails WHERE mailbox_id IN ($in) AND (draft_ray IS NOT NULL OR outcome IN ('auto','unedited','rewritten','edited','discarded','to_app')) AND created_at >= ? GROUP BY outcome, status", [date('Y-m-d H:i:s', strtotime("-$days days"))]) as $r) {
            $n = (int) $r['n'];
            $s['written'] += $n;
            $o = (string) $r['outcome'];
            if (isset($s[$o])) {
                $s[$o] += $n;
            } elseif ($o === '' && $r['status'] === 'new') {
                $s['waiting'] += $n;
            }
        }
        $decided = $s['unedited'] + $s['rewritten'] + $s['edited'] + $s['discarded'] + $s['auto'];
        $s['as_written_pct'] = $decided ? (int) round(($s['unedited'] + $s['auto']) / $decided * 100) : null;
        return $s;
    }

    /** The mailbox's own labels: [['name' => 'Government', 'rule' => 'Emails from HMRC or Companies House'], ...] */
    public static function labels(array $mb): array
    {
        $out = [];
        foreach ((array) (json_decode((string) ($mb['labels'] ?? ''), true) ?: []) as $l) {
            $name = trim(preg_replace('/[^\p{L}\p{N} &\-]/u', '', (string) ($l['name'] ?? '')));
            if ($name !== '') {
                $out[mb_strtolower($name)] = ['name' => mb_substr($name, 0, 40), 'rule' => mb_substr(trim((string) ($l['rule'] ?? '')), 0, 300)];
            }
        }
        return array_values($out);
    }

    /** Put the email's labels into the mailbox itself, if the owner wants that. */
    private static function applyLabels(Imap $imap, array $mb, int $uid, array $names): void
    {
        $mode = (string) ($mb['label_mode'] ?? 'auto');
        if (!$names || $mode === 'off') {
            return;
        }
        try {
            if (str_contains((string) $mb['imap_host'], 'gmail')) {
                $imap->gmailLabels($uid, array_map(fn($n) => 'Ray/' . $n, $names));
            } elseif ($mode === 'folders') {
                $d = $imap->delimiter();
                foreach ($names as $n) {
                    $imap->copyTo($uid, ($d === '.' ? 'INBOX.' : '') . 'Ray' . $d . $n);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Ray labels: ' . $e->getMessage());
        }
    }

    private static function profile(array $mb): string
    {
        return "Mailbox owner: " . ($mb['from_name'] ?: $mb['label']) . " <{$mb['email']}>\n"
            . ($mb['about'] ? "About the business: {$mb['about']}\n" : '')
            . ($mb['tone'] ? "Tone of voice: {$mb['tone']}\n" : '')
            . ($mb['rules'] ? "Rules to follow: {$mb['rules']}\n" : '');
    }

    private static function withSignature(string $reply, array $mb): string
    {
        $sig = trim((string) $mb['signature']);
        return ($sig !== '' && !str_contains($reply, $sig)) ? rtrim($reply) . "\n\n" . $sig : $reply;
    }

    /** Write (or rewrite) the draft on request. Counts as a rewrite when a draft already existed. */
    public static function redraft(array $email, array $mb, string $instructions, string $request): string
    {
        $r = self::writeReply($email, $mb, $instructions, $request, (string) $email['draft']);
        DB::update('emails', ['draft' => $r['reply'], 'draft_ray' => $r['reply'], 'needs_reply' => 1, 'error' => null, 'confidence' => $r['confidence'],
            'draft_note' => $r['missing'] !== '' ? mb_substr('Check: ' . $r['missing'], 0, 255) : null,
            'rewrites' => (int) $email['rewrites'] + ($email['draft_ray'] ? 1 : 0)], 'id = :id', ['id' => $email['id']]);
        return $r['reply'];
    }

    /** Record how Ray's draft was used when the owner sends or dismisses an email. */
    public static function outcomeFor(array $email, string $action, string $text = ''): ?string
    {
        if (!$email['draft_ray']) {
            return $action === 'send' ? 'manual' : null;
        }
        $norm = fn(string $t) => preg_replace('/\s+/', ' ', trim($t));
        return match ($action) {
            'send' => $norm($text) === $norm((string) $email['draft_ray']) ? ((int) $email['rewrites'] > 0 ? 'rewritten' : 'unedited') : 'edited',
            'drafts' => 'to_app',
            'done' => 'discarded',
            default => null,
        };
    }

    // ------------------------------------------------------------ sending

    private static function replySubject(string $subject): string
    {
        return preg_match('/^re:/i', trim($subject)) ? trim($subject) : 'Re: ' . trim($subject);
    }

    public static function send(array $email, array $mb, string $text, string $status = 'replied'): void
    {
        $to = $email['reply_to'] ?: $email['from_email'];
        if (!$to || preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon)@/i', $to)) {
            throw new \RuntimeException('This sender cannot receive replies.');
        }
        [$raw] = Mime::build((string) ($mb['from_name'] ?: $mb['label']), $mb['email'], $to, self::replySubject((string) $email['subject']), $text, (string) $email['message_id'], (string) $email['refs']);
        Smtp::send(self::smtpConfig($mb), $mb['email'], $to, $raw);
        DB::update('emails', ['status' => $status, 'draft' => $text, 'replied_at' => now(), 'error' => null], 'id = :id', ['id' => $email['id']]);
        try {
            $imap = self::imap($mb);
            $sent = null;
            foreach (['Sent', 'INBOX.Sent', '[Gmail]/Sent Mail', 'Sent Items', 'Sent Messages'] as $candidate) {
                $r = $imap->command('SELECT "' . $candidate . '"');
                if ($r['status'] === 'OK') {
                    $sent = $candidate;
                    break;
                }
            }
            if ($sent && !str_contains($sent, 'Gmail')) { // Gmail stores sent copies itself
                $imap->append($sent, $raw, '(\\Seen)');
            }
            if ($mb['drafts_folder'] && $email['message_id']) {
                $imap->removeDraftsFor((string) $mb['drafts_folder'], (string) $email['message_id']);
            }
            $imap->logout();
        } catch (\Throwable $e) {
            Log::info('Could not file sent copy: ' . $e->getMessage());
        }
    }

    public static function saveToDrafts(array $email, array $mb, string $text): void
    {
        $imap = self::imap($mb);
        try {
            $folder = $mb['drafts_folder'] ?: $imap->draftsFolder();
            if (!$folder) {
                throw new \RuntimeException('Could not find a Drafts folder in this mailbox.');
            }
            $to = $email['reply_to'] ?: $email['from_email'];
            [$raw] = Mime::build((string) ($mb['from_name'] ?: $mb['label']), $mb['email'], (string) $to, self::replySubject((string) $email['subject']), $text, (string) $email['message_id'], (string) $email['refs']);
            if ($email['message_id']) {
                $imap->removeDraftsFor($folder, (string) $email['message_id']);
            }
            $imap->append($folder, $raw);
            if (!$mb['drafts_folder']) {
                DB::update('mailboxes', ['drafts_folder' => $folder], 'id = :id', ['id' => $mb['id']]);
            }
        } finally {
            $imap->logout();
        }
        DB::update('emails', ['draft' => $text], 'id = :id', ['id' => $email['id']]);
    }

    // ------------------------------------------------------------ chasers

    private static function chaserReplyCheck(array $mb, string $from): void
    {
        if ($from === '') {
            return;
        }
        $rows = DB::select("SELECT * FROM chasers WHERE mailbox_id = ? AND status = 'active' AND LOWER(email) = ?", [$mb['id'], strtolower($from)]);
        foreach ($rows as $c) {
            DB::update('chasers', ['status' => 'replied', 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
        }
    }

    /** Send due reminders (a few per run). */
    public static function runChasers(int $max = 10): array
    {
        $log = [];
        $due = DB::select("SELECT c.*, m.id AS mb_id FROM chasers c JOIN mailboxes m ON m.id = c.mailbox_id WHERE c.status = 'active' AND m.active = 1 AND (c.next_at IS NULL OR c.next_at <= ?) ORDER BY c.next_at LIMIT $max", [now()]);
        foreach ($due as $c) {
            $mb = DB::first('SELECT * FROM mailboxes WHERE id = ?', [$c['mb_id']]);
            if (AgentControl::blocked((string) $mb['owner_type'], (int) $mb['owner_id'], (int) $mb['agent_id']) !== null) {
                DB::update('chasers', ['next_at' => date('Y-m-d H:i:s', time() + 3 * 3600), 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
                continue; // try again later, once the agent is back on
            }
            $agent = DB::first('SELECT instructions FROM agents WHERE id = ?', [$mb['agent_id']]);
            try {
                $n = (int) $c['sent_count'] + 1;
                $prompt = self::profile($mb) . "\n\nWrite reminder number $n (of at most {$c['max_reminders']}) to {$c['name']} <{$c['email']}>.\n"
                    . "What we need from them: {$c['request']}\n" . ($n > 1 ? "Previous reminder sent " . uk_date($c['last_sent_at']) . ". Be a little firmer but stay polite.\n" : "This is the first request: friendly and clear.\n")
                    . 'Keep it under 120 words. Return JSON: {"subject": string, "body": string}.';
                AI::label('ella', $mb);
                $out = AI::json((string) $agent['instructions'], $prompt, 800);
                $body = self::withSignature(trim((string) ($out['body'] ?? '')), $mb);
                $subject = trim((string) ($out['subject'] ?? 'A quick reminder'));
                [$raw] = Mime::build((string) ($mb['from_name'] ?: $mb['label']), $mb['email'], $c['email'], $subject, $body);
                Smtp::send(self::smtpConfig($mb), $mb['email'], $c['email'], $raw);
                $done = $n >= (int) $c['max_reminders'];
                DB::update('chasers', [
                    'sent_count' => $n, 'last_sent_at' => now(), 'last_message' => "Subject: $subject\n\n$body", 'error' => null,
                    'next_at' => date('Y-m-d 09:30:00', strtotime('+' . max(1, (int) $c['cadence_days']) . ' days')),
                    'status' => $done ? 'completed' : 'active', 'updated_at' => now(),
                ], 'id = :id', ['id' => $c['id']]);
                Entitlements::addUsage(($mb['owner_type'] === 'internal' ? 'internal' : 'c' . $mb['owner_id']), 'emails', 1);
                $log[] = "Chaser {$c['id']}: reminder $n sent";
            } catch (\Throwable $e) {
                DB::update('chasers', ['error' => mb_substr($e->getMessage(), 0, 250), 'next_at' => date('Y-m-d H:i:s', strtotime('+6 hours')), 'updated_at' => now()], 'id = :id', ['id' => $c['id']]);
                $log[] = "Chaser {$c['id']} failed: " . $e->getMessage();
            }
        }
        return $log;
    }

    // ------------------------------------------------------------ morning summary

    public static function digest(array $mb, string $link): void
    {
        $since = date('Y-m-d H:i:s', strtotime('-1 day'));
        $rows = DB::select("SELECT * FROM emails WHERE mailbox_id = ? AND status = 'new' AND automated = 0 AND category NOT IN ('spam','newsletter') ORDER BY priority = 'urgent' DESC, needs_reply DESC, received_at DESC LIMIT 25", [$mb['id']]);
        $new = (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND created_at >= ?", [$mb['id'], $since]);
        $handled = (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND created_at >= ? AND status <> 'new'", [$mb['id'], $since]);
        $waiting = (int) DB::value("SELECT COUNT(*) FROM emails WHERE mailbox_id = ? AND status = 'new' AND needs_reply = 1", [$mb['id']]);
        DB::update('mailboxes', ['last_digest_at' => date('Y-m-d')], 'id = :id', ['id' => $mb['id']]);
        if (!$rows && $new === 0) {
            return;
        }
        $name = (string) (DB::value('SELECT name FROM agents WHERE id = ?', [$mb['agent_id']]) ?: 'Your email assistant');
        $to = $mb['owner_type'] === 'internal'
            ? (\App\Core\Settings::get('notify_email') ?: $mb['email'])
            : (DB::value('SELECT email FROM customers WHERE id = ?', [$mb['owner_id']]) ?: $mb['email']);
        $subject = $waiting ? "$name: $waiting email" . ($waiting === 1 ? '' : 's') . ' waiting for your reply' : "$name: your inbox is clear";
        Mailer::send((string) $to, $subject, View::render('emails/inbox-digest', ['mb' => $mb, 'rows' => $rows, 'new' => $new, 'handled' => $handled, 'waiting' => $waiting, 'link' => $link, 'name' => $name]));
    }

    public static function retention(): void
    {
        DB::run("UPDATE emails SET body = NULL, draft = NULL, draft_ray = NULL WHERE created_at < ? AND (body IS NOT NULL OR draft_ray IS NOT NULL)", [date('Y-m-d H:i:s', strtotime('-60 days'))]);
    }
}
