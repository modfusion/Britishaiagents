<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;

    public static function attempt(string $email, string $password): bool
    {
        $user = DB::first('SELECT * FROM users WHERE email = ?', [strtolower($email)]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            // Equalise timing a little when the user does not exist.
            if (!$user) {
                password_verify($password, '$2y$10$abcdefghijklmnopqrstuuJ5o4/7b4b4b4b4b4b4b4b4b4b4b4b4');
            }
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            DB::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = :id', ['id' => $user['id']]);
        }
        Session::regenerate();
        Session::put('user_id', (int) $user['id']);
        DB::update('users', ['last_login_at' => now()], 'id = :id', ['id' => $user['id']]);
        return true;
    }

    public static function user(): ?array
    {
        if (self::$user === null && ($id = Session::get('user_id'))) {
            self::$user = DB::first('SELECT id, name, email, last_login_at, created_at FROM users WHERE id = ?', [$id]);
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function require(): array
    {
        $user = self::user();
        if (!$user) {
            Session::put('intended', $_SERVER['REQUEST_URI'] ?? '/admin');
            redirect('/admin/login');
        }
        return $user;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }
}
