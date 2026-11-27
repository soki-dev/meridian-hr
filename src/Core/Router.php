<?php
declare(strict_types=1);

namespace Meridian\Core;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable|array $handler, bool $public = false): void
    {
        $this->add('GET', $path, $handler, $public);
    }

    public function post(string $path, callable|array $handler, bool $public = false): void
    {
        $this->add('POST', $path, $handler, $public);
    }

    private function add(string $method, string $path, callable|array $handler, bool $public): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[0-9]+)', $path) . '$#';
        $this->routes[] = compact('method', 'regex', 'handler', 'public');
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = rawurldecode(parse_url($uri, PHP_URL_PATH) ?: '/');
        $path = rtrim($path, '/') ?: '/';
        $allowed = false;
        foreach ($this->routes as $r) {
            if (!preg_match($r['regex'], $path, $m)) {
                continue;
            }
            $allowed = true;
            if ($r['method'] !== $method) {
                continue;
            }
            if (!$r['public'] && !Auth::user()) {
                redirect('/login');
            }
            if ($method === 'POST') {
                Csrf::verify();
            }
            $args = array_map('intval', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
            $handler = $r['handler'];
            if (is_array($handler)) {
                $handler = [new $handler[0](), $handler[1]];
            }
            $handler(...$args);
            return;
        }
        View::error($allowed ? 405 : 404);
    }
}
