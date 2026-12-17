<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Services\WalletService;
use App\Support\Audit;

final class UserController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $q = Request::str('q');
        $status = Request::str('status');
        $sql = 'SELECT u.*, w.balance_kobo FROM users u LEFT JOIN wallets w ON w.user_id = u.id WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['active', 'suspended'], true)) {
            $sql .= ' AND u.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY u.id DESC LIMIT 100';
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $this->render('admin/users', ['title' => 'Customers', 'users' => $s->fetchAll(), 'q' => $q, 'status' => $status], 'layouts/admin');
    }

    public function show(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $s->execute([(int) $id]);
        $user = $s->fetch();
        if (!$user) $this->notFound('User not found.');
        $wallet = WalletService::ensureWallet((int) $user['id']);
        $ledger = $pdo->prepare('SELECT * FROM wallet_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 30');
        $ledger->execute([(int) $user['id']]);
        $orders = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 15');
        $orders->execute([(int) $user['id']]);
        $payments = $pdo->prepare('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 10');
        $payments->execute([(int) $user['id']]);
        $this->render('admin/user_show', [
            'title' => 'Customer: ' . $user['name'],
            'customer' => $user,
            'wallet' => $wallet,
            'ledger' => $ledger->fetchAll(),
            'orders' => $orders->fetchAll(),
            'payments' => $payments->fetchAll(),
            'resetLink' => Session::pull('admin_reset_link'),
        ], 'layouts/admin');
    }

    public function adjustWallet(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $s->execute([(int) $id]);
        $user = $s->fetch();
        if (!$user) $this->notFound('User not found.');
        $type = Request::str('type');
        $amountKobo = Money::toKobo(Request::post('amount'));
        $reason = trim(Request::str('reason'));
        if (!in_array($type, ['credit', 'debit'], true)) {
            $this->flash('error', 'Choose credit or debit.');
            $this->redirect('/admin/users/' . (int) $id);
        }
        if ($amountKobo === null || $amountKobo <= 0) {
            $this->flash('error', 'Enter a valid positive amount.');
            $this->redirect('/admin/users/' . (int) $id);
        }
        if (mb_strlen($reason) < 4 || mb_strlen($reason) > 300) {
            $this->flash('error', 'A reason (4–300 characters) is required for every manual adjustment.');
            $this->redirect('/admin/users/' . (int) $id);
        }
        $adminId = Auth::id();
        $before = WalletService::balanceKobo((int) $user['id']);
        $ref = 'admin:' . $type . ':' . $user['id'] . ':' . gmdate('YmdHis') . ':' . bin2hex(random_bytes(4));
        try {
            if ($type === 'credit') {
                WalletService::credit((int) $user['id'], $amountKobo, 'admin_credit', $ref, 'Admin credit by #' . $adminId . ': ' . $reason, 'admin', $adminId);
            } else {
                WalletService::debit((int) $user['id'], $amountKobo, 'admin_debit', $ref, 'Admin debit by #' . $adminId . ': ' . $reason, 'admin', $adminId);
            }
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect('/admin/users/' . (int) $id);
        }
        $after = WalletService::balanceKobo((int) $user['id']);
        Audit::log($adminId, 'wallet.' . $type, 'user', (string) $user['id'], ['balance_kobo' => $before], [
            'balance_kobo' => $after, 'amount_kobo' => $amountKobo, 'reason' => $reason, 'reference' => $ref,
        ]);
        $this->flash('success', ucfirst($type) . ' of ' . Money::format($amountKobo) . ' applied to ' . $user['name'] . '.');
        $this->redirect('/admin/users/' . (int) $id);
    }

    public function toggleStatus(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $s->execute([(int) $id]);
        $user = $s->fetch();
        if (!$user) $this->notFound('User not found.');
        if ((int) $user['id'] === (int) Auth::id()) {
            $this->flash('error', 'You cannot suspend your own account.');
            $this->redirect('/admin/users/' . (int) $id);
        }
        $new = $user['status'] === 'active' ? 'suspended' : 'active';
        $pdo->prepare('UPDATE users SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, Database::now(), (int) $user['id']]);
        Audit::log(Auth::id(), 'user.status', 'user', (string) $user['id'], ['status' => $user['status']], ['status' => $new]);
        $this->flash('success', "{$user['name']}'s account is now {$new}.");
        $this->redirect('/admin/users/' . (int) $id);
    }

    public function resetLink(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $s->execute([(int) $id]);
        $user = $s->fetch();
        if (!$user) $this->notFound('User not found.');
        $raw = bin2hex(random_bytes(32));
        $now = Database::now();
        $expires = gmdate('Y-m-d H:i:s', time() + 3600);
        $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([(int) $user['id'], hash('sha256', $raw), $expires, $now]);
        $link = url('/reset-password?token=' . $raw);
        Session::put('admin_reset_link', ['link' => $link, 'expires_at' => $expires, 'user' => $user['email']]);
        Audit::log(Auth::id(), 'user.password_reset_link', 'user', (string) $user['id'], null, ['expires_at' => $expires]);
        $this->flash('success', 'One-time reset link generated. Share it securely with the customer; it expires in 1 hour and is shown only once.');
        $this->redirect('/admin/users/' . (int) $id);
    }
}
