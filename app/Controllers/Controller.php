<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Core\View;

abstract class Controller
{
    protected function render(string $template, array $data = [], string $layout = 'layouts/app', int $status = 200): void
    {
        View::show('pages/' . $template, $data, $layout, $status);
    }

    protected function redirect(string $path, int $status = 302): never
    {
        View::redirect($path, $status);
        exit;
    }

    protected function back(string $fallback = '/', int $status = 302): never
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $base = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
        if ($ref !== '' && $base !== '' && str_starts_with($ref, $base)) {
            header('Location: ' . $ref, true, $status);
            exit;
        }
        $this->redirect($fallback, $status);
    }

    protected function flash(string $type, string $message): void
    {
        Session::flash($type, $message);
    }

    protected function json(array $data, int $status = 200): void
    {
        View::json($data, $status);
    }

    protected function notFound(string $message = 'We could not find what you were looking for.'): never
    {
        View::show('pages/error', ['title' => 'Not found', 'code' => 404, 'message' => $message], 'layouts/app', 404);
        exit;
    }

    protected function forbid(): never
    {
        View::show('pages/error', ['title' => 'Forbidden', 'code' => 403, 'message' => 'You do not have permission to view this page.'], 'layouts/app', 403);
        exit;
    }
}
