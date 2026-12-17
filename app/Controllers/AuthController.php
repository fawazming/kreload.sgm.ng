<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Services\NotificationService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Settings;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        $this->render('auth/login', ['title' => 'Sign in'], 'layouts/auth');
    }

    public function login(): void
    {
        $email = strtolower(Request::str('email'));
        $password = (string) Request::post('password', '');
        $key = 'login:' . Request::ip() . ':' . $email;
        if (RateLimiter::tooMany($key, 8, 300)) {
            $this->flash('error', 'Too many sign-in attempts. Please wait a few minutes and try again.');
            $this->redirect('/login');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $this->flash('error', 'Invalid email or password.');
            $this->redirect('/login');
        }
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $s->execute([$email]);
        $user = $s->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->flash('error', 'Invalid email or password.');
            $this->redirect('/login');
        }
        if ($user['status'] !== 'active') {
            $this->flash('error', 'Your account has been suspended. Please contact support.');
            $this->redirect('/login');
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), Database::now(), (int) $user['id']]);
        }
        RateLimiter::clear($key);
        Auth::login($user);
        WalletService::ensureWallet((int) $user['id']);
        $intended = Session::pull('intended');
        if ($user['role'] === 'admin' && (!$intended || !str_starts_with((string) $intended, '/admin'))) {
            $this->redirect('/admin');
        }
        if (is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            $base = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
            $path = parse_url($intended, PHP_URL_PATH) ?: '/';
            if ($base !== '' && str_starts_with($intended, $base)) $path = substr($path, strlen((string) parse_url($base, PHP_URL_PATH)));
            $this->redirect('/' . ltrim((string) $path, '/'));
        }
        $this->redirect($user['role'] === 'admin' ? '/admin' : '/dashboard');
    }

    public function showRegister(): void
    {
        if (!Settings::bool('registration_enabled', true)) {
            $this->flash('error', 'New registrations are temporarily closed. Please contact support.');
            $this->redirect('/login');
        }
        $this->render('auth/register', ['title' => 'Create your account'], 'layouts/auth');
    }

    public function register(): void
    {
        if (!Settings::bool('registration_enabled', true)) {
            $this->flash('error', 'New registrations are temporarily closed.');
            $this->redirect('/login');
        }
        $key = 'register:' . Request::ip();
        if (RateLimiter::tooMany($key, 5, 600)) {
            $this->flash('error', 'Too many registration attempts. Please try again later.');
            $this->redirect('/register');
        }
        $name = trim(preg_replace('/\s+/', ' ', Request::str('name')) ?? '');
        $email = strtolower(Request::str('email'));
        $phoneRaw = Request::str('phone');
        $phone = OrderService::normalizePhone($phoneRaw);
        $password = (string) Request::post('password', '');
        $confirm = (string) Request::post('password_confirmation', '');
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = 'Enter your full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        if ($phone === null) $errors[] = 'Enter a valid Nigerian phone number (e.g. 08031234567).';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
        if ($password !== $confirm) $errors[] = 'Passwords do not match.';
        if ($errors) {
            Session::put('old', ['name' => $name, 'email' => $email, 'phone' => $phoneRaw]);
            $this->flash('error', implode(' ', $errors));
            $this->redirect('/register');
        }
        $pdo = Database::pdo();
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            Session::put('old', ['name' => $name, 'email' => $email, 'phone' => $phoneRaw]);
            $this->flash('error', 'An account with this email already exists. Try signing in.');
            $this->redirect('/register');
        }
        $userId = null;
        Database::immediate(function () use ($pdo, $name, $email, $phone, $password, &$userId) {
            $now = Database::now();
            $ins = $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), 'customer', 'active', $now, $now]);
            $userId = (int) $pdo->lastInsertId();
            WalletService::ensureWallet($userId, $pdo);
        });
        $user = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $user->execute([$userId]);
        $u = $user->fetch();
        Auth::login($u);
        NotificationService::notify('new_user', "👤 New customer registered\nName: {$name}\nEmail: {$email}\nPhone: {$phone}");
        $this->flash('success', 'Welcome to ' . Settings::get('site_name', 'Khaleefah Reload') . '! Your account is ready.');
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        Auth::logout();
        $this->flash('success', 'You have been signed out.');
        $this->redirect('/');
    }

    public function showForgot(): void
    {
        $this->render('auth/forgot', ['title' => 'Reset password'], 'layouts/auth');
    }

    public function forgot(): void
    {
        // Admin-assisted reset: never expose reset tokens publicly. A generic response is always shown.
        $email = strtolower(Request::str('email'));
        $key = 'forgot:' . Request::ip();
        if (RateLimiter::tooMany($key, 5, 600)) {
            $this->flash('error', 'Too many requests. Please try again later.');
            $this->redirect('/forgot-password');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $pdo = Database::pdo();
            $s = $pdo->prepare('SELECT id, name, email FROM users WHERE email = ?');
            $s->execute([$email]);
            $u = $s->fetch();
            if ($u) {
                NotificationService::notify('password_reset_request', "🔐 Password reset requested\nUser: {$u['name']} ({$u['email']})\nGenerate a one-time reset link from Admin → Users.");
            }
        }
        $this->flash('success', 'If an account matches that email, our support team has been notified. An administrator will assist you with a secure one-time reset link.');
        $this->redirect('/forgot-password');
    }

    public function showReset(string $token): void
    {
        $row = $this->findResetToken($token);
        if (!$row) {
            $this->flash('error', 'This reset link is invalid or has expired.');
            $this->redirect('/login');
        }
        $this->render('auth/reset', ['title' => 'Choose a new password', 'token' => $token], 'layouts/auth');
    }

    public function reset(): void
    {
        $token = Request::str('token');
        $password = (string) Request::post('password', '');
        $confirm = (string) Request::post('password_confirmation', '');
        $row = $this->findResetToken($token);
        if (!$row) {
            $this->flash('error', 'This reset link is invalid or has expired.');
            $this->redirect('/login');
        }
        if (strlen($password) < 8 || $password !== $confirm) {
            $this->flash('error', 'Password must be at least 8 characters and both passwords must match.');
            $this->redirect('/reset-password?token=' . urlencode($token));
        }
        $pdo = Database::pdo();
        $now = Database::now();
        Database::immediate(function () use ($pdo, $row, $password, $now) {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $now, (int) $row['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')->execute([$now, (int) $row['id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([$now, (int) $row['user_id']]);
            Audit::log(null, 'auth.password_reset', 'user', (string) $row['user_id'], null, ['via' => 'one-time token']);
        });
        $this->flash('success', 'Your password has been updated. You can now sign in.');
        $this->redirect('/login');
    }

    private function findResetToken(string $token): ?array
    {
        if ($token === '') return null;
        $hash = hash('sha256', $token);
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT pr.*, u.email FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ?');
        $s->execute([$hash, Database::now()]);
        $row = $s->fetch();
        return $row ?: null;
    }
}
