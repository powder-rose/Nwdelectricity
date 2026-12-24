<?php
/** Replace precisely the two obsolete document-development price rows. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function nwdSingleLinePriceText($html) {
    $text=html_entity_decode(strip_tags($html),ENT_QUOTES | ENT_HTML5,'UTF-8');
    return trim(preg_replace('/[\s\x{00a0}\x{202f}]+/u',' ',$text));
}

function nwdSingleLinePriceCatalog($html) {
    $href='/services/razrabotka-odnolineynoy-shemy/';
    $label='Разработка однолинейной схемы электроснабжения с предоставлением готового документа в формате PDF';
    $unit='Один небольшой электрический щит';
    $amount='от 2 000 ₽';
    $targets=array();
    $updated=0;
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $tableIndex=>$table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) { continue; }
            $name=nwdSingleLinePriceText($cells[1][0]);
            $price=nwdSingleLinePriceText($cells[1][2]);
            if ($name===$label && nwdSingleLinePriceText($cells[1][1])===$unit && $price===$amount && strpos($cells[1][0],$href)!==false) {
                ++$updated;
                continue;
            }
            if (!preg_match('/однолинейн\p{L}* схем/ui',$name)) { continue; }
            // Refuse to guess when a third scheme-related offer or unexpected price exists.
            if (preg_match('/^Проверка соответствия однолинейной схемы/ui',$name) && preg_match('/^10 ?500(?:[.,]00)?\s*(?:руб\.?|₽)$/ui',$price)) { $kind='check'; }
            elseif (preg_match('/^Разработка однолинейной схемы/ui',$name) && preg_match('/^5 ?100(?:[.,]00)?\s*(?:руб\.?|₽)$/ui',$price)) { $kind='develop'; }
            else { throw new RuntimeException('Unexpected single-line price row; review required'); }
            if (isset($targets[$kind])) { throw new RuntimeException('Duplicate single-line price row'); }
            $targets[$kind]=array('row'=>$row[0],'offset'=>$table[1]+$row[1],'table'=>$tableIndex);
        }
    }
    if ($updated===1 && !$targets) { return $html; }
    if ($updated || count($targets)!==2 || $targets['check']['table']!==$targets['develop']['table']) {
        throw new RuntimeException('Expected exactly two original single-line prices in one table');
    }
    // Preserve the row and cell attributes and every unrelated byte in the CMS source.
    $values=array('<a href="'.$href.'">'.$label.'</a>',$unit,$amount);
    $i=0;
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$targets['check']['row']);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported price cell structure'); }
    $edits=array(
        array($targets['check']['offset'],strlen($targets['check']['row']),$new),
        array($targets['develop']['offset'],strlen($targets['develop']['row']),'')
    );
    usort($edits,function($a,$b){return $b[0]<=>$a[0];});
    foreach ($edits as $edit) { $html=substr_replace($html,$edit[2],$edit[0],$edit[1]); }
    return $html;
}
