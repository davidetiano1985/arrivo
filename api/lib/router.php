<?php
declare(strict_types=1);

/**
 * Router minimale.
 *   route_get('/admin/users/{id}', function (array $p) { ... $p['id'] ... });
 *   route_post('/auth/login', function () { ... });
 * Le POST passano sempre dal controllo same-origin (CSRF), salvo ['csrf' => false].
 */
final class Router
{
    /** @var array<int, array{method:string, regex:string, params:array<int,string>, handler:callable, csrf:bool}> */
    private static $routes = [];

    public static function add(string $method, string $pattern, callable $handler, array $opts = []): void
    {
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function ($m) use (&$params) {
            $params[] = $m[1];
            return '([^/]+)';
        }, rtrim($pattern, '/'));
        self::$routes[] = [
            'method'  => strtoupper($method),
            'regex'   => '#^' . ($regex === '' ? '' : $regex) . '/?$#',
            'params'  => $params,
            'handler' => $handler,
            'csrf'    => $opts['csrf'] ?? true,
        ];
    }

    public static function loadRoutes(string $dir): void
    {
        $files = glob(rtrim($dir, '/') . '/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            require $file;
        }
    }

    public static function dispatch(): void
    {
        $route = $_GET['__route'] ?? '';
        $path = '/' . trim(is_string($route) ? $route : '', '/');
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        $pathMatched = false;
        foreach (self::$routes as $r) {
            if (!preg_match($r['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($r['method'] !== $method) {
                continue;
            }
            $args = [];
            foreach ($r['params'] as $i => $name) {
                $args[$name] = rawurldecode($m[$i + 1]);
            }
            if ($method !== 'GET' && $r['csrf']) {
                require_same_origin();
            }
            $result = ($r['handler'])($args);
            if ($result !== null) {
                json_out($result);
            }
            json_out(['ok' => true]);
        }

        if ($pathMatched) {
            json_out(['error' => 'Metodo non consentito.'], 405);
        }
        json_out(['error' => 'Endpoint non trovato.'], 404);
    }
}

function route_get(string $pattern, callable $handler, array $opts = []): void
{
    Router::add('GET', $pattern, $handler, $opts);
}

function route_post(string $pattern, callable $handler, array $opts = []): void
{
    Router::add('POST', $pattern, $handler, $opts);
}
