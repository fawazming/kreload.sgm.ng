<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $views = dirname(__DIR__, 2) . '/resources/views';
        $templateFile = $views . '/' . str_replace('.', '/', $template) . '.php';
        if (!is_file($templateFile)) {
            throw new \RuntimeException("View not found: $template");
        }
        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            include $__file;
            return (string) ob_get_clean();
        };
        $data['user'] = Auth::user();
        $data['settings'] = SettingsSnapshot::all();
        $content = $render($templateFile, $data);
        if ($layout === null) return $content;
        $layoutFile = $views . '/' . str_replace('.', '/', $layout) . '.php';
        $data['content'] = $content;
        return $render($layoutFile, $data);
    }

    public static function show(string $template, array $data = [], ?string $layout = 'layouts/app', int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo self::render($template, $data, $layout);
    }

    public static function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function redirect(string $path, int $status = 302): void
    {
        http_response_code($status);
        header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
        exit;
    }
}

/** Read-only snapshot used by layout templates. */
final class SettingsSnapshot
{
    public static function all(): array
    {
        return \App\Support\Settings::all();
    }
}
