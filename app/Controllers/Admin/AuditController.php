<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Request;

final class AuditController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $q = Request::str('q');
        $sql = 'SELECT a.*, u.name AS actor_name, u.email AS actor_email FROM admin_audit_logs a LEFT JOIN users u ON u.id = a.actor_id WHERE 1=1';
        $params = [];
        if ($q !== '') {
            $sql .= ' AND (a.action LIKE ? OR a.target_type LIKE ? OR a.target_id LIKE ? OR u.email LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY a.id DESC LIMIT 200';
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $this->render('admin/audit', ['title' => 'Audit log', 'logs' => $s->fetchAll(), 'q' => $q], 'layouts/admin');
    }
}
