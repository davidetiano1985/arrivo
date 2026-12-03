<?php
/**
 * Pagine pubbliche: elenco e dettaglio dei locali approvati, sitemap completa.
 * Solo locali con status = 'approved'. Nessun dato del proprietario esposto.
 */
declare(strict_types=1);

// ─── Elenco locali approvati ────────────────────────────────────────────────
// GET /api/ristoranti?citta=Milano&q=sushi
route_get('/ristoranti', function (): array {
    $citta = q_str('citta', 100);
    $q = q_str('q', 100);

    $where = ["`status` = 'approved'"];
    $params = [];
    if ($citta !== '') {
        $where[] = "`city` LIKE ? ESCAPE '!'";
        $params[] = pb_like($citta);
    }
    if ($q !== '') {
        $where[] = "(`name` LIKE ? ESCAPE '!' OR `tipo` LIKE ? ESCAPE '!' OR `city` LIKE ? ESCAPE '!' OR `description` LIKE ? ESCAPE '!')";
        $like = pb_like($q);
        array_push($params, $like, $like, $like, $like);
    }

    $rows = db_rows(
        'SELECT `id`, `name`, `slug`, `tipo`, `city`
           FROM `restaurants`
          WHERE ' . implode(' AND ', $where) . '
          ORDER BY `createdAt` DESC
          LIMIT 500',
        $params
    );

    return ['ristoranti' => fmt_rows($rows)];
});

// ─── Dettaglio locale approvato ─────────────────────────────────────────────
// GET /api/ristoranti/{slug}
route_get('/ristoranti/{slug}', function (array $p): array {
    $slug = (string) ($p['slug'] ?? '');
    if ($slug === '' || str_len($slug) > 191) {
        fail('Locale non trovato.', 404);
    }
    $r = db_row(
        "SELECT `id`, `name`, `slug`, `tipo`, `description`, `address`, `city`, `zip`,
                `phone`, `email`, `hours`, `createdAt`, `updatedAt`
           FROM `restaurants`
          WHERE `slug` = ? AND `status` = 'approved'",
        [$slug]
    );
    if ($r === null) {
        fail('Locale non trovato.', 404);
    }
    return ['ristorante' => fmt_row($r)];
});

// ─── Sitemap completa (pagine statiche + locali approvati) ──────────────────
// GET /api/sitemap.xml — robots.txt punta qui
route_get('/sitemap.xml', function (): void {
    $base = app_url();
    $oggi = gmdate('Y-m-d');

    // [percorso, changefreq, priority] — stesso elenco di frontend/src/app/sitemap.ts
    $statiche = [
        ['/', 'weekly', '1.0'],
        ['/trova-ristoranti/', 'daily', '0.9'],
        ['/come-funziona/', 'monthly', '0.7'],
        ['/chi-siamo/', 'monthly', '0.6'],
        ['/contatti/', 'monthly', '0.5'],
        ['/registrati/', 'monthly', '0.8'],
        ['/registrati/locale/', 'monthly', '0.7'],
        ['/faq/', 'monthly', '0.5'],
        ['/privacy/', 'yearly', '0.3'],
        ['/termini/', 'yearly', '0.3'],
        ['/cookie/', 'yearly', '0.3'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($statiche as $s) {
        $xml .= pb_sitemap_url($base . $s[0], $oggi, $s[1], $s[2]);
    }

    $rows = db_rows(
        "SELECT `slug`, `updatedAt` FROM `restaurants`
          WHERE `status` = 'approved'
          ORDER BY `createdAt` DESC
          LIMIT 45000"
    );
    foreach ($rows as $r) {
        $slug = (string) $r['slug'];
        if ($slug === '') {
            continue;
        }
        $ts = strtotime((string) $r['updatedAt'] . ' UTC');
        $lastmod = $ts !== false ? gmdate('Y-m-d', $ts) : $oggi;
        $xml .= pb_sitemap_url($base . '/ristoranti/' . rawurlencode($slug) . '/', $lastmod, 'weekly', '0.8');
    }
    $xml .= '</urlset>' . "\n";

    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        header('X-Content-Type-Options: nosniff');
    }
    echo $xml;
    exit;
});

// ─── Helper (prefisso pb_) ──────────────────────────────────────────────────

/** Pattern LIKE "contiene", con i caratteri speciali escapati (ESCAPE '!'). */
function pb_like(string $s): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%';
}

function pb_xml(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

function pb_sitemap_url(string $loc, string $lastmod, string $freq, string $priority): string
{
    return "  <url>\n"
        . '    <loc>' . pb_xml($loc) . "</loc>\n"
        . '    <lastmod>' . pb_xml($lastmod) . "</lastmod>\n"
        . '    <changefreq>' . $freq . "</changefreq>\n"
        . '    <priority>' . $priority . "</priority>\n"
        . "  </url>\n";
}
