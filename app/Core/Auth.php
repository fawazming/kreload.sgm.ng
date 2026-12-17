<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) return self::$user;
        $id = Session::get('user_id');
        if (!$id) return null;
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([(int) $id]);
        $u = $stmt->fetch();
        if (!$u || $u['status'] !== 'active') {
            Session::forget('user_id');
            return null;
        }
        self::$user = $u;
        return $u;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool { return self::user() !== null; }
    public static function isAdmin(): bool { return (self::user()['role'] ?? '') === 'admin'; }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::put('user_id', (int) $user['id']);
        self::$user = $user;
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::forget('user_id');
        Session::regenerate();
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            Session::put('intended', $_SERVER['REQUEST_URI'] ?? '/');
            Session::flash('error', 'Please sign in to continue.');
            header('Location: ' . url('/login'));
            exit;
        }
    }

    public static function requireAdmin(): void
    {
        self::requireAuth();
        if (!self::isAdmin()) {
            http_response_code(403);
            Session::flash('error', 'You do not have permission to access that area.');
            header('Location: ' . url('/dashboard'));
            exit;
        }
    }

    public static function requireGuest(): void
    {
        if (self::check()) {
            header('Location: ' . url(self::isAdmin() ? '/admin' : '/dashboard'));
            exit;
        }
    }
}
