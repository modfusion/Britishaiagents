<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/**
 * Engine for custom agents built in the admin panel: the agent's instructions and knowledge,
 * a chat to work with it, and scheduled tasks whose results are emailed.
 */
final class AssistantEngine
{
    public const CADENCES = ['daily' => 'Every weekday', 'weekly' => 'Every week', 'monthly' => 'Every month'];

    public static function system(array $agent, string $who = ''): string
    {
        return trim((string) $agent['instructions'] ?: "You are {$agent['name']}, " . role_text((string) $agent['role']) . ' for UK businesses.')
            . "\n\nYour name is {$agent['name']}. Today is " . date('l j F Y') . " (UK). Write in plain UK English. Be accurate: if you do not know something, say so rather than guessing."
            . ($who !== '' ? "\nYou are working for: $who." : '')
            . (trim((string) ($agent['knowledge'] ?? '')) !== '' ? "\n\nKnowledge to use first (from the business):\n" . $agent['knowledge'] : '');
    }

    /** Send one message in a chat and return the agent's answer. */
    public static function reply(array $agent, array $chat, string $message, string $who): string
    {
        $msgs = DB::select('SELECT role, content FROM chat_messages WHERE chat_id = ? ORDER BY id DESC LIMIT 16', [$chat['id']]);
        $history = '';
        foreach (array_reverse($msgs) as $m) {
            $history .= ($m['role'] === 'user' ? 'Customer' : $agent['name']) . ': ' . mb_substr($m['content'], 0, 3000) . "\n\n";
        }
        $prompt = ($history !== '' ? "Conversation so far:\n\n$history" : '') . "Customer: $message\n\nReply as {$agent['name']}. Return only your reply.";
        AI::label('assistant', $chat);
        return trim(AI::complete(self::system($agent, $who), $prompt, 2500));
    }

    public static function nextRun(string $cadence, int $day, int $hour, ?int $from = null): string
    {
        $from ??= time();
        $hour = max(6, min(20, $hour));
        $t = strtotime(date('Y-m-d', $from) . sprintf(' %02d:00:00', $hour));
        for ($i = 0; $i < 400; $i++) {
            $ok = match ($cadence) {
                'daily' => (int) date('N', $t) <= 5,
                'weekly' => (int) date('N', $t) === max(1, min(7, $day)),
                default => (int) date('j', $t) === max(1, min(28, $day)),
            };
            if ($ok && $t > $from + 60) {
                return date('Y-m-d H:i:s', $t);
            }
            $t = strtotime('+1 day', $t);
        }
        return date('Y-m-d H:i:s', strtotime('+1 week', $from));
    }

    /** Run one scheduled task now and email the result. */
    public static function runTask(array $task): string
    {
        $agent = DB::first('SELECT * FROM agents WHERE id = ?', [$task['agent_id']]);
        if (!$agent) {
            throw new \RuntimeException('This agent no longer exists.');
        }
        [$to, $who, $name, $link] = self::owner($task, $agent);
        AI::label('assistant', $task);
        $result = trim(AI::complete(self::system($agent, $who), "Scheduled task: {$task['title']}\n\n{$task['prompt']}\n\nDo the task now and write the result ready to read. Use short headings and lists where they help.", 3500));
        DB::update('agent_tasks', ['last_at' => now(), 'last_result' => $result, 'error' => null,
            'next_at' => self::nextRun($task['cadence'], (int) $task['day'], (int) $task['hour']), 'updated_at' => now()], 'id = :id', ['id' => $task['id']]);
        $to = $task['email_to'] ?: $to;
        if ($to) {
            Mailer::send((string) $to, $agent['name'] . ': ' . $task['title'], View::render('emails/task-result', ['name' => $name, 'agent' => $agent, 'task' => $task, 'result' => $result, 'link' => $link]));
        }
        return $result;
    }

    private static function owner(array $row, array $agent): array
    {
        if ($row['owner_type'] === 'internal') {
            return [Settings::get('notify_email') ?: Settings::get('contact_email'), Settings::get('company_name', 'British AI Agents'), 'team', url('/admin/marketing/' . $agent['slug'])];
        }
        $c = DB::first('SELECT * FROM customers WHERE id = ?', [$row['owner_id']]);
        return [$c['email'] ?? null, trim(($c['company'] ?? '') ?: ($c['name'] ?? '')), explode(' ', (string) ($c['name'] ?? 'there'))[0], url('/app/agents/' . $agent['slug'])];
    }

    /** Called by the scheduled task every 10 minutes. */
    public static function dueTasks(float $deadline): array
    {
        $log = [];
        foreach (DB::select('SELECT * FROM agent_tasks WHERE active = 1 AND next_at <= ? ORDER BY next_at LIMIT 3', [now()]) as $t) {
            if (microtime(true) > $deadline) {
                break;
            }
            if ($t['owner_type'] === 'customer' && !Entitlements::forAgent((int) $t['owner_id'], (int) $t['agent_id'])) {
                DB::update('agent_tasks', ['active' => 0, 'error' => 'Paused: no active subscription.', 'updated_at' => now()], 'id = :id', ['id' => $t['id']]);
                continue;
            }
            if (($why = AgentControl::blocked((string) $t['owner_type'], (int) $t['owner_id'], (int) $t['agent_id'])) !== null) {
                DB::update('agent_tasks', ['error' => mb_substr('Waiting: ' . $why, 0, 250), 'next_at' => date('Y-m-d H:i:s', time() + 3600), 'updated_at' => now()], 'id = :id', ['id' => $t['id']]);
                continue;
            }
            try {
                self::runTask($t);
                Entitlements::addUsage($t['owner_type'] === 'internal' ? 'internal' : 'c' . $t['owner_id'], 'messages', 1);
                $log[] = "Task {$t['id']} done";
            } catch (\Throwable $e) {
                DB::update('agent_tasks', ['error' => mb_substr($e->getMessage(), 0, 250), 'next_at' => date('Y-m-d H:i:s', time() + 3600), 'updated_at' => now()], 'id = :id', ['id' => $t['id']]);
                Log::error("Task {$t['id']}: " . $e->getMessage());
                $log[] = "Task {$t['id']} failed: " . $e->getMessage();
            }
        }
        return $log;
    }
}
