<?php
declare(strict_types=1);
require __DIR__ . '/_bootstrap.php';

use App\Core\Database;

$dir = dirname(__DIR__) . '/storage/backups';
$target = $argv[1] ?? $dir;
try {
    $file = Database::backup($target);
    echo "Backup written: {$file}\n";
    echo "Restore: stop writes, replace storage/database/khaleefah.sqlite with this file (and remove -wal/-shm files), then reload.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
