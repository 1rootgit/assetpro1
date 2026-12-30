<?php
/* Vehicle data (insurance + oil change counters) and equipment status helpers. */

function save_vehicle(int $equipmentId, array $v): void
{
    db()->prepare('INSERT INTO vehicles(equipment_id,plate,insurance_company,insurance_policy,insurance_expiry,current_km,last_oil_date,last_oil_km,oil_interval_km,oil_interval_months,next_oil_date,next_oil_km)
        VALUES(?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE plate=VALUES(plate),insurance_company=VALUES(insurance_company),insurance_policy=VALUES(insurance_policy),
            insurance_expiry=VALUES(insurance_expiry),current_km=VALUES(current_km),last_oil_date=VALUES(last_oil_date),last_oil_km=VALUES(last_oil_km),
            oil_interval_km=VALUES(oil_interval_km),oil_interval_months=VALUES(oil_interval_months),next_oil_date=VALUES(next_oil_date),next_oil_km=VALUES(next_oil_km)')
        ->execute([
            $equipmentId, $v['plate'], nn($v['insurance_company']), nn($v['insurance_policy']), nn($v['insurance_expiry']),
            nn($v['current_km']), nn($v['last_oil_date']), nn($v['last_oil_km']),
            (int)$v['oil_interval_km'], (int)$v['oil_interval_months'], nn($v['next_oil_date']), nn($v['next_oil_km']),
        ]);
}

/** A completed oil change resets the vehicle counters. No-op for non-vehicles. */
function apply_oil_change(int $equipmentId, string $date, ?int $km): void
{
    $st = db()->prepare('SELECT * FROM vehicles WHERE equipment_id=?');
    $st->execute([$equipmentId]);
    $v = $st->fetch();
    if (!$v) return;
    if ($v['last_oil_date'] !== null && $date < $v['last_oil_date']) return; // older record: keep the latest

    $km       = $km ?? ($v['current_km'] !== null ? (int)$v['current_km'] : null);
    $nextDate = add_months($date, max(1, (int)$v['oil_interval_months']));
    $nextKm   = $km !== null ? $km + (int)$v['oil_interval_km'] : null;
    $current  = $km !== null ? max($km, (int)($v['current_km'] ?? 0)) : $v['current_km'];

    db()->prepare('UPDATE vehicles SET last_oil_date=?,last_oil_km=?,current_km=?,next_oil_date=?,next_oil_km=? WHERE equipment_id=?')
        ->execute([$date, $km, $current, $nextDate, $nextKm, $equipmentId]);
}

/**
 * "En maintenance" while an intervention is open, back to "En service" once all are closed.
 * Never overrides Hors service / Manquant / Archivé.
 */
function recompute_equipment_status(int $equipmentId): void
{
    $st = db()->prepare('SELECT status FROM equipment WHERE id=?');
    $st->execute([$equipmentId]);
    $current = $st->fetchColumn();
    if ($current === false || !in_array($current, ['En maintenance', 'En service'], true)) return;

    $st = db()->prepare("SELECT COUNT(*) FROM maintenance WHERE equipment_id=? AND status='En cours'");
    $st->execute([$equipmentId]);
    $target = ((int)$st->fetchColumn() > 0) ? 'En maintenance' : 'En service';
    if ($target !== $current) {
        db()->prepare('UPDATE equipment SET status=? WHERE id=?')->execute([$target, $equipmentId]);
    }
}
