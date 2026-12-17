<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

use App\Services\CatalogueService;
use App\Support\Audit;
use App\Support\Settings;

try {
    \App\Core\Database::migrate();
    $result = CatalogueService::sync();
    Audit::log(null, 'catalogue.sync.cron', 'catalogue', '', null, $result);
    echo json_encode($result, JSON_UNESCAPED_SLASHES) . "\n";
    exit($result['ok'] ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, 'Sync failed: ' . $e->getMessage() . "\n");
    exit(1);
}
