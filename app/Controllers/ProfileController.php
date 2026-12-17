<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\OrderService;

final class ProfileController extends Controller
{
    public function index(): void
    {
        $this->render('customer/profile', ['title' => 'Profile & security', 'user' => Auth::user()]);
    }

    public function update(): void
    {
        $name = trim(preg_replace('/\s+/', ' ', Request::str('name')) ?? '');
        $phone = OrderService::normalizePhone(Request::str('phone'));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $this->flash('error', 'Enter a valid full name.');
            $this->redirect('/profile');
        }
        if ($phone === null) {
            $this->flash('error', 'Enter a valid Nigerian phone number.');
            $this->redirect('/profile');
        }
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE users SET name = ?, phone = ?, updated_at = ? WHERE id = ?')
            ->execute([$name, $phone, Database::now(), Auth::id()]);
        $this->flash('success', 'Profile updated.');
        $this->redirect('/profile');
    }

    public function password(): void
    {
        $current = (string) Request::post('current_password', '');
        $new = (string) Request::post('password', '');
        $confirm = (string) Request::post('password_confirmation', '');
        $user = Auth::user();
        if (!password_verify($current, $user['password_hash'])) {
            $this->flash('error', 'Current password is incorrect.');
            $this->redirect('/profile');
        }
        if (strlen($new) < 8 || $new !== $confirm) {
            $this->flash('error', 'New password must be at least 8 characters and both fields must match.');
            $this->redirect('/profile');
        }
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), Database::now(), (int) $user['id']]);
        Auth::logout();
        $this->flash('success', 'Password changed. Please sign in again with your new password.');
        $this->redirect('/login');
    }
}
