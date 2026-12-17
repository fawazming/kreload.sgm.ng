<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\PaymentService;
use App\Services\WalletService;
use App\Support\Settings;

final class WalletController extends Controller
{
    public function index(): void
    {
        $userId = Auth::id();
        $pdo = Database::pdo();
        $wallet = WalletService::ensureWallet($userId);
        $ledger = $pdo->prepare('SELECT * FROM wallet_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 10');
        $ledger->execute([$userId]);
        $payments = $pdo->prepare('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 10');
        $payments->execute([$userId]);
        $this->render('customer/wallet', [
            'title' => 'Wallet',
            'wallet' => $wallet,
            'balanceKobo' => (int) $wallet['balance_kobo'],
            'ledger' => $ledger->fetchAll(),
            'payments' => $payments->fetchAll(),
            'rivoEnabled' => (new PaymentService())->isEnabled(),
            'minFunding' => Money::toKobo((string) Settings::get('min_funding_naira', '100')) ?? 10000,
            'maxFunding' => Money::toKobo((string) Settings::get('max_funding_naira', '500000')) ?? 50000000,
        ]);
    }

    public function fund(): void
    {
        $amount = Money::toKobo(Request::post('amount'));
        if ($amount === null || $amount <= 0) {
            $this->flash('error', 'Enter a valid funding amount.');
            $this->redirect('/wallet');
        }
        $result = (new PaymentService())->startFunding(Auth::id(), $amount);
        if (!$result['ok'] || !$result['payment']) {
            $this->flash('error', $result['message']);
            $this->redirect('/wallet');
        }
        $this->redirect('/wallet/checkout/' . rawurlencode($result['payment']['reference']));
    }

    public function checkout(string $reference): void
    {
        $payment = $this->ownedPayment($reference);
        if ($payment['status'] === 'successful') {
            $this->flash('success', 'This payment is already confirmed and your wallet was credited.');
            $this->redirect('/wallet');
        }
        $this->render('customer/checkout', [
            'title' => 'Complete payment',
            'payment' => $payment,
            'amountKobo' => (int) $payment['amount_kobo'],
            'payableKobo' => $payment['payable_amount_kobo'] !== null ? (int) $payment['payable_amount_kobo'] : (int) $payment['amount_kobo'],
        ]);
    }

    public function verify(): void
    {
        $reference = Request::str('reference');
        $payment = $this->ownedPayment($reference);
        $result = (new PaymentService())->verify($reference, Auth::id());
        $type = $result['verified'] ? 'success' : ($result['ok'] ? 'warning' : 'error');
        $this->flash($type, $result['message']);
        $this->redirect('/wallet/checkout/' . rawurlencode($payment['reference']));
    }

    public function callback(): void
    {
        $reference = Request::str('reference') ?: Request::str('ref');
        $pdo = Database::pdo();
        if ($reference === '') {
            $s = $pdo->prepare("SELECT reference FROM payments WHERE user_id = ? AND status IN ('pending','processing') ORDER BY id DESC LIMIT 1");
            $s->execute([Auth::id()]);
            $reference = (string) ($s->fetchColumn() ?: '');
        }
        if ($reference === '') {
            $this->flash('warning', 'No pending payment was found. Start a new funding request if needed.');
            $this->redirect('/wallet');
        }
        $s = $pdo->prepare('SELECT * FROM payments WHERE reference = ? AND user_id = ?');
        $s->execute([$reference, Auth::id()]);
        $payment = $s->fetch();
        if (!$payment) {
            $this->flash('error', 'Payment session not found.');
            $this->redirect('/wallet');
        }
        $result = (new PaymentService())->verify($reference, Auth::id());
        $type = $result['verified'] ? 'success' : ($result['ok'] ? 'warning' : 'error');
        $this->flash($type, $result['message'] . ' Payment confirmation is always verified securely with the provider — a redirect alone never credits your wallet.');
        if ($result['verified']) $this->redirect('/wallet');
        $this->redirect('/wallet/checkout/' . rawurlencode($reference));
    }

    public function status(string $reference): void
    {
        $result = (new PaymentService())->pollStatus($reference, Auth::id());
        if (!$result['ok']) {
            $this->json($result, $result['status'] === 'forbidden' || $result['status'] === 'missing' ? 404 : 400);
            return;
        }
        $this->json($result);
    }

    public function transactions(): void
    {
        $pdo = Database::pdo();
        $type = Request::str('type');
        $sql = 'SELECT * FROM wallet_ledger WHERE user_id = ?';
        $params = [Auth::id()];
        if (in_array($type, ['credit', 'debit'], true)) {
            $sql .= ' AND entry_type = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY id DESC LIMIT 200';
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $this->render('customer/transactions', [
            'title' => 'Transactions',
            'entries' => $s->fetchAll(),
            'type' => $type,
            'balanceKobo' => WalletService::balanceKobo(Auth::id()),
        ]);
    }

    private function ownedPayment(string $reference): array
    {
        $s = Database::pdo()->prepare('SELECT * FROM payments WHERE reference = ?');
        $s->execute([$reference]);
        $payment = $s->fetch();
        if (!$payment || (int) $payment['user_id'] !== (int) Auth::id()) {
            $this->notFound('Payment session not found.');
        }
        return $payment;
    }
}
