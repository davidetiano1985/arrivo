<?php
/**
 * Area admin — registro delle azioni amministrative (sola lettura).
 * Tutti gli endpoint richiedono super_admin.
 */
declare(strict_types=1);

const AL_PER_PAGE = 50;

// ─── Elenco log ─────────────────────────────────────────────────────────────
// GET /api/admin/logs?action=CREATE_LOCALE&cursor=<id>
// Paginazione a cursore (50 per pagina), dal più recente.
route_get('/admin/logs', function (): array {
    require_super_admin();

    $action = q_str('action', 100);
    $cursor = q_str('cursor', 40);

    $where = [];
    $params = [];
    if ($action !== '') {
        $where[] = '`action` = ?';
        $params[] = $action;
    }

    $total = (int) db_val(
        'SELECT COUNT(*) FROM `admin_logs`' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
        $params
    );

    if ($cursor !== '') {
        $c = db_row('SELECT `id`, `createdAt` FROM `admin_logs` WHERE `id` = ?', [$cursor]);
        if ($c !== null) {
            $where[] = '(`createdAt` < ? OR (`createdAt` = ? AND `id` < ?))';
            array_push($params, $c['createdAt'], $c['createdAt'], $c['id']);
        }
    }
    $params[] = AL_PER_PAGE + 1;

    $rows = db_rows(
        'SELECT `id`, `createdAt`, `adminId`, `adminEmail`, `targetId`, `targetEmail`, `action`, `details`
           FROM `admin_logs`'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY `createdAt` DESC, `id` DESC LIMIT ?',
        $params
    );

    $hasNext = count($rows) > AL_PER_PAGE;
    if ($hasNext) {
        $rows = array_slice($rows, 0, AL_PER_PAGE);
    }

    return [
        'logs'       => fmt_rows($rows),
        'total'      => $total,
        'perPage'    => AL_PER_PAGE,
        'nextCursor' => $hasNext ? (string) $rows[count($rows) - 1]['id'] : null,
    ];
});
