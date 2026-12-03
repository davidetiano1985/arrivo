<?php
/**
 * Arrivo API — front controller.
 * Ogni richiesta /api/* arriva qui (vedi .htaccess) e viene smistata dal Router.
 */
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

Router::loadRoutes(__DIR__ . '/routes');
Router::dispatch();
