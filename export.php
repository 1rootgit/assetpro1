<?php
/* Exports: equipment, maintenance, vehicles. Excel uses a formatted .xlsx workbook. */
require __DIR__ . '/inc/bootstrap.php';
require_login();

$type  = (string)($_GET['type'] ?? 'equipment');
$format = (string)($_GET['format'] ?? 'csv');
[$scope, $params] = scope_sql('e');

switch ($type) {
    case 'equipment':
        $headers = ['Code', 'Nom', 'Catégorie', 'Famille', 'Marque', 'Modèle', 'N° de série', 'Service', 'Emplacement', 'État', 'Date d’acquisition', 'Prix d’acquisition (DA)', 'Prochaine maintenance'];
        $sql = "SELECT e.asset_code,e.name,c.name,f.name,e.brand,e.model,e.serial_number,s.name,e.location,e.status,e.acquisition_date,e.acquisition_price,e.next_maintenance_date
                FROM equipment e LEFT JOIN categories c ON c.id=e.category_id LEFT JOIN equipment_families f ON f.id=e.family_id LEFT JOIN services s ON s.id=e.service_id
                WHERE e.status <> 'Archivé' $scope ORDER BY e.asset_code";
        break;
    case 'maintenance':
        $headers = ['Date', 'Code', 'Équipement', 'Service', 'Type', 'Description', 'Prestataire', 'Coût (DA)', 'Statut'];
        $sql = "SELECT m.intervention_date,e.asset_code,e.name,s.name,m.intervention_type,m.description,m.provider,m.cost,m.status
                FROM maintenance m JOIN equipment e ON e.id=m.equipment_id LEFT JOIN services s ON s.id=e.service_id
                WHERE e.status <> 'Archivé' $scope ORDER BY m.intervention_date DESC, m.id DESC";
        break;
    case 'vehicles':
        $headers = ['Code', 'Véhicule', 'Immatriculation', 'Service', 'Assureur', 'N° de police', 'Expiration assurance', 'Km actuel',
                    'Dernière vidange (date)', 'Dernière vidange (km)', 'Prochaine vidange (date)', 'Prochaine vidange (km)'];
        $sql = "SELECT e.asset_code,e.name,v.plate,s.name,v.insurance_company,v.insurance_policy,v.insurance_expiry,v.current_km,
                       v.last_oil_date,v.last_oil_km,v.next_oil_date,v.next_oil_km
                FROM vehicles v JOIN equipment e ON e.id=v.equipment_id LEFT JOIN services s ON s.id=e.service_id
                WHERE e.status <> 'Archivé' $scope ORDER BY v.plate";
        break;
    default:
        abort(400, 'Type d’export inconnu.');
}

/** Neutralise spreadsheet formulas (CSV injection). */
$clean = function ($v): string {
    $v = (string)($v ?? '');
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !is_numeric($v)) ? "'" . $v : $v;
};

$st = db()->prepare($sql);
$st->execute($params);

if ($format === 'excel') {
    require_once __DIR__ . '/inc/excel.php';
    $rows = $st->fetchAll(PDO::FETCH_NUM);
    [$title, $widths, $dates, $numbers, $status] = match ($type) {
        'equipment' => ['Équipements', [16,32,26,24,20,22,24,23,24,20,22,25,25], [10,12], [11], 9],
        'maintenance' => ['Maintenance', [18,16,32,23,20,48,28,22,20], [0], [7], 8],
        'vehicles' => ['Véhicules', [16,32,22,23,26,24,24,18,24,24,26,26], [6,8,10], [7,9,11], null],
    };
    $workbook = excel_workbook($title, $headers, $rows, $widths, $dates, $numbers, $status);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="assetpro_' . $type . '_' . date('Ymd') . '.xlsx"');
    header('Content-Length: ' . strlen($workbook));
    echo $workbook;
    exit;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="assetpro_' . $type . '_' . date('Ymd') . '.csv"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel reads accents correctly

$out = fopen('php://output', 'w');
fputcsv($out, $headers, ',', '"', '\\');
while ($row = $st->fetch(PDO::FETCH_NUM)) {
    fputcsv($out, array_map($clean, $row), ',', '"', '\\');
}
fclose($out);
