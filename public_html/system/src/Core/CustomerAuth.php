<?php
declare(strict_types=1);

namespace App\Core;

/** Sign-in for paying customers (separate from admin users). */
final class CustomerAuth
{
    private static ?array $customer = null;

    public static function login(array $customer): void
    {
        Session::regenerate();
        Session::put('customer_id', (int) $customer['id']);
        DB::update('customers', ['last_login_at' => now()], 'id = :id', ['id' => $customer['id']]);
        self::$customer = null;
    }

    /** Our team opens a customer's account to set things up for them. The customer's last sign-in is not changed. */
    public static function actAs(array $customer, int $adminId): void
    {
        Session::put('customer_id', (int) $customer['id']);
        Session::put('acting_admin', $adminId);
        self::$customer = null;
    }

    public static function attempt(string $email, string $password): bool
    {
        $c = DB::first('SELECT * FROM customers WHERE email = ?', [strtolower($email)]);
        if (!$c || !password_verify($password, $c['password_hash'])) {
            return false;
        }
        self::login($c);
        return true;
    }

    public static function user(): ?array
    {
        if (self::$customer === null && ($id = Session::get('customer_id'))) {
            self::$customer = DB::first('SELECT * FROM customers WHERE id = ?', [$id]);
        }
        return self::$customer;
    }

    public static function require(): array
    {
        $c = self::user();
        if (!$c) {
            Session::put('customer_intended', $_SERVER['REQUEST_URI'] ?? '/app');
            redirect('/login');
        }
        return $c;
    }

    public static function logout(): void
    {
        Session::forget('customer_id');
        Session::forget('acting_admin');
        Session::regenerate();
        self::$customer = null;
    }
}
