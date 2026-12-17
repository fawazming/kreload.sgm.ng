<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

use App\Core\Database;
use App\Services\OrderService;
use App\Support\Settings;

try {
    Database::migrate();
    $summary = OrderService::reconcile();
    Settings::set('last_reconcile_at', Database::now());
    echo json_encode($summary, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Reconcile failed: ' . $e->getMessage() . "\n");
    exit(1);
}
