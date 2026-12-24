<?php
/** Insert the grounding passport offer only into the native document-development table. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdGroundingPassportPriceCatalog($html) {
    $href='/services/sostavlenie-pasporta-zazemlyayuschego-ustroystva/';
    $label='Составление паспорта заземляющего устройства с обследованием и проведением электрических измерений';
    $unit='Минимальная стоимость заказа';
    $amount='от 9 900 ₽';
    // The approved single-line offer uniquely identifies the document-development table.
    $anchorLabel='Разработка однолинейной схемы электроснабжения с предоставлением готового документа в формате PDF';
    $anchors=array();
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
            if (strpos($cells[1][0],$href)!==false || $name===$label || preg_match('/паспорт\p{L}*\s+(?:заземл\p{L}*|контур\p{L}*\s+заземл\p{L}*)/ui',$name)) {
                if ($name!==$label || $measure!==$unit || $price!==$amount || strpos($cells[1][0],$href)===false) {
                    throw new RuntimeException('Unexpected grounding passport price; review required');
                }
                $existing[]=$tableIndex;
            }
            if ($name===$anchorLabel && $measure==='Один небольшой электрический щит' && $price==='от 2 000 ₽' && strpos($cells[1][0],'/services/razrabotka-odnolineynoy-shemy/')!==false) {
                $anchors[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex);
            }
        }
    }
    if (count($anchors)!==1 || count($existing)>1 || ($existing && $existing[0]!==$anchors[0]['table'])) {
        throw new RuntimeException('Expected one document table and at most one grounding passport offer');
    }
    if ($existing) { return $html; }
    $anchor=$anchors[0];
    $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
    $i=0;
    $template=preg_replace('~\s+id\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$anchor['row']);
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$template);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported passport price cell structure'); }
    return substr_replace($html,$new,$anchor['offset']+strlen($anchor['row']),0);
}
