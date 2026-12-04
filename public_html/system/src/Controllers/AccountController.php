<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\CustomerAuth;
use App\Core\DB;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

/** Customer sign up, sign in and password reset. */
final class AccountController
{
    private function page(string $view, array $data = []): void
    {
        echo View::render($view, $data, 'layouts/auth');
    }

    private function intended(): string
    {
        $to = (string) Session::get('customer_intended', '/app');
        Session::forget('customer_intended');
        return str_starts_with($to, '/') && !str_starts_with($to, '//') ? $to : '/app';
    }

    public function signupForm(): void
    {
        if (CustomerAuth::user()) {
            redirect('/app');
        }
        if (($plan = Request::query('plan')) !== '') {
            Session::put('customer_intended', '/checkout/' . (int) $plan . '?interval=' . (Request::query('interval') === 'year' ? 'year' : 'month'));
        }
        $this->page('account/signup', ['title' => 'Create your account']);
    }

    public function signup(): void
    {
        Session::verifyCsrf();
        $d = [
            'name' => trim((string) Request::input('name')),
            'email' => strtolower(trim((string) Request::input('email'))),
            'company' => trim((string) Request::input('company')),
            'password' => (string) ($_POST['password'] ?? ''),
        ];
        $v = (new Validator($d))
            ->required('name', 'Enter your name.')
            ->required('email', 'Enter your email address.')
            ->email('email', 'Enter an email address in the format name@company.co.uk.')
            ->check(strlen($d['password']) >= 10, 'password', 'Use at least 10 characters for your password.')
            ->check(!empty($_POST['terms']), 'terms', 'Confirm you agree to the terms and privacy notice.');
        if (!$v->fails() && DB::first('SELECT id FROM customers WHERE email = ?', [$d['email']])) {
            $v->check(false, 'email', 'An account with this email already exists. Sign in instead.');
        }
        if (!form_looks_human(2) || !RateLimiter::hit('signup:' . Request::ip(), 5, 3600)) {
            $v->check(false, 'email', 'We could not create the account. Wait a few minutes and try again.');
        }
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', ['name' => $d['name'], 'email' => $d['email'], 'company' => $d['company']]);
            redirect('/signup');
        }
        $id = DB::insert('customers', [
            'name' => mb_substr($d['name'], 0, 150), 'email' => $d['email'], 'company' => mb_substr($d['company'], 0, 190) ?: null,
            'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT), 'created_at' => now(), 'updated_at' => now(),
        ]);
        CustomerAuth::login(DB::first('SELECT * FROM customers WHERE id = ?', [$id]));
        redirect($this->intended());
    }

    public function loginForm(): void
    {
        if (CustomerAuth::user()) {
            redirect('/app');
        }
        $this->page('account/login', ['title' => 'Sign in']);
    }

    public function login(): void
    {
        Session::verifyCsrf();
        $email = strtolower(trim((string) Request::input('email')));
        if (!RateLimiter::hit('clogin:' . Request::ip(), 10, 900)) {
            Session::flash('errors', ['email' => 'Too many sign-in attempts. Wait 15 minutes and try again.']);
            redirect('/login');
        }
        if (!CustomerAuth::attempt($email, (string) ($_POST['password'] ?? ''))) {
            Session::flash('errors', ['email' => 'The email or password is incorrect.']);
            Session::flash('old', ['email' => $email]);
            redirect('/login');
        }
        redirect($this->intended());
    }

    public function logout(): void
    {
        Session::verifyCsrf();
        CustomerAuth::logout();
        redirect('/');
    }

    public function forgotForm(): void
    {
        $this->page('account/forgot', ['title' => 'Reset your password']);
    }

    public function forgot(): void
    {
        Session::verifyCsrf();
        $email = strtolower(trim((string) Request::input('email')));
        if (RateLimiter::hit('forgot:' . Request::ip(), 5, 3600) && ($c = DB::first('SELECT * FROM customers WHERE email = ?', [$email]))) {
            $token = bin2hex(random_bytes(32));
            DB::run('DELETE FROM password_resets WHERE customer_id = ?', [$c['id']]);
            DB::insert('password_resets', ['customer_id' => $c['id'], 'token_hash' => hash('sha256', $token), 'created_at' => now()]);
            Mailer::send($c['email'], 'Reset your password', View::render('emails/reset', ['customer' => $c, 'link' => url('/reset-password/' . $token)]));
        }
        Session::flash('status', 'If an account exists for that email, we have sent a link to reset the password. The link works for one hour.');
        redirect('/forgot-password');
    }

    private function resetRow(string $token): ?array
    {
        return DB::first('SELECT * FROM password_resets WHERE token_hash = ? AND ((expires_at IS NULL AND created_at > ?) OR expires_at > ?)', [hash('sha256', $token), date('Y-m-d H:i:s', time() - 3600), now()]);
    }

    public function resetForm(string $token): void
    {
        $this->page('account/reset', ['title' => 'Choose a new password', 'token' => $token, 'valid' => (bool) $this->resetRow($token)]);
    }

    public function reset(string $token): void
    {
        Session::verifyCsrf();
        $row = $this->resetRow($token);
        $pw = (string) ($_POST['password'] ?? '');
        if (!$row) {
            redirect('/reset-password/' . $token);
        }
        if (strlen($pw) < 10) {
            Session::flash('errors', ['password' => 'Use at least 10 characters for your password.']);
            redirect('/reset-password/' . $token);
        }
        DB::update('customers', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = :id', ['id' => $row['customer_id']]);
        DB::run('DELETE FROM password_resets WHERE customer_id = ?', [$row['customer_id']]);
        CustomerAuth::login(DB::first('SELECT * FROM customers WHERE id = ?', [$row['customer_id']]));
        Session::flash('status', 'Password changed. You are signed in.');
        redirect('/app');
    }
}
