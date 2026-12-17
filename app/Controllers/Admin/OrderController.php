<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\OrderService;
use App\Support\Audit;

final class OrderController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $status = Request::str('status');
        $q = Request::str('q');
        $sql = 'SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON u.id = o.user_id WHERE 1=1';
        $params = [];
        if (in_array($status, ['created', 'pending', 'successful', 'failed', 'unknown', 'reversed'], true)) {
            $sql .= ' AND o.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $sql .= ' AND (o.merchant_ref LIKE ? OR o.provider_reference LIKE ? OR o.recipient LIKE ? OR u.email LIKE ? OR o.plan_name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY o.id DESC LIMIT 200';
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $this->render('admin/orders', ['title' => 'Orders', 'orders' => $s->fetchAll(), 'status' => $status, 'q' => $q], 'layouts/admin');
    }

    public function show(string $id): void
    {
        $s = Database::pdo()->prepare('SELECT o.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?');
        $s->execute([(int) $id]);
        $order = $s->fetch();
        if (!$order) $this->notFound('Order not found.');
        $ledger = Database::pdo()->prepare('SELECT * FROM wallet_ledger WHERE order_id = ? ORDER BY id ASC');
        $ledger->execute([(int) $order['id']]);
        $this->render('admin/order_show', [
            'title' => 'Order ' . $order['merchant_ref'],
            'order' => $order,
            'events' => OrderService::events((int) $order['id']),
            'ledger' => $ledger->fetchAll(),
        ], 'layouts/admin');
    }

    public function requery(string $id): void
    {
        $result = OrderService::requeryOrder((int) $id);
        Audit::log(Auth::id(), 'order.requery', 'order', (string) $id, null, ['status' => $result['order']['status'] ?? null]);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect('/admin/orders/' . (int) $id);
    }
}
