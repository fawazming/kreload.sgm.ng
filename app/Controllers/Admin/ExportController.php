<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Support\Audit;

final class ExportController extends Controller
{
    public function export(string $type): void
    {
        $pdo = Database::pdo();
        $filename = $type . '-' . gmdate('Ymd-His') . '.csv';
        Audit::log(Auth::id(), 'export.' . $type, 'export', $type, null, ['format' => 'csv']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        if ($type === 'orders') {
            $rows = $pdo->query('SELECT o.id, o.merchant_ref, u.name AS customer, u.email, o.service, o.network_name, o.plan_id, o.plan_name, o.recipient, o.amount_kobo, o.provider_cost_kobo, o.status, o.provider_reference, o.provider_status, o.refunded_at, o.created_at, o.updated_at FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC')->fetchAll();
            fputcsv($out, ['Order ID', 'Merchant ref', 'Customer', 'Email', 'Service', 'Network', 'Plan ID', 'Plan', 'Recipient', 'Amount (NGN)', 'Provider cost (NGN)', 'Status', 'Provider ref', 'Provider status', 'Refunded at', 'Created (UTC)', 'Updated (UTC)']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['id'], $r['merchant_ref'], $r['customer'], $r['email'], $r['service'], $r['network_name'], $r['plan_id'], $r['plan_name'], $r['recipient'], $r['amount_kobo'] / 100, $r['provider_cost_kobo'] / 100, $r['status'], $r['provider_reference'], $r['provider_status'], $r['refunded_at'], $r['created_at'], $r['updated_at']]);
            }
        } elseif ($type === 'ledger') {
            $rows = $pdo->query('SELECT l.id, u.name AS customer, u.email, l.entry_type, l.category, l.amount_kobo, l.balance_after_kobo, l.reference, l.description, l.order_id, l.payment_id, l.actor_type, l.actor_id, l.created_at FROM wallet_ledger l JOIN users u ON u.id = l.user_id ORDER BY l.id DESC')->fetchAll();
            fputcsv($out, ['Ledger ID', 'Customer', 'Email', 'Type', 'Category', 'Amount (NGN)', 'Balance after (NGN)', 'Reference', 'Description', 'Order ID', 'Payment ID', 'Actor type', 'Actor ID', 'Created (UTC)']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['id'], $r['customer'], $r['email'], $r['entry_type'], $r['category'], $r['amount_kobo'] / 100, $r['balance_after_kobo'] / 100, $r['reference'], $r['description'], $r['order_id'], $r['payment_id'], $r['actor_type'], $r['actor_id'], $r['created_at']]);
            }
        } elseif ($type === 'users') {
            $rows = $pdo->query('SELECT u.id, u.name, u.email, u.phone, u.role, u.status, COALESCE(w.balance_kobo,0) AS balance_kobo, u.created_at FROM users u LEFT JOIN wallets w ON w.user_id = u.id ORDER BY u.id DESC')->fetchAll();
            fputcsv($out, ['User ID', 'Name', 'Email', 'Phone', 'Role', 'Status', 'Wallet balance (NGN)', 'Created (UTC)']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['id'], $r['name'], $r['email'], $r['phone'], $r['role'], $r['status'], $r['balance_kobo'] / 100, $r['created_at']]);
            }
        } else {
            fputcsv($out, ['Unknown export type']);
        }
        fclose($out);
        exit;
    }
}
