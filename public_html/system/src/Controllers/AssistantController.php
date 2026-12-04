<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Log;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\AI;
use App\Services\AssistantEngine;
use App\Services\Catalog;
use App\Services\Entitlements;

/**
 * Workspace for custom agents (kind "assistant") built in the admin panel.
 * Customers: /app/agents/{slug}/...   Our team: /admin/marketing/{slug}/...
 */
final class AssistantController
{
    private function ctx(string $slug): array
    {
        $agent = Catalog::agent($slug, false);
        if (!$agent || $agent['kind'] !== 'assistant') {
            throw new HttpException(404);
        }
        $agent = DB::first('SELECT * FROM agents WHERE id = ?', [$agent['id']]) + $agent;
        if (str_starts_with(Request::path(), '/admin')) {
            $user = Auth::require();
            return ['agent' => $agent, 'ownerType' => 'internal', 'ownerId' => 0, 'ownerKey' => 'internal', 'who' => 'British AI Agents (our own team)',
                'limits' => ['messages_per_month' => 100000, 'tasks' => 100, 'plan' => 'Internal'], 'base' => '/admin/marketing/' . $slug, 'layout' => 'admin', 'user' => $user];
        }
        $c = CustomerAuth::require();
        $limits = Entitlements::forAgent((int) $c['id'], (int) $agent['id']);
        if (!$limits) {
            Session::flash('error', 'Your plan does not include ' . $agent['name'] . '. Choose a plan to start.');
            redirect('/pricing#' . $slug);
        }
        $limits += ['messages_per_month' => 300, 'tasks' => 3];
        return ['agent' => $agent, 'ownerType' => 'customer', 'ownerId' => (int) $c['id'], 'ownerKey' => 'c' . $c['id'], 'who' => trim(($c['company'] ?: $c['name']) . ' (' . $c['name'] . ')'),
            'limits' => $limits, 'base' => '/app/agents/' . $slug, 'layout' => 'app', 'customer' => $c];
    }

    private function show(array $ctx, string $view, array $data): void
    {
        $data += ['ctx' => $ctx, 'base' => $ctx['base'], 'agent' => $ctx['agent'], 'aiReady' => AI::configured(),
            'used' => Entitlements::usage($ctx['ownerKey'], 'messages')];
        if ($ctx['layout'] === 'admin') {
            echo View::render($view, $data + ['user' => $ctx['user']], 'layouts/admin');
        } else {
            AppController::render($view, $data);
        }
    }

    private function owned(array $ctx): array
    {
        return [$ctx['ownerType'], $ctx['ownerId'], $ctx['agent']['id']];
    }

    private function chats(array $ctx): array
    {
        return DB::select('SELECT * FROM chats WHERE owner_type = ? AND owner_id = ? AND agent_id = ? ORDER BY updated_at DESC LIMIT 50', $this->owned($ctx));
    }

    private function tasks(array $ctx): array
    {
        return DB::select('SELECT * FROM agent_tasks WHERE owner_type = ? AND owner_id = ? AND agent_id = ? ORDER BY created_at', $this->owned($ctx));
    }

    public function index(string $slug): void
    {
        $ctx = $this->ctx($slug);
        $this->show($ctx, 'assistant/index', ['title' => $ctx['agent']['name'] . ', ' . role_text($ctx['agent']['role']),
            'chats' => $this->chats($ctx), 'tasks' => $this->tasks($ctx), 'chat' => null, 'messages' => []]);
    }

    public function view(string $slug, string $cid): void
    {
        $ctx = $this->ctx($slug);
        $chat = DB::first('SELECT * FROM chats WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', array_merge([(int) $cid], $this->owned($ctx))) ?? throw new HttpException(404);
        $this->show($ctx, 'assistant/index', ['title' => $chat['title'], 'chats' => $this->chats($ctx), 'tasks' => $this->tasks($ctx), 'chat' => $chat,
            'messages' => DB::select('SELECT * FROM chat_messages WHERE chat_id = ? ORDER BY id', [$chat['id']])]);
    }

    private function allowance(array $ctx, string $back): void
    {
        if (!RateLimiter::hit('assist:' . $ctx['ownerKey'], 60, 3600)) {
            Session::flash('error', 'That is a lot of messages in an hour. Please wait a few minutes.');
            redirect($back);
        }
        if ($ctx['ownerType'] === 'customer' && Entitlements::usage($ctx['ownerKey'], 'messages') >= (int) $ctx['limits']['messages_per_month']) {
            Session::flash('error', 'You have used this month\'s messages. They reset on the 1st, or you can upgrade.');
            redirect($back);
        }
    }

    public function send(string $slug, string $cid = ''): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $message = mb_substr(trim((string) Request::input('message')), 0, 8000);
        $back = $ctx['base'] . ($cid !== '' ? '/chats/' . (int) $cid : '');
        if ($message === '') {
            redirect($back);
        }
        $this->allowance($ctx, $back);
        if ($cid === '') {
            $id = DB::insert('chats', ['owner_type' => $ctx['ownerType'], 'owner_id' => $ctx['ownerId'], 'agent_id' => $ctx['agent']['id'],
                'title' => mb_strimwidth(preg_replace('/\s+/', ' ', $message), 0, 70, '...'), 'created_at' => now(), 'updated_at' => now()]);
            $chat = DB::first('SELECT * FROM chats WHERE id = ?', [$id]);
        } else {
            $chat = DB::first('SELECT * FROM chats WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', array_merge([(int) $cid], $this->owned($ctx))) ?? throw new HttpException(404);
        }
        try {
            @set_time_limit(120);
            $answer = AssistantEngine::reply($ctx['agent'], $chat, $message, $ctx['who']);
            DB::insert('chat_messages', ['chat_id' => $chat['id'], 'role' => 'user', 'content' => $message, 'created_at' => now()]);
            DB::insert('chat_messages', ['chat_id' => $chat['id'], 'role' => 'agent', 'content' => $answer, 'created_at' => now()]);
            DB::update('chats', ['updated_at' => now()], 'id = :id', ['id' => $chat['id']]);
            Entitlements::addUsage($ctx['ownerKey'], 'messages', 1);
        } catch (\Throwable $e) {
            Log::error('Assistant chat: ' . $e->getMessage());
            Session::flash('error', $e instanceof \App\Services\AgentBlocked ? $e->getMessage() : $ctx['agent']['name'] . ' could not answer just now. Please try again in a minute.');
            Session::flash('old', ['message' => $message]);
        }
        redirect($ctx['base'] . '/chats/' . $chat['id'] . '#latest');
    }

    public function deleteChat(string $slug, string $cid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $chat = DB::first('SELECT * FROM chats WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', array_merge([(int) $cid], $this->owned($ctx))) ?? throw new HttpException(404);
        DB::run('DELETE FROM chat_messages WHERE chat_id = ?', [$chat['id']]);
        DB::run('DELETE FROM chats WHERE id = ?', [$chat['id']]);
        Session::flash('status', 'Conversation deleted.');
        redirect($ctx['base']);
    }

    public function createTask(string $slug): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        if (count($this->tasks($ctx)) >= (int) $ctx['limits']['tasks']) {
            Session::flash('error', 'Your plan includes ' . (int) $ctx['limits']['tasks'] . ' scheduled tasks. Delete one or upgrade.');
            redirect($ctx['base'] . '#tasks');
        }
        $title = mb_substr(trim((string) Request::input('title')), 0, 190);
        $prompt = mb_substr(trim((string) Request::input('prompt')), 0, 4000);
        $cadence = array_key_exists((string) Request::input('cadence'), AssistantEngine::CADENCES) ? (string) Request::input('cadence') : 'weekly';
        $day = (int) Request::input('day', '1');
        $hour = (int) Request::input('hour', '8');
        if ($title === '' || $prompt === '') {
            Session::flash('error', 'Give the task a name and describe what ' . $ctx['agent']['name'] . ' should do.');
            Session::flash('old', $_POST);
            redirect($ctx['base'] . '#tasks');
        }
        DB::insert('agent_tasks', ['owner_type' => $ctx['ownerType'], 'owner_id' => $ctx['ownerId'], 'agent_id' => $ctx['agent']['id'], 'title' => $title, 'prompt' => $prompt,
            'cadence' => $cadence, 'day' => $day, 'hour' => $hour, 'next_at' => AssistantEngine::nextRun($cadence, $day, $hour), 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Session::flash('status', 'Scheduled. ' . $ctx['agent']['name'] . ' will email you the result each time.');
        redirect($ctx['base'] . '#tasks');
    }

    public function taskAction(string $slug, string $tid): void
    {
        $ctx = $this->ctx($slug);
        Session::verifyCsrf();
        $t = DB::first('SELECT * FROM agent_tasks WHERE id = ? AND owner_type = ? AND owner_id = ? AND agent_id = ?', array_merge([(int) $tid], $this->owned($ctx))) ?? throw new HttpException(404);
        switch ((string) Request::input('action')) {
            case 'run':
                $this->allowance($ctx, $ctx['base'] . '#tasks');
                try {
                    @set_time_limit(180);
                    AssistantEngine::runTask($t);
                    Entitlements::addUsage($ctx['ownerKey'], 'messages', 1);
                    Session::flash('status', 'Done. The result is below and in your email.');
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
                break;
            case 'pause':
                DB::update('agent_tasks', ['active' => 0, 'updated_at' => now()], 'id = :id', ['id' => $t['id']]);
                Session::flash('status', 'Paused.');
                break;
            case 'resume':
                DB::update('agent_tasks', ['active' => 1, 'error' => null, 'next_at' => AssistantEngine::nextRun($t['cadence'], (int) $t['day'], (int) $t['hour']), 'updated_at' => now()], 'id = :id', ['id' => $t['id']]);
                Session::flash('status', 'Running on schedule again.');
                break;
            case 'delete':
                DB::run('DELETE FROM agent_tasks WHERE id = ?', [$t['id']]);
                Session::flash('status', 'Task deleted.');
                break;
        }
        redirect($ctx['base'] . '#task-' . $t['id']);
    }
}
