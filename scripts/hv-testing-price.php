<?php
/** Insert the high-voltage testing offer only into the native testing table. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdHvTestingPriceCatalog($html, $allowLegacyLocal=false) {
    $href='/services/vysokovoltnye-ispytaniya-6-10-kv/';
    $label='Высоковольтные испытания электрооборудования 6–10 кВ';
    $unit='Комплекс работ';
    $amount='По запросу';
    // The approved industrial offer uniquely identifies the testing table.
    $anchorLabel='Электроизмерения и испытания электрооборудования промышленных предприятий с организацией работ по участкам и оформлением технического отчёта';
    $anchors=array();
    // Older local snapshots have the original acceptance-testing offer instead.
    // Accept that exact anchor only in the explicitly enabled local migration.
    $legacyLabel='Приемо-сдаточные или эксплуатационные испытания электроустановки с оформлением технического отчета';
    $legacyAnchors=array();
    $existing=array();
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $tableIndex=>$table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) { continue; }
            $name=nwdSingleLinePriceText($cells[1][0]);
            $measure=nwdSingleLinePriceText($cells[1][1]);
            $price=nwdSingleLinePriceText($cells[1][2]);
            if (strpos($cells[1][0],$href)!==false || $name===$label || in_array($name,array('Высоковольтные испытания оборудования','Высоковольтные испытания электрооборудования','Высоковольтные испытания','Высоковольтные испытания оборудования 6–10 кВ','Высоковольтные испытания электрооборудования 6-10 кВ','Высоковольтные испытания электрооборудования 6 – 10 кВ','Высоковольтные испытания оборудования 6-10 кВ','Высоковольтные испытания оборудования 6 – 10 кВ'),true)) {
                $current=$name===$label && $measure===$unit && $price===$amount && strpos($cells[1][0],$href)!==false;
                $legacy=($name===$label || in_array($name,array('Высоковольтные испытания оборудования','Высоковольтные испытания электрооборудования','Высоковольтные испытания','Высоковольтные испытания оборудования 6–10 кВ','Высоковольтные испытания электрооборудования 6-10 кВ','Высоковольтные испытания электрооборудования 6 – 10 кВ','Высоковольтные испытания оборудования 6-10 кВ','Высоковольтные испытания оборудования 6 – 10 кВ'),true)) && (strpos($cells[1][0],$href)!==false || stripos($cells[1][0],'<a')===false);
                if (!$current && !$legacy) { throw new RuntimeException('Unexpected high-voltage testing price; review required'); }
                $existing[]=array('table'=>$tableIndex,'offset'=>$table[1]+$row[1],'row'=>$row[0],'current'=>$current);
            }
            if ($name===$anchorLabel && $measure==='Комплекс работ' && $price==='от 30 000 ₽' && strpos($cells[1][0],'/services/ispytaniya-promyshlennykh-obektov/')!==false) {
                $anchors[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex);
            }
            if ($allowLegacyLocal && $name===$legacyLabel && $measure==='компл.' && $price==='12000 руб.' && stripos($cells[1][0],'<a')===false) {
                $legacyAnchors[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex);
            }
        }
    }
    if (!$anchors && $allowLegacyLocal) { $anchors=$legacyAnchors; }
    if (count($anchors)!==1 || count($existing)>1 || ($existing && $existing[0]['table']!==$anchors[0]['table'])) {
        throw new RuntimeException('Expected one testing table and at most one high-voltage testing offer');
    }
    if ($existing && $existing[0]['current']) { return $html; }
    $anchor=$existing ? $existing[0] : $anchors[0];
    $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
    $i=0;
    $template=preg_replace('~\s+id\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$anchor['row']);
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$template);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported high-voltage testing price cell structure'); }
    return $existing ? substr_replace($html,$new,$anchor['offset'],strlen($anchor['row'])) : substr_replace($html,$new,$anchor['offset']+strlen($anchor['row']),0);
}
