<?php
/** Add service 019 in the testing table and synchronize only the identified service 008 row. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdIndustrialPriceCatalog($html) {
    $href='/services/ispytaniya-promyshlennykh-obektov/';
    $label='Электроизмерения и испытания электрооборудования промышленных предприятий с организацией работ по участкам и оформлением технического отчёта';
    $unit='Комплекс работ';
    $amount='от 30 000 ₽';
    $commissioning='Приемо-сдаточные или эксплуатационные испытания электроустановки с оформлением технического отчета';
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
            if (strpos($cells[1][0],$href)!==false || $name===$label) {
                if ($name!==$label || $measure!==$unit || $price!==$amount || strpos($cells[1][0],$href)===false) {
                    throw new RuntimeException('Unexpected industrial price; review required');
                }
                $existing[]=$tableIndex;
            }
            if (str_replace('ё','е',$name)!==$commissioning) { continue; }
            if ($measure!=='компл.' || ($price!=='от 9 900 ₽' && !preg_match('/^12 ?000(?:[.,]00)?\s*(?:руб\.?|₽)$/ui',$price))) {
                throw new RuntimeException('Unexpected commissioning price; review required');
            }
            $anchors[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex,'price'=>$price);
        }
    }
    if (count($anchors)!==1 || count($existing)>1 || ($existing && $existing[0]!==$anchors[0]['table'])) {
        throw new RuntimeException('Expected one commissioning row and at most one industrial offer in its testing table');
    }
    $anchor=$anchors[0];
    $row=$anchor['row'];
    if ($anchor['price']!=='от 9 900 ₽') {
        $i=0;
        $row=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i) {
            return ++$i===3 ? $m[1].'от 9 900 ₽'.$m[2] : $m[0];
        },$row);
        if ($i!==3 || $row===null) { throw new RuntimeException('Unsupported commissioning price cell structure'); }
    }
    if (!$existing) {
        $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
        $i=0;
        $template=preg_replace('~\s+id\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$anchor['row']);
        $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
            return $m[1].$values[$i++].$m[2];
        },$template);
        if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported industrial price cell structure'); }
        $row.=$new;
    }
    return substr_replace($html,$row,$anchor['offset'],strlen($anchor['row']));
}
