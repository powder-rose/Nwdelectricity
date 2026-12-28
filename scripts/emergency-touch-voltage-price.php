<?php
/** Remove only a positively identified obsolete standalone commercial row. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';
function nwdEmergencyTouchVoltagePriceCatalog($html) {
    $path='/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah';
    $labels=array('Измерение напряжения прикосновения в аварийных режимах','Напряжение прикосновения в аварийных режимах','Напряжение прикосновения в аварийном режиме');
    $matches=array();
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            $label=isset($cells[1][0])?nwdSingleLinePriceText($cells[1][0]):'';
            $hasPath=strpos($row[0],$path)!==false;
            if (!$hasPath && !in_array($label,$labels,true)) { continue; }
            // If wording, links or cell structure are uncertain, stop rather than remove a combined offer.
            preg_match_all('~<a\b[^>]*\bhref\s*=\s*(["\x27])(.*?)\1[^>]*>~is',$row[0],$links);
            $url=$links[2][0]??'';
            $decoded=html_entity_decode($url,ENT_QUOTES,'UTF-8');
            $urlPath=parse_url($decoded,PHP_URL_PATH);
            $host=parse_url($decoded,PHP_URL_HOST);
            if (count($cells[1])!==3 || !in_array($label,$labels,true) ||
                count($links[2])!==1 || rtrim((string)$urlPath,'/')!==$path || ($host && $host!=='nwdelectricity.ru') ||
                parse_url($decoded,PHP_URL_QUERY)!==null || parse_url($decoded,PHP_URL_FRAGMENT)!==null) {
                throw new RuntimeException('Ambiguous emergency voltage price row; review required');
            }
            $matches[]=array('offset'=>$table[1]+$row[1],'length'=>strlen($row[0]));
        }
    }
    if (count($matches)>1) { throw new RuntimeException('Duplicate emergency voltage price rows; review required'); }
    return $matches?substr_replace($html,'',$matches[0]['offset'],$matches[0]['length']):$html;
}
