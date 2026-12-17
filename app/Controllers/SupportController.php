<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Services\NotificationService;

final class SupportController extends Controller
{
    public function index(): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id DESC LIMIT 50');
        $s->execute([Auth::id()]);
        $this->render('customer/support', ['title' => 'Support', 'tickets' => $s->fetchAll(), 'single' => null]);
    }

    public function store(): void
    {
        $subject = trim(Request::str('subject'));
        $message = trim(Request::str('message'));
        $errors = [];
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 150) $errors[] = 'Subject must be between 3 and 150 characters.';
        if (mb_strlen($message) < 5 || mb_strlen($message) > 3000) $errors[] = 'Message must be between 5 and 3000 characters.';
        if ($errors) {
            $this->flash('error', implode(' ', $errors));
            $this->redirect('/support');
        }
        $pdo = Database::pdo();
        $now = Database::now();
        $ins = $pdo->prepare('INSERT INTO support_tickets (user_id, subject, message, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([Auth::id(), $subject, $message, 'open', $now, $now]);
        $u = Auth::user();
        NotificationService::notify('support_ticket', "🎫 New support ticket\nFrom: {$u['name']} ({$u['email']})\nSubject: {$subject}\nTicket #" . $pdo->lastInsertId());
        $this->flash('success', 'Your support request has been submitted. We will respond as soon as possible.');
        $this->redirect('/support/' . (int) $pdo->lastInsertId());
    }

    public function show(string $id): void
    {
        $pdo = Database::pdo();
        $s = $pdo->prepare('SELECT * FROM support_tickets WHERE id = ? AND user_id = ?');
        $s->execute([(int) $id, Auth::id()]);
        $ticket = $s->fetch();
        if (!$ticket) $this->notFound('Support ticket not found.');
        $s2 = $pdo->prepare('SELECT * FROM support_tickets WHERE user_id = ? ORDER BY id DESC LIMIT 50');
        $s2->execute([Auth::id()]);
        $this->render('customer/support', ['title' => 'Ticket #' . $ticket['id'], 'tickets' => $s2->fetchAll(), 'single' => $ticket]);
    }
}
