<?php
/**
 * Router per il server PHP integrato, usato SOLO nei test (emula api/.htaccess).
 *   php -S 127.0.0.1:8080 -t . api/tests/router.php   (dalla root del repo)
 */
$uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($uri === '/api' || strpos($uri, '/api/') === 0) {
    $_GET['__route'] = ltrim(substr($uri, 4), '/');
    require __DIR__ . '/../index.php';
    return true;
}
return false;
