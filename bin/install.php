<?php
declare(strict_types=1);
// Full setup: creates .env (if missing), migrates DB, seeds launch plan MTN 10GB (ID 265), syncs catalogue, creates admin.
// Usage: php bin/install.php --name="Admin" --email="admin@example.com" --password="strong-pass" --url="http://localhost/KhaleefahReload/public" [--no-sync]
require __DIR__ . '/_bootstrap.php';

$root = dirname(__DIR__);
$opts = getopt('', ['name:', 'email:', 'password:', 'url::', 'no-sync']);

if (!is_file($root . '/.env')) {
    $example = file_get_contents($root . '/.env.example');
    $url = rtrim((string) ($opts['url'] ?? 'http://localhost/KhaleefahReload/public'), '/');
    $example = preg_replace('/^APP_URL=.*$/m', 'APP_URL=' . $url, $example);
    $example = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . bin2hex(random_bytes(32)), $example);
    file_put_contents($root . '/.env', $example);
    echo "Created .env (review credentials and set SESSION_SECURE=true on HTTPS).\n";
    // Reload env values into this process.
    \App\Core\Env::load($root . '/.env');
}

use App\Core\Database;
use App\Services\CatalogueService;

try {
    $ran = Database::migrate();
    echo $ran ? ('Migrations applied: ' . implode(', ', $ran) . "\n") : "Migrations up to date.\n";
    $seeded = CatalogueService::seedLaunchPlan();
    echo "Launch plan seeded/verified: MTN DATA 10GB — plan ID {$seeded['provider_plan_id']}, retail " . \App\Core\Money::format((int) $seeded['retail_price_kobo']) . "\n";
    if (!isset($opts['no-sync'])) {
        $sync = CatalogueService::sync();
        echo "Catalogue sync: " . $sync['message'] . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Setup error: " . $e->getMessage() . "\n");
    exit(1);
}

$name = trim((string) ($opts['name'] ?? ''));
$email = strtolower(trim((string) ($opts['email'] ?? '')));
$password = (string) ($opts['password'] ?? '');
if ($name !== '' && $email !== '' && $password !== '') {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Invalid admin email.\n"); exit(1); }
    if (strlen($password) < 8) { fwrite(STDERR, "Admin password must be at least 8 characters.\n"); exit(1); }
    $pdo = Database::pdo();
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$email]);
    if ($check->fetch()) {
        echo "Admin account already exists for {$email}; skipped.\n";
    } else {
        $now = Database::now();
        $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, status, created_at, updated_at) VALUES (?, ?, '08000000000', ?, 'admin', 'active', ?, ?)")
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $now, $now]);
        $uid = (int) $pdo->lastInsertId();
        \App\Services\WalletService::ensureWallet($uid);
        \App\Support\Audit::log(null, 'admin.created', 'user', (string) $uid, null, ['email' => $email, 'via' => 'installer']);
        echo "Admin created: #{$uid} {$email}\n";
    }
} else {
    echo "No admin created (pass --name --email --password or run bin/create-admin.php later).\n";
}
echo "Done. Open " . rtrim((string) \App\Core\Env::get('APP_URL', ''), '/') . " in your browser.\n";
