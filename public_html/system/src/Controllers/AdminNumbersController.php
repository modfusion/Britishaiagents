<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Crypt;
use App\Core\DB;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\Comms;
use App\Services\Twilio;
use App\Services\WhatsAppMeta;

/** Admin > Phone numbers: give each customer's Grace, Max or Brian a number. */
final class AdminNumbersController
{
    public function index(): void
    {
        Auth::require();
        $lines = DB::select("SELECT l.*, a.name agent_name, a.role agent_role, a.kind agent_kind, c.name customer_name, c.company customer_company, c.email customer_email
            FROM comm_lines l JOIN agents a ON a.id = l.agent_id LEFT JOIN customers c ON c.id = l.owner_id AND l.owner_type = 'customer' ORDER BY l.number IS NULL DESC, l.id DESC");
        $numbers = [];
        $error = '';
        if (Twilio::configured()) {
            try {
                $numbers = Twilio::numbers();
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }
        echo View::render('admin/numbers', [
            'title' => 'Phone numbers', 'lines' => $lines, 'numbers' => $numbers, 'twilio' => Twilio::configured(), 'error' => $error,
            'verifyToken' => WhatsAppMeta::verifyToken(), 'user' => Auth::user(),
        ], 'layouts/admin');
    }

    public function save(): void
    {
        Auth::require();
        Session::verifyCsrf();
        if (Request::input('action') === 'point') {
            try {
                Twilio::pointNumber((string) Request::input('number_sid'));
                Session::flash('status', 'Done. Calls and messages to that number now come to the agents.');
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
            }
            redirect('/admin/numbers');
        }
        $line = DB::first('SELECT * FROM comm_lines WHERE id = ?', [(int) Request::input('line')]);
        if (!$line) {
            redirect('/admin/numbers');
        }
        $raw = trim((string) Request::input('number'));
        $number = $raw === '' ? null : Comms::phone($raw);
        if ($raw !== '' && !$number) {
            Session::flash('error', 'Enter the number in full, for example +44 20 7946 0000.');
            redirect('/admin/numbers');
        }
        if ($number && DB::value('SELECT 1 FROM comm_lines WHERE number = ? AND channel = ? AND id <> ?', [$number, $line['channel'], $line['id']])) {
            Session::flash('error', $number . ' is already given to another customer for ' . ($line['channel'] === 'whatsapp' ? 'WhatsApp' : 'calls') . '.');
            redirect('/admin/numbers');
        }
        $d = ['number' => $number, 'updated_at' => now(), 'last_error' => null];
        if ($line['channel'] === 'whatsapp') {
            $d['provider'] = Request::input('provider') === 'meta' ? 'meta' : 'twilio';
            $d['meta_phone_id'] = preg_replace('/\D/', '', (string) Request::input('meta_phone_id')) ?: null;
            if (($t = trim((string) ($_POST['meta_token'] ?? ''))) !== '') {
                $d['meta_token'] = Crypt::encrypt($t);
            }
        }
        DB::update('comm_lines', $d, 'id = :id', ['id' => $line['id']]);
        Session::flash('status', $number ? 'Number saved.' : 'Number removed.');
        redirect('/admin/numbers');
    }
}
