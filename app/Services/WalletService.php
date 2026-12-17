<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

final class WalletService
{
    public static function ensureWallet(int $userId, ?PDO $pdo = null): array
    {
        $pdo ??= Database::pdo();
        $now = Database::now();
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO wallets (user_id, currency, balance_kobo, created_at, updated_at) VALUES (?, ?, 0, ?, ?)');
        $stmt->execute([$userId, (string) \App\Support\Settings::get('currency', 'NGN'), $now, $now]);
        $s = $pdo->prepare('SELECT * FROM wallets WHERE user_id = ?');
        $s->execute([$userId]);
        return $s->fetch();
    }

    public static function balanceKobo(int $userId): int
    {
        $s = Database::pdo()->prepare('SELECT balance_kobo FROM wallets WHERE user_id = ?');
        $s->execute([$userId]);
        $v = $s->fetchColumn();
        return $v === false ? 0 : (int) $v;
    }

    public static function findByReference(string $reference): ?array
    {
        $s = Database::pdo()->prepare('SELECT * FROM wallet_ledger WHERE reference = ?');
        $s->execute([$reference]);
        $r = $s->fetch();
        return $r ?: null;
    }

    /** Apply a ledger entry. MUST be called inside an open write transaction. Idempotent by reference. */
    public static function applyEntry(
        int $userId,
        string $type,
        int $amountKobo,
        string $category,
        string $reference,
        string $description,
        string $actorType = 'system',
        ?int $actorId = null,
        ?int $orderId = null,
        ?int $paymentId = null,
    ): array {
        if ($amountKobo <= 0) throw new \InvalidArgumentException('Amount must be greater than zero.');
        if (!in_array($type, ['credit', 'debit'], true)) throw new \InvalidArgumentException('Invalid ledger entry type.');
        $pdo = Database::pdo();
        $existing = self::findByReference($reference);
        if ($existing) return $existing;

        $wallet = self::ensureWallet($userId);
        $balance = (int) $wallet['balance_kobo'];
        $newBalance = $type === 'credit' ? $balance + $amountKobo : $balance - $amountKobo;
        if ($newBalance < 0) throw new \RuntimeException('Insufficient wallet balance.');

        $now = Database::now();
        $upd = $pdo->prepare('UPDATE wallets SET balance_kobo = ?, updated_at = ? WHERE id = ? AND balance_kobo = ?');
        $upd->execute([$newBalance, $now, (int) $wallet['id'], $balance]);
        if ($upd->rowCount() !== 1) throw new \RuntimeException('Wallet balance changed concurrently; please retry.');

        $ins = $pdo->prepare('INSERT INTO wallet_ledger (wallet_id, user_id, entry_type, category, amount_kobo, balance_after_kobo, reference, description, order_id, payment_id, actor_type, actor_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            (int) $wallet['id'], $userId, $type, $category, $amountKobo, $newBalance,
            $reference, $description, $orderId, $paymentId, $actorType, $actorId, $now,
        ]);
        $id = (int) $pdo->lastInsertId();
        $s = $pdo->prepare('SELECT * FROM wallet_ledger WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch();
    }

    public static function credit(int $userId, int $amountKobo, string $category, string $reference, string $description, string $actorType = 'system', ?int $actorId = null, ?int $paymentId = null): array
    {
        return Database::immediate(fn() => self::applyEntry($userId, 'credit', $amountKobo, $category, $reference, $description, $actorType, $actorId, null, $paymentId));
    }

    public static function debit(int $userId, int $amountKobo, string $category, string $reference, string $description, string $actorType = 'system', ?int $actorId = null): array
    {
        return Database::immediate(fn() => self::applyEntry($userId, 'debit', $amountKobo, $category, $reference, $description, $actorType, $actorId));
    }
}
