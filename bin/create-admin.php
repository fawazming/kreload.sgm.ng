<?php
declare(strict_types=1);
// Usage: php bin/create-admin.php --name="Admin Name" --email="admin@example.com" [--password="strong-pass"]
require __DIR__ . '/_bootstrap.php';

use App\Core\Database;
use App\Services\WalletService;
use App\Support\Audit;

$opts = getopt('', ['name:', 'email:', 'password::']);
$name = trim((string) ($opts['name'] ?? ''));
$email = strtolower(trim((string) ($opts['email'] ?? '')));
$password = (string) ($opts['password'] ?? '');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create-admin.php --name=\"Admin Name\" --email=\"admin@example.com\" [--password=\"...\"]\n");
    exit(1);
}
if ($password === '') {
    $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'AB'), '=');
    echo "Generated password (shown once — store it safely): {$password}\n";
}
if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

try {
    Database::migrate();
    $pdo = Database::pdo();
    $check = $pdo->prepare('SELECT id, role FROM users WHERE email = ?');
    $check->execute([$email]);
    $existing = $check->fetch();
    if ($existing) {
        if ($existing['role'] === 'admin') {
            fwrite(STDERR, "An admin with that email already exists.\n");
            exit(1);
        }
        $pdo->prepare("UPDATE users SET role = 'admin', password_hash = ?, status = 'active', updated_at = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), Database::now(), (int) $existing['id']]);
        $userId = (int) $existing['id'];
        echo "Promoted existing customer #{$userId} to administrator.\n";
    } else {
        $now = Database::now();
        $ins = $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'admin', 'active', ?, ?)");
        $ins->execute([$name, $email, '08000000000', password_hash($password, PASSWORD_DEFAULT), $now, $now]);
        $userId = (int) $pdo->lastInsertId();
        echo "Administrator created: #{$userId} {$email}\n";
    }
    WalletService::ensureWallet($userId);
    Audit::log(null, 'admin.created', 'user', (string) $userId, null, ['email' => $email, 'via' => 'cli']);
    if (str_contains(strtolower($password), 'password') || in_array($password, ['password', 'password123', 'admin123', '12345678'], true)) {
        echo "WARNING: choose a stronger, unique password for production.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
