<?php
// A4 documents using the standard PDF Helvetica fonts and Windows-1252 text.
function pdf_text(string $text): string
{
    $s=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$text);
    return str_replace(["\\","(",")","\r","\n"],["\\\\","\\(","\\)",""," "],$s === false ? '' : $s);
}

/** Fetch a QR code PNG from Google Charts API (offline fallback returns false). */
function qr_code_png(string $data, int $size = 180): ?string
{
    $url = 'https://chart.googleapis.com/chart?chs=' . $size . 'x' . $size .
        '&cht=qr&chl=' . urlencode($data) . '&choe=UTF-8';
    try {
        $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
        $png = @file_get_contents($url, false, $ctx);
        if ($png !== false && strlen($png) > 100) {
            return $png;
        }
    } catch (Throwable $e) {}
    return null;
}

function workflow_pdf(array $r, string $type): string
{
    $isBt=$type==='bt';
    $ref=workflow_ref($isBt ? 'BT' : 'DI',(int)($isBt ? $r['bt_id'] : $r['id']));
    $pages=[]; $stream=''; $y=0;
    $begin=function() use (&$stream,&$y,$ref,$isBt) {
        $stream="0.06 0.13 0.25 rg 0 740 595 102 re f\n";
        $stream.="BT /F2 22 Tf 1 1 1 rg 38 800 Td (AssetPro) Tj ET\n";
        $stream.="BT /F1 12 Tf 0.77 0.86 1 rg 38 772 Td (".pdf_text(($isBt ? 'Bon de travail' : 'Demande d’intervention').' · '.$ref).") Tj ET\n";
        $y=710;
    };
    $line=function(string $text, int $size=11, bool $bold=false) use (&$stream,&$y,&$pages,$begin) {
        if ($y<55) { $pages[]=$stream; $begin(); }
        $stream.='BT /'.($bold?'F2':'F1').' '.$size.' Tf 0.10 0.17 0.28 rg 38 '.$y.' Td ('.pdf_text($text).") Tj ET\n";
        $y-= $size+6;
    };
    $begin();
    $fields=[
      'Référence'=>$ref, 'Demande'=>workflow_ref('DI',(int)$r['id']),
      'Équipement'=>$r['asset_code'].' · '.$r['equipment_name'], 'Service'=>$r['service_name'] ?? '—',
      'Famille d’équipement'=>$r['family_name'] ?? '—',
      'Demandeur'=>$r['requester_name'] ?? '—','Priorité'=>$r['priority'],
      'Émetteur'=>$r['emitter_name'] ?? '—','Destinataire Maintenance'=>$r['recipient_name'] ?? '—',
      'Symptôme'=>SYMPTOM_CODES[$r['symptom_code'] ?? ''] ?? ($r['symptom_code'] ?? '—'),
      'Rubrique'=>RUBRIQUES[$r['rubrique'] ?? ''] ?? ($r['rubrique'] ?? '—'),
      'Organe'=>$r['organe_name'] ?? '—','État déclaré'=>$r['equipment_state'] ?? '—',
      'Incident commencé'=>fr_datetime($r['incident_start'] ?? null),
      'Début souhaité'=>fr_datetime($r['desired_start'] ?? null),
      'Fin souhaitée'=>fr_datetime($r['desired_end'] ?? null),
      'Créée le'=>fr_datetime($r['created_at']), 'Statut'=>$isBt ? $r['bt_status'] : $r['status']
    ];
    if ($isBt) {
      $fields['Type du BT']=$r['bt_type'] ?? 'Corrective';
      $fields['Intervenant']=$r['technician_name'] ?? '—';
      $fields['Planification']=fr_datetime($r['scheduled_at']);
      $fields['Durée prévue']=isset($r['planned_hours']) && $r['planned_hours'] !== null ? number_format((float)$r['planned_hours'],2,',',' ') . ' h' : '—';
      $fields['Durée d’arrêt']=isset($r['downtime_hours']) && $r['downtime_hours'] !== null ? number_format((float)$r['downtime_hours'],2,',',' ') . ' h' : '—';
      $fields['Prestataire']=$r['supplier'] ?? '—';
      $fields['Coût']=isset($r['bt_cost']) ? money($r['bt_cost']) : money(0);
      if ($r['completed_at']) $fields['Clôture']=fr_datetime($r['completed_at']);
    }
    foreach ($fields as $label=>$value) {
      $line($label.' : '.($value ?? '—'));
    }
    foreach ([
        'Description du problème'=>$r['description'], 'Observation'=>$r['observation'] ?? null,
        'Commentaire'=>$r['request_comment'] ?? null, 'Motif du refus'=>$r['decision_note'],
        'Compte rendu'=>$isBt ? $r['report'] : null,
    ] as $label=>$value) {
      if (!$value) continue;
      $y-=12; $line($label,13,true);
      foreach (preg_split('/\R/u',$value) as $paragraph) {
        $wrapped=wordwrap($paragraph,75,"\n",true);
        foreach (explode("\n",$wrapped) as $part) $line($part);
      }
    }
    if ($isBt) {
      foreach (bt_activities((int)$r['bt_id']) as $activity) {
        $summary='Activité · '.fr_datetime($activity['start_dt']).' · '.($activity['organe_name'] ?: 'Organe non précisé');
        if ($activity['computed_hours'] !== null) $summary.=' · '.number_format((float)$activity['computed_hours'],2,',',' ').' h';
        $line($summary,10,true);
        if ($activity['comment']) {
          foreach (explode("\n",wordwrap((string)$activity['comment'],75,"\n",true)) as $part) $line($part,10);
        }
      }
    }
    $y-=16; $line('Validation / signature : ______________________________',10);
    $pages[]=$stream;
    $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
      4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $kids=[];
    foreach ($pages as $i=>$content) {
      $n=5+$i*2; $kids[]=$n.' 0 R';
      $content.="BT /F1 9 Tf 0.4 0.45 0.5 rg 38 30 Td (".pdf_text('AssetPro · Page '.($i+1).' / '.count($pages)).") Tj ET\n";
      $objects[$n]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($n+1).' 0 R >>';
      $objects[$n+1]='<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";
    }
    $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($pages).' >>';
    ksort($objects); $pdf="%PDF-1.4\n"; $offsets=[0];
    foreach ($objects as $n=>$obj) { $offsets[$n]=strlen($pdf); $pdf.=$n." 0 obj\n".$obj."\nendobj\n"; }
    $xref=strlen($pdf); $pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
    for ($i=1;$i<count($offsets);$i++) $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
    return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
}

