<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Services\CatalogueService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\Provider\GladTidingsProvider;
use App\Support\Audit;
use App\Support\Settings;

final class HealthController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $dbPath = Database::path();
        $dbWritable = is_file($dbPath) ? is_writable($dbPath) : is_writable(dirname($dbPath));
        try { $pdo->query('SELECT 1'); } catch (\Throwable) { $dbWritable = false; }
        $provider = new GladTidingsProvider();
        $providerConfigured = $provider->isMock() ? 'Mock mode' : (Settings::isSecretConfigured('gladtidings_api_token') ? 'Token configured' : 'Token missing');
        $pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('created','pending','unknown')")->fetchColumn();
        $oldest = $pdo->query("SELECT MIN(created_at) FROM orders WHERE status IN ('created','pending','unknown')")->fetchColumn();
        $rivo = (new PaymentService())->isEnabled() ? 'Configured' : 'Not configured';
        $this->render('admin/health', [
            'title' => 'System health',
            'dbWritable' => $dbWritable,
            'dbPath' => $dbPath,
            'providerConfigured' => $providerConfigured,
            'providerMode' => Settings::get('provider_mode', 'live'),
            'rivoStatus' => $rivo,
            'telegramStatus' => Settings::bool('telegram_enabled') && Settings::isSecretConfigured('telegram_bot_token') ? 'Configured' : 'Not configured',
            'lastSync' => CatalogueService::lastSync(),
            'pendingCount' => $pendingCount,
            'oldestPending' => $oldest ?: null,
            'stale' => OrderService::stalePendingReport(),
            'lastReconcile' => Settings::get('last_reconcile_at'),
            'recentErrors' => Logger::recentErrors(12),
            'syncLogs' => $pdo->query('SELECT * FROM catalogue_sync_logs ORDER BY id DESC LIMIT 5')->fetchAll(),
            'notificationLogs' => $pdo->query('SELECT * FROM notification_logs ORDER BY id DESC LIMIT 10')->fetchAll(),
            'recentProviderOrders' => $pdo->query("SELECT * FROM orders WHERE provider_status IS NOT NULL AND provider_status NOT IN ('successful','SUCCESSFUL') ORDER BY id DESC LIMIT 8")->fetchAll(),
        ], 'layouts/admin');
    }

    public function reconcile(): void
    {
        $summary = OrderService::reconcile();
        $now = Database::now();
        Settings::set('last_reconcile_at', $now);
        Audit::log(Auth::id(), 'orders.reconcile', 'orders', 'pending', null, $summary);
        $this->flash('success', "Reconciliation finished: {$summary['checked']} checked, {$summary['succeeded']} successful, {$summary['failed']} failed/refunded, {$summary['still_pending']} still pending.");
        $this->redirect('/admin/health');
    }
}
