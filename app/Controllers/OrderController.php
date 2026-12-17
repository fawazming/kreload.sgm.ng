<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\OrderService;

final class OrderController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $status = Request::str('status');
        $q = Request::str('q');
        $sql = 'SELECT * FROM orders WHERE user_id = ?';
        $params = [Auth::id()];
        $allowed = ['created', 'pending', 'successful', 'failed', 'unknown', 'reversed'];
        if (in_array($status, $allowed, true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $sql .= ' AND (merchant_ref LIKE ? OR recipient LIKE ? OR plan_name LIKE ? OR provider_reference LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY id DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $orders = $stmt->fetchAll();
        $this->render('customer/orders', [
            'title' => 'My orders',
            'orders' => $orders,
            'status' => $status,
            'q' => $q,
        ]);
    }

    public function show(string $id): void
    {
        $order = $this->ownedOrder((int) $id);
        $this->render('customer/order_show', [
            'title' => 'Order ' . $order['merchant_ref'],
            'order' => $order,
            'events' => OrderService::events((int) $order['id']),
        ]);
    }

    public function receipt(string $id): void
    {
        $order = $this->ownedOrder((int) $id);
        $this->render('customer/receipt', [
            'title' => 'Receipt ' . $order['merchant_ref'],
            'order' => $order,
            'events' => OrderService::events((int) $order['id']),
        ], 'layouts/print');
    }

    private function ownedOrder(int $id): array
    {
        $s = Database::pdo()->prepare('SELECT * FROM orders WHERE id = ?');
        $s->execute([$id]);
        $order = $s->fetch();
        if (!$order) $this->notFound('Order not found.');
        if ((int) $order['user_id'] !== (int) Auth::id()) {
            $this->notFound('Order not found.');
        }
        return $order;
    }
}
