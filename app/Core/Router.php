<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function get(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    public function post(string $pattern, array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    private function add(string $method, string $pattern, array $handler, array $middleware): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[a-zA-Z0-9_.\-]+)', $pattern) . '$#';
        $this->routes[] = compact('method', 'pattern', 'regex', 'handler', 'middleware');
    }

    public function dispatch(string $method, string $path): void
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) continue;
            if (!preg_match($route['regex'], $path, $matches)) continue;
            $params = [];
            foreach ($matches as $k => $v) {
                if (is_string($k)) $params[$k] = $v;
            }
            foreach ($route['middleware'] as $mw) {
                match ($mw) {
                    'auth' => Auth::requireAuth(),
                    'admin' => Auth::requireAdmin(),
                    'guest' => Auth::requireGuest(),
                    'csrf' => Csrf::requireValid(),
                    default => null,
                };
            }
            [$class, $action] = $route['handler'];
            $controller = new $class();
            $response = $controller->$action(...array_values($params));
            if (is_string($response)) echo $response;
            return;
        }
        http_response_code(404);
        View::show('pages/error', ['title' => 'Page not found', 'code' => 404, 'message' => 'The page you are looking for does not exist.'], 'layouts/app', 404);
    }
}
