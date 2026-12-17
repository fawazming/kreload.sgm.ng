<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Support\Audit;

final class SupportController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $status = Request::str('status');
        $sql = 'SELECT t.*, u.name AS user_name, u.email AS user_email FROM support_tickets t JOIN users u ON u.id = t.user_id WHERE 1=1';
        $params = [];
        if (in_array($status, ['open', 'answered', 'closed'], true)) {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY t.id DESC LIMIT 150';
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $this->render('admin/support', ['title' => 'Support tickets', 'tickets' => $s->fetchAll(), 'status' => $status], 'layouts/admin');
    }

    public function update(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ?');
        $s->execute([(int) $id]);
        $ticket = $s->fetch();
        if (!$ticket) $this->notFound('Ticket not found.');
        $reply = trim(Request::str('admin_reply'));
        $status = Request::str('status', 'open');
        if (!in_array($status, ['open', 'answered', 'closed'], true)) $status = 'open';
        if ($reply !== '' && mb_strlen($reply) > 3000) {
            $this->flash('error', 'Reply is too long (max 3000 characters).');
            $this->redirect('/admin/support');
        }
        $pdo->prepare('UPDATE support_tickets SET admin_reply = ?, status = ?, replied_by = ?, updated_at = ? WHERE id = ?')
            ->execute([$reply !== '' ? $reply : null, $status, Auth::id(), Database::now(), (int) $ticket['id']]);
        Audit::log(Auth::id(), 'support.update', 'support_ticket', (string) $ticket['id'], ['status' => $ticket['status']], ['status' => $status]);
        $this->flash('success', 'Ticket #' . $ticket['id'] . ' updated.');
        $this->redirect('/admin/support');
    }
}
