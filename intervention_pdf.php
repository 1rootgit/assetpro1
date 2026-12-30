<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(); require_workflow();
require __DIR__ . '/inc/workflow_pdf.php';
$type=(string)($_GET['type'] ?? 'di');
if (!in_array($type,['di','bt'],true)) abort(404,'Document introuvable.');
$r=workflow_request((int)($_GET['id'] ?? 0));
if ($type==='bt' && !$r['bt_id']) abort(404,'Bon de travail introuvable.');
$pdf=workflow_pdf($r,$type);
$ref=workflow_ref(strtoupper($type),(int)($type==='bt' ? $r['bt_id'] : $r['id']));
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="'.$ref.'.pdf"');
header('Content-Length: '.strlen($pdf));
echo $pdf;

