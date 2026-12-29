<?php
/** Update an existing tubular arrester price only. No new offer is created. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/single-line-price.php';

function nwdTubularArresterPriceCatalog($html, $allowLegacyLocal=false) {
    $href='/services/ispytanie-trubchatykh-razryadnikov/';
    $label='Проверка трубчатых разрядников';
    $amount='По результатам рассмотрения технического задания';
    $aliases=array($label,'Испытание трубчатых разрядников','Испытания трубчатых разрядников','Проверка и испытания трубчатых разрядников');
    $existing=array();
    preg_match_all('~<table\b[^>]*>.*?</table\s*>~is',$html,$tables,PREG_OFFSET_CAPTURE);
    foreach ($tables[0] as $tableIndex=>$table) {
        preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$table[0],$rows,PREG_OFFSET_CAPTURE);
        foreach ($rows[0] as $row) {
            preg_match_all('~<td\b[^>]*>(.*?)</td\s*>~is',$row[0],$cells);
            if (count($cells[1])!==3) {
                $candidate=isset($cells[1][0])?nwdSingleLinePriceText($cells[1][0]):'';
                if (in_array($candidate,$aliases,true) || strpos($row[0],rtrim($href,'/'))!==false) { throw new RuntimeException('Unexpected tubular arrester price row structure; review required'); }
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
                    throw new RuntimeException('Unexpected tubular arrester price link or label; review required');
                }
                $record['linked']=$linked;
                $record['current']=$linked && $name===$label && $price===$amount;
                $record['unit']=$cells[1][1];
                $existing[]=$record;
            }
        }
    }
    if (count($existing)>1) { throw new RuntimeException('Ambiguous tubular arrester price; review required'); }
    if (!$existing || $existing[0]['current']) { return $html; }
    $old=$existing[0];
    $values=array('<a href="'.$href.'">'.$label.'</a>',$old['unit'],$amount);
    $i=0;
    $new=preg_replace_callback('~(<td\b[^>]*>).*?(</td\s*>)~is',function($m)use(&$i,$values) {
        return $m[1].$values[$i++].$m[2];
    },$old['row']);
    if ($i!==3 || $new===null) { throw new RuntimeException('Unsupported tubular arrester price cell structure'); }
    return substr_replace($html,$new,$old['offset'],strlen($old['row']));
}
