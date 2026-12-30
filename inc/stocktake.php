<?php
/* Shared helpers for physical inventory campaigns. */

function stocktake_scope(): array
{
    if (is_admin()) return ['', []];
    return [' AND st.service_id = ?', [(int)(current_user()['service_id'] ?? 0)]];
}

function get_stocktake(int $id): ?array
{
    [$scope, $params] = stocktake_scope();
    $st = db()->prepare("SELECT st.*,s.name service_name FROM stocktakes st LEFT JOIN services s ON s.id=st.service_id WHERE st.id=? $scope");
    $st->execute(array_merge([$id], $params));
    return $st->fetch() ?: null;
}

/** @return array{0:int,1:int} scanned, total */
function stocktake_counts(int $id): array
{
    $st = db()->prepare('SELECT COUNT(*) total, COALESCE(SUM(scanned_at IS NOT NULL),0) scanned FROM stocktake_items WHERE stocktake_id=?');
    $st->execute([$id]);
    $c = $st->fetch();
    return [(int)$c['scanned'], (int)$c['total']];
}
