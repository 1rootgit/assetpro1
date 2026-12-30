<?php
require __DIR__ . '/../inc/helpers.php';
require __DIR__ . '/../inc/workflow.php';
require __DIR__ . '/../inc/workflow_pdf.php';

$row = [
    'id'=>12, 'bt_id'=>8, 'asset_code'=>'AP-00042', 'equipment_name'=>'Pompe à eau',
    'service_name'=>'Production', 'requester_name'=>'Émilie', 'priority'=>'Haute',
    'created_at'=>'2026-12-01 09:00:00', 'status'=>'Planifiée', 'bt_status'=>'Planifié',
    'technician_name'=>'André', 'scheduled_at'=>'2026-12-02 10:00:00',
    'completed_at'=>null, 'decision_note'=>null, 'report'=>null,
    'description'=>str_repeat("Vérifier la pression (zone A). ", 250)
];
foreach (['di','bt'] as $type) {
    $pdf=workflow_pdf($row,$type);
    if (!str_starts_with($pdf,'%PDF-1.4') || !str_contains($pdf,'/MediaBox [0 0 595 842]')
        || !str_contains($pdf,'/Type /Pages') || !str_ends_with($pdf,'%%EOF')) {
        throw new RuntimeException('PDF invalide');
    }
    if (!preg_match('/startxref\n(\d+)\n/', $pdf, $m) || substr($pdf,(int)$m[1],4)!=='xref') {
        throw new RuntimeException('Table xref invalide');
    }
}
echo "PDF DI/BT : OK\n";
