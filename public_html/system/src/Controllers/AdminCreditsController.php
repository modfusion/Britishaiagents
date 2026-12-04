<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Log;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\AgentControl;

/** Admin > AI credits: every customer's agents, their credits this month, and the pause switch. */
final class AdminCreditsController
{
    public const FILTERS = ['' => 'All', 'attention' => 'Needs attention', 'paused' => 'Paused by us', 'stopped' => 'Stopped by customer', 'no_credits' => 'Out of credits', 'running' => 'Working'];

    public function index(): void
    {
        Auth::require();
        $q = trim(Request::query('q'));
        $filter = array_key_exists(Request::query('show'), self::FILTERS) ? Request::query('show') : '';
        $params = [];
        $where = "s.status IN ('active','trialing','past_due','free')";
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ? OR a.name LIKE ?)';
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            $params = [$like, $like, $like, $like];
        }
        $pairs = DB::select("SELECT DISTINCT s.customer_id, s.agent_id, c.name, c.company, c.email, a.name AS agent_name FROM subscriptions s
            JOIN customers c ON c.id = s.customer_id JOIN agents a ON a.id = s.agent_id WHERE $where ORDER BY c.name, a.name LIMIT 500", $params);
        $rows = [];
        $totals = ['credits' => 0.0, 'paused' => 0, 'stopped' => 0, 'out' => 0];
        foreach ($pairs as $p) {
            $st = AgentControl::status((int) $p['customer_id'], (int) $p['agent_id']);
            $totals['credits'] += $st['used'];
            $totals['paused'] += (int) $st['admin_paused'];
            $totals['stopped'] += (int) ($st['owner_paused'] && !$st['admin_paused']);
            $totals['out'] += (int) ($st['state'] === 'no_credits');
            $keep = match ($filter) {
                'attention' => $st['state'] !== 'running' || ($st['pct'] ?? 0) >= 80,
                'paused' => $st['state'] === 'admin_paused',
                'stopped' => $st['state'] === 'stopped',
                'no_credits' => $st['state'] === 'no_credits',
                'running' => $st['state'] === 'running',
                default => true,
            };
            if ($keep) {
                $rows[] = $p + ['st' => $st];
            }
        }
        $monthCost = (float) (DB::value("SELECT COALESCE(SUM(cost), 0) FROM agent_spend WHERE period = ? AND owner_type = 'customer'", [AgentControl::period()]) ?? 0);
        $internalCost = (float) (DB::value("SELECT COALESCE(SUM(cost), 0) FROM agent_spend WHERE period = ? AND owner_type = 'internal'", [AgentControl::period()]) ?? 0);
        echo View::render('admin/credits', [
            'title' => 'AI credits',
            'rows' => $rows,
            'q' => $q,
            'filter' => $filter,
            'totals' => $totals,
            'monthCost' => $monthCost,
            'internalCost' => $internalCost,
            'perUsd' => AgentControl::creditsPerUsd(),
            'user' => Auth::user(),
        ], 'layouts/admin');
    }

    /** Set the allowance, pause or resume one customer's agent. */
    public function update(string $id, string $aid): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $c = DB::first('SELECT id, name FROM customers WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        $agent = DB::first('SELECT id, name FROM agents WHERE id = ?', [(int) $aid]) ?? throw new HttpException(404);
        $cid = (int) $c['id'];
        $agentId = (int) $agent['id'];
        $back = (string) Request::input('back');
        $back = preg_match('~^/admin/[A-Za-z0-9/_?=&%.#\-]*$~', $back) ? $back : '/admin/customers/' . $cid . '#agents';
        switch ((string) Request::input('action')) {
            case 'allowance':
                $raw = trim((string) Request::input('credits'));
                if ($raw !== '' && (!ctype_digit($raw))) {
                    Session::flash('error', 'Enter the monthly credits as a whole number, 0 for no limit, or leave it empty to use the plan amount.');
                    redirect($back);
                }
                AgentControl::setAllowance($cid, $agentId, $raw === '' ? null : (int) $raw);
                $st = AgentControl::status($cid, $agentId);
                Session::flash('status', $agent['name'] . ' for ' . $c['name'] . ': ' . ($st['allowance'] > 0 ? number_format($st['allowance']) . ' credits a month' : 'no monthly limit')
                    . ($raw === '' ? ' (from the ' . ($st['source'] === 'plan' ? 'plan' : 'default') . ')' : '') . '.' . ($st['out'] ? ' It has already used more than that this month, so it waits until ' . $st['resets'] . ' unless you raise the amount.' : ''));
                break;
            case 'pause':
                AgentControl::setAdminPause($cid, $agentId, true, (string) Request::input('note'));
                Session::flash('status', $agent['name'] . ' is paused for ' . $c['name'] . '. It does no work until you resume it, and the customer cannot start it.');
                break;
            case 'resume':
                AgentControl::setAdminPause($cid, $agentId, false);
                $st = AgentControl::status($cid, $agentId);
                Session::flash('status', $agent['name'] . ' is resumed for ' . $c['name'] . '.' . ($st['owner_paused'] ? ' The customer has also stopped it themselves, so it stays stopped until they (or you) start it.' : ''));
                break;
            case 'start':
                AgentControl::setOwnerPause($cid, $agentId, false, '');
                Session::flash('status', $agent['name'] . ' started again for ' . $c['name'] . '.');
                break;
            default:
                throw new HttpException(422, 'Unknown action.');
        }
        Log::info('Admin ' . $user['email'] . ' changed ' . $agent['name'] . ' for customer ' . $cid . ': ' . Request::input('action') . '.');
        redirect($back);
    }
}
