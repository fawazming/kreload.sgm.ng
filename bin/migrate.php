<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

use App\Core\Database;

try {
    $ran = Database::migrate();
    if ($ran) {
        echo "Applied migrations:\n - " . implode("\n - ", $ran) . "\n";
    } else {
        echo "Database is already up to date.\n";
    }
    $seeded = \App\Services\CatalogueService::seedLaunchPlan();
    echo "Launch plan ready: #{$seeded['provider_plan_id']} {$seeded['plan_name']} (retail " . \App\Core\Money::format((int) $seeded['retail_price_kobo']) . ")\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
