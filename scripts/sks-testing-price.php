<?php
/** Synchronize only the SKS testing offer in the native testing price table. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdSksTestingPriceCatalog($html, $allowLegacyLocal=false) {
    $href='/services/testirovanie-sks/';
    $label='Тестирование структурированных кабельных систем (СКС)';
    $unit='Услуга';
    $amount='от 9 900 ₽';
    $aliases=array($label,'Тестирование СКС','Тестирование структурированных кабельных систем','Тестирование структурированной кабельной системы','Тестирование структурированной кабельной системы (СКС)','Испытание СКС','Испытания СКС');
    $anchorLabel='Электроизмерения и испытания электрооборудования промышленных предприятий с организацией работ по участкам и оформлением технического отчёта';
    $legacyLabel='Приемо-сдаточные или эксплуатационные испытания электроустановки с оформлением технического отчета';
    $anchors=array();$legacyAnchors=array();$existing=array();
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $tableIndex=>$table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) {
                if (strpos($row[0],$href)!==false || ($cells[1] && in_array(nwdSingleLinePriceText($cells[1][0]),$aliases,true))) {
                    throw new RuntimeException('Unexpected SKS testing price row structure');
                }
                continue;
            }
            $name=nwdSingleLinePriceText($cells[1][0]);
            $measure=nwdSingleLinePriceText($cells[1][1]);
            $price=nwdSingleLinePriceText($cells[1][2]);
            $record=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex);
            preg_match_all('~<a\b[^>]*\bhref\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~is',$cells[1][0],$links,PREG_SET_ORDER);
            $linked=false;
            foreach ($links as $link) {
                $raw=$link[1]??'';
                if ($raw==='') { $raw=$link[2]??''; }
                if ($raw==='') { $raw=$link[3]??''; }
                $destination=html_entity_decode($raw,ENT_QUOTES,'UTF-8');
                $path=parse_url($destination,PHP_URL_PATH);$host=parse_url($destination,PHP_URL_HOST);
                if (is_string($path) && '/'.trim($path,'/').'/'===$href && (!$host || strtolower($host)==='nwdelectricity.ru')) { $linked=true; }
            }
            if ($linked || in_array($name,$aliases,true)) {
                if (!in_array($name,$aliases,true) || ($linked && count($links)!==1) || (!$linked && $links)) {
                    throw new RuntimeException('Unexpected SKS testing price link or label; review required');
                }
                $record['linked']=$linked;
                $record['current']=$linked && $name===$label && $measure===$unit && $price===$amount && strpos($cells[1][0],$href)!==false;
                $existing[]=$record;
            }
            if ($name===$anchorLabel && $measure==='Комплекс работ' && $price==='от 30 000 ₽' && strpos($cells[1][0],'/services/ispytaniya-promyshlennykh-obektov/')!==false) {
                $anchors[]=$record;
            }
            if ($allowLegacyLocal && $name===$legacyLabel && $measure==='компл.' && $price==='12000 руб.' && !$links) {
                $legacyAnchors[]=$record;
            }
        }
    }
    if (!$anchors && $allowLegacyLocal) { $anchors=$legacyAnchors; }
    if (count($anchors)!==1 || count($existing)>1) {
        throw new RuntimeException('Expected one testing table and at most one SKS testing offer');
    }
    $anchor=$anchors[0];$old=$existing[0]??null;
    if ($old && $old['table']!==$anchor['table'] && !$old['linked']) {
        throw new RuntimeException('Unlinked SKS testing offer outside the testing table; review required');
    }
    if ($old && $old['current'] && $old['table']===$anchor['table']) { return $html; }
    $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
    $i=0;
    $template=$old?$old['row']:preg_replace('~\s+id\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$anchor['row']);
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$template);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported SKS testing price cell structure'); }
    if ($old && $old['table']===$anchor['table']) {
        return substr_replace($html,$new,$old['offset'],strlen($old['row']));
    }
    $insert=$anchor['offset']+strlen($anchor['row']);
    if ($old) {
        // Move only a specifically linked old row to the testing table, leaving its former peers intact.
        $html=substr_replace($html,'',$old['offset'],strlen($old['row']));
        if ($old['offset']<$insert) { $insert-=strlen($old['row']); }
    }
    return substr_replace($html,$new,$insert,0);
}
