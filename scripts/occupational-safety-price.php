<?php
/** Replace the confirmed legacy offer, preserving the separate non-electrical personnel entry. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdOccupationalSafetyPriceCatalog($html) {
    $href='/services/razrabotka-dokumentov-po-ohrane-truda/';
    $oldLabel='Разработка документов по охране труда для одного объекта';
    $label='Разработка документации по охране труда под ключ с учётом деятельности организации, профессий и выполняемых работ';
    $separateLabel='Разработка документов по охране труда для неэлектротехнического персонала';
    $targets=array(); $separate=array();
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $tableIndex=>$table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) { continue; }
            [$name,$unit,$amount]=array_map('nwdSingleLinePriceText',$cells[1]);
            if ($name===$separateLabel) {
                if ($unit!=='компл.' || !preg_match('/^1 ?000(?:[.,]00)?\s*(?:руб\.?|₽)$/uD',$amount)) {
                    throw new RuntimeException('Unexpected non-electrical personnel offer');
                }
                $separate[]=$tableIndex;
                continue;
            }
            if ($name!==$oldLabel && $name!==$label && strpos($cells[1][0],$href)===false) { continue; }
            $current=$name===$label && $unit==='Комплект' && $amount==='от 4 900 ₽' && strpos($cells[1][0],$href)!==false;
            $legacy=$name===$oldLabel && $unit==='компл.' && preg_match('/^5 ?000(?:[.,]00)?\s*(?:руб\.?|₽)$/uD',$amount);
            if (!$current && !$legacy) { throw new RuntimeException('Unexpected occupational safety offer'); }
            $targets[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex,'current'=>$current);
        }
    }
    if (count($targets)!==1 || count($separate)!==1 || $targets[0]['table']!==$separate[0]) {
        throw new RuntimeException('Expected exactly one occupational safety offer and one separate personnel offer');
    }
    $target=$targets[0];
    if ($target['current']) { return $html; }
    $values=array('<a href="'.$href.'">'.$label.'</a>','Комплект','от 4 900 ₽');
    $i=0;
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values){
        return $m[1].$values[$i++].$m[2];
    },$target['row']);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported price cell structure'); }
    return substr_replace($html,$new,$target['offset'],strlen($target['row']));
}
