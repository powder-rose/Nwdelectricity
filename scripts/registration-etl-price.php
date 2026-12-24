<?php
/** Insert the approved registration offer beside the existing single-line offer. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdRegistrationEtlPriceCatalog($html) {
    $href='/services/registratsiya-elektrolaboratorii/';
    $label='Регистрация электролаборатории в Ростехнадзоре под ключ, включая подготовку документации и сопровождение процедуры';
    $unit='Одна электролаборатория';
    $amount='от 30 000 ₽';
    $anchors=array();
    $existing=0;
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) { continue; }
            $name=nwdSingleLinePriceText($cells[1][0]);
            $measure=nwdSingleLinePriceText($cells[1][1]);
            $price=nwdSingleLinePriceText($cells[1][2]);
            if (strpos($cells[1][0],$href)!==false || preg_match('/регистрац\p{L}*\s+(?:электролаборатор\p{L}*|ЭТЛ)/ui',$name)) {
                if ($name!==$label || $measure!==$unit || $price!==$amount || strpos($cells[1][0],$href)===false) {
                    throw new RuntimeException('Unexpected registration price; review required');
                }
                ++$existing;
            }
            if ($name==='Разработка однолинейной схемы электроснабжения с предоставлением готового документа в формате PDF'
                && $measure==='Один небольшой электрический щит' && $price==='от 2 000 ₽'
                && strpos($cells[1][0],'/services/razrabotka-odnolineynoy-shemy/')!==false) {
                $anchors[]=array('row'=>$row[0],'offset'=>$table[1]+$row[1]+strlen($row[0]));
            }
        }
    }
    if (count($anchors)!==1 || $existing>1) { throw new RuntimeException('Expected unique approved single-line anchor and at most one registration offer'); }
    if ($existing===1) { return $html; }
    // Preserve all preceding and following bytes; use the existing row/cell structure.
    $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
    $i=0;
    // Do not duplicate IDs from the source row or cells.
    $template=preg_replace('~\s+id\s*=\s*(?:"[^"]*"|\x27[^\x27]*\x27|[^\s>]+)~i','',$anchors[0]['row']);
    $row=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$template);
    if ($i!==3 || $row===null) { throw new RuntimeException('Unsupported price cell structure'); }
    return substr_replace($html,$row,$anchors[0]['offset'],0);
}
