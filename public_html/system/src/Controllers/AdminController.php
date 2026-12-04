<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Validator;
use App\Core\View;

final class AdminController
{
    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'call_booked' => 'Call booked',
        'proposal' => 'Proposal sent',
        'won' => 'Won',
        'lost' => 'Lost',
        'spam' => 'Spam',
    ];
    public const TYPES = ['booking' => 'Workflow review', 'contact' => 'Contact message', 'roi' => 'ROI estimate'];

    private function render(string $template, array $data = []): void
    {
        echo View::render($template, $data + ['user' => Auth::user()], 'layouts/admin');
    }

    public function loginForm(): void
    {
        if (Auth::check()) {
            redirect('/admin');
        }
        echo View::render('admin/login', ['title' => 'Sign in'], 'layouts/auth');
    }

    public function login(): void
    {
        Session::verifyCsrf();
        $email = strtolower((string) Request::input('email'));
        $bucket = 'login:' . Request::ip();
        if (!RateLimiter::hit($bucket, 8, 900)) {
            Session::flash('errors', ['email' => 'Too many sign-in attempts. Wait 15 minutes and try again.']);
            Session::flash('old', ['email' => $email]);
            redirect('/admin/login');
        }
        if (!Auth::attempt($email, (string) ($_POST['password'] ?? ''))) {
            Session::flash('errors', ['email' => 'The email or password is incorrect.']);
            Session::flash('old', ['email' => $email]);
            redirect('/admin/login');
        }
        RateLimiter::clear($bucket);
        $to = (string) Session::get('intended', '/admin');
        Session::forget('intended');
        redirect(str_starts_with($to, '/admin') ? $to : '/admin');
    }

    // ------------------------------------------------------------ forgotten password

    public function forgotForm(): void
    {
        echo View::render('admin/forgot', ['title' => 'Reset your password'], 'layouts/auth');
    }

    public function forgot(): void
    {
        Session::verifyCsrf();
        $email = strtolower(trim((string) Request::input('email')));
        if (RateLimiter::hit('admin-forgot:' . Request::ip(), 5, 3600) && ($u = DB::first('SELECT * FROM users WHERE email = ?', [$email]))) {
            $token = bin2hex(random_bytes(32));
            DB::run('DELETE FROM admin_resets WHERE user_id = ?', [$u['id']]);
            DB::insert('admin_resets', ['user_id' => $u['id'], 'token_hash' => hash('sha256', $token), 'created_at' => now()]);
            try {
                Mailer::send($u['email'], 'Reset your admin password', View::render('emails/reset', ['customer' => $u, 'link' => url('/admin/reset-password/' . $token)]));
            } catch (\Throwable $e) {
                \App\Core\Log::error('Admin reset email: ' . $e->getMessage());
            }
        }
        Session::flash('status', 'If that email belongs to an admin, we have sent a link to reset the password. The link works for one hour. Check your spam folder too.');
        redirect('/admin/forgot-password');
    }

    private function resetRow(string $token): ?array
    {
        return DB::first('SELECT * FROM admin_resets WHERE token_hash = ? AND created_at > ?', [hash('sha256', $token), date('Y-m-d H:i:s', time() - 3600)]);
    }

    public function resetForm(string $token): void
    {
        echo View::render('admin/reset', ['title' => 'Choose a new password', 'token' => $token, 'valid' => (bool) $this->resetRow($token)], 'layouts/auth');
    }

    public function reset(string $token): void
    {
        Session::verifyCsrf();
        $row = $this->resetRow($token);
        if (!$row) {
            redirect('/admin/reset-password/' . $token);
        }
        $pw = (string) ($_POST['password'] ?? '');
        if (strlen($pw) < 10) {
            Session::flash('errors', ['password' => 'Use at least 10 characters for your password.']);
            redirect('/admin/reset-password/' . $token);
        }
        DB::update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT)], 'id = :id', ['id' => $row['user_id']]);
        DB::run('DELETE FROM admin_resets WHERE user_id = ?', [$row['user_id']]);
        Session::flash('status', 'Password changed. Sign in with your new password.');
        redirect('/admin/login');
    }

    public function logout(): void
    {
        Session::verifyCsrf();
        Auth::logout();
        redirect('/admin/login');
    }

    public function dashboard(): void
    {
        Auth::require();
        $weekAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
        $monthStart = date('Y-m-01 00:00:00');
        $stats = [
            'new' => (int) DB::value("SELECT COUNT(*) FROM leads WHERE status = 'new'"),
            'week' => (int) DB::value('SELECT COUNT(*) FROM leads WHERE created_at >= ? AND status != ?', [$weekAgo, 'spam']),
            'calls' => (int) DB::value("SELECT COUNT(*) FROM leads WHERE status = 'call_booked'"),
            'won_month' => (int) DB::value("SELECT COUNT(*) FROM leads WHERE status = 'won' AND updated_at >= ?", [$monthStart]),
        ];
        $byStatus = [];
        foreach (DB::select("SELECT status, COUNT(*) AS c FROM leads WHERE status != 'spam' GROUP BY status") as $r) {
            $byStatus[$r['status']] = (int) $r['c'];
        }
        $upcoming = DB::select("SELECT * FROM leads WHERE type = 'booking' AND preferred_date >= ? AND status IN ('new','contacted','call_booked') ORDER BY preferred_date ASC LIMIT 6", [date('Y-m-d')]);
        $recent = DB::select("SELECT * FROM leads WHERE status != 'spam' ORDER BY created_at DESC LIMIT 8");
        $interest = [];
        foreach (DB::select("SELECT agents_interest FROM leads WHERE agents_interest IS NOT NULL AND status != 'spam'") as $r) {
            foreach (explode(',', $r['agents_interest']) as $a) {
                $interest[$a] = ($interest[$a] ?? 0) + 1;
            }
        }
        arsort($interest);
        $this->render('admin/dashboard', [
            'title' => 'Overview',
            'stats' => $stats,
            'byStatus' => $byStatus,
            'upcoming' => $upcoming,
            'recent' => $recent,
            'interest' => $interest,
            'agents' => agents_live(),
        ]);
    }

    private function leadQuery(): array
    {
        $where = ['1=1'];
        $params = [];
        $status = Request::query('status');
        $type = Request::query('type');
        $q = Request::query('q');
        if ($status !== '' && isset(self::STATUSES[$status])) {
            $where[] = 'status = ?';
            $params[] = $status;
        } elseif ($status === '') {
            $where[] = "status != 'spam'";
        }
        if ($type !== '' && isset(self::TYPES[$type])) {
            $where[] = 'type = ?';
            $params[] = $type;
        }
        if ($q !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR company LIKE ? OR phone LIKE ?)';
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            array_push($params, $like, $like, $like, $like);
        }
        return [implode(' AND ', $where), $params];
    }

    public function leads(): void
    {
        Auth::require();
        [$where, $params] = $this->leadQuery();
        $perPage = 25;
        $page = max(1, (int) Request::query('page', '1'));
        $total = (int) DB::value("SELECT COUNT(*) FROM leads WHERE $where", $params);
        $offset = ($page - 1) * $perPage;
        $rows = DB::select("SELECT * FROM leads WHERE $where ORDER BY created_at DESC LIMIT $perPage OFFSET $offset", $params);
        $this->render('admin/leads', [
            'title' => 'Leads',
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'filters' => ['status' => Request::query('status'), 'type' => Request::query('type'), 'q' => Request::query('q')],
        ]);
    }

    public function lead(string $id): void
    {
        Auth::require();
        $lead = DB::first('SELECT * FROM leads WHERE id = ?', [(int) $id]);
        if (!$lead) {
            throw new HttpException(404);
        }
        $notes = DB::select('SELECT n.*, u.name AS author FROM lead_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.lead_id = ? ORDER BY n.created_at DESC, n.id DESC', [$lead['id']]);
        $this->render('admin/lead', [
            'title' => $lead['company'] ?: $lead['name'],
            'lead' => $lead,
            'notes' => $notes,
            'agents' => agents_live(),
        ]);
    }

    public function updateStatus(string $id): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $status = (string) Request::input('status');
        if (!isset(self::STATUSES[$status])) {
            throw new HttpException(422, 'Choose a status from the list.');
        }
        $lead = DB::first('SELECT status FROM leads WHERE id = ?', [(int) $id]) ?? throw new HttpException(404);
        DB::update('leads', ['status' => $status, 'updated_at' => now()], 'id = :id', ['id' => (int) $id]);
        if ($lead['status'] !== $status) {
            DB::insert('lead_notes', [
                'lead_id' => (int) $id, 'user_id' => $user['id'],
                'body' => 'Status changed from ' . self::STATUSES[$lead['status']] . ' to ' . self::STATUSES[$status] . '.',
                'created_at' => now(),
            ]);
        }
        Session::flash('status', 'Status updated to ' . self::STATUSES[$status] . '.');
        redirect('/admin/leads/' . (int) $id);
    }

    public function addNote(string $id): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $body = trim((string) Request::input('body'));
        if ($body === '') {
            Session::flash('errors', ['body' => 'Write a note before saving.']);
            redirect('/admin/leads/' . (int) $id);
        }
        DB::insert('lead_notes', ['lead_id' => (int) $id, 'user_id' => $user['id'], 'body' => mb_substr($body, 0, 5000), 'created_at' => now()]);
        DB::update('leads', ['updated_at' => now()], 'id = :id', ['id' => (int) $id]);
        Session::flash('status', 'Note added.');
        redirect('/admin/leads/' . (int) $id);
    }

    public function deleteLead(string $id): void
    {
        Auth::require();
        Session::verifyCsrf();
        DB::run('DELETE FROM lead_notes WHERE lead_id = ?', [(int) $id]);
        DB::run('DELETE FROM leads WHERE id = ?', [(int) $id]);
        Session::flash('status', 'Lead and its notes deleted.');
        redirect('/admin/leads');
    }

    public function export(): void
    {
        Auth::require();
        [$where, $params] = $this->leadQuery();
        $rows = DB::select("SELECT id, created_at, type, status, name, email, phone, company, website, industry, team_size, agents_interest, preferred_date, preferred_time, message, source_page, utm_source, utm_medium, utm_campaign, consent_marketing FROM leads WHERE $where ORDER BY created_at DESC", $params);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="leads-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $rows ? array_keys($rows[0]) : ['id']);
        foreach ($rows as $r) {
            // Neutralise spreadsheet formulas in user-supplied fields.
            fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r));
        }
        fclose($out);
    }

    public function settings(): void
    {
        Auth::require();
        $this->render('admin/settings', ['title' => 'Settings', 'settings' => Settings::all()]);
    }

    public function saveSettings(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $data = [];
        foreach (array_keys(Settings::DEFAULTS) as $k) {
            $data[$k] = trim((string) ($_POST[$k] ?? ''));
        }
        $data['show_pricing'] = !empty($_POST['show_pricing']) ? '1' : '0';
        $v = (new Validator($data))
            ->required('company_name', 'Enter the company name shown on the site.')
            ->required('contact_email', 'Enter the public contact email.')
            ->email('contact_email', 'Enter a valid contact email.')
            ->email('notify_email', 'Enter a valid email for notifications.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $data);
            redirect('/admin/settings');
        }
        foreach ($data as $k => $val) {
            Settings::set($k, $val);
        }
        Session::flash('status', 'Settings saved.');
        redirect('/admin/settings');
    }

    public function changePassword(): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $row = DB::first('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
        $new = (string) ($_POST['new_password'] ?? '');
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $row['password_hash'])) {
            Session::flash('errors', ['current_password' => 'Your current password is incorrect.']);
            redirect('/admin/settings#password');
        }
        if (strlen($new) < 12) {
            Session::flash('errors', ['new_password' => 'Use at least 12 characters.']);
            redirect('/admin/settings#password');
        }
        DB::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = :id', ['id' => $user['id']]);
        Session::flash('status', 'Password changed.');
        redirect('/admin/settings#password');
    }

    public function testEmail(): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        $to = setting('notify_email') ?: $user['email'];
        $ok = Mailer::send($to, 'Test email from your website', View::render('emails/test', ['name' => $user['name']]));
        Session::flash('status', $ok ? "Test email sent to $to. Check your inbox and spam folder." : 'The test email could not be sent. Check the mail settings in your .env file and storage/logs/app.log.');
        redirect('/admin/settings#email');
    }

    public function users(): void
    {
        Auth::require();
        $this->render('admin/users', ['title' => 'Team', 'users' => DB::select('SELECT id, name, email, last_login_at, created_at FROM users ORDER BY created_at')]);
    }

    public function createUser(): void
    {
        Auth::require();
        Session::verifyCsrf();
        $data = ['name' => trim((string) Request::input('name')), 'email' => strtolower(trim((string) Request::input('email'))), 'password' => (string) ($_POST['password'] ?? '')];
        $v = (new Validator($data))
            ->required('name', 'Enter a name.')
            ->required('email', 'Enter an email address.')
            ->email('email', 'Enter a valid email address.')
            ->check(strlen($data['password']) >= 12, 'password', 'Use at least 12 characters.')
            ->check(!DB::first('SELECT id FROM users WHERE email = ?', [$data['email']]), 'email', 'A team member with this email already exists.');
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', ['name' => $data['name'], 'email' => $data['email']]);
            redirect('/admin/users');
        }
        DB::insert('users', ['name' => $data['name'], 'email' => $data['email'], 'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'created_at' => now()]);
        Session::flash('status', $data['name'] . ' can now sign in.');
        redirect('/admin/users');
    }

    public function deleteUser(string $id): void
    {
        $user = Auth::require();
        Session::verifyCsrf();
        if ((int) $id === (int) $user['id']) {
            Session::flash('status', 'You cannot remove your own account.');
            redirect('/admin/users');
        }
        DB::run('DELETE FROM users WHERE id = ?', [(int) $id]);
        Session::flash('status', 'Team member removed.');
        redirect('/admin/users');
    }
}
