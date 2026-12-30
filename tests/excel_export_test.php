<?php
require __DIR__ . '/../inc/excel.php';
$book = excel_workbook('Équipements', ['Code', 'Nom', 'État', 'Date', 'Prix'],
    [['AP-001', 'Camion Renault', 'En service', '2024-05-15', '4200000.00'],
     ['AP-002', '=texte', 'Manquant', null, null]],
    [16, 32, 20, 22, 25], [3], [4], 2);
if (substr($book, 0, 4) !== "PK\x03\x04") throw new RuntimeException('Invalid ZIP signature');
if (isset($argv[1])) file_put_contents($argv[1], $book);
echo "Workbook generated successfully.\n";
