<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('DIAFAN',true);define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
$checks=0;
function indexCheck($condition,$name){global $checks;if(!$condition){throw new RuntimeException($name);}++$checks;}
function indexRow($i,$body,$revision=1){
    return array('id'=>sprintf('00000000-0000-4000-8000-%012d',$i),'slug'=>'article-'.$i,
        'title'=>'Статья '.$i,'published_at'=>1000+$i,'updated_at'=>1000+$i,
        'revision'=>$revision,'payload'=>panelJson(array('content'=>$body)));
}
function indexMeta(array $rows){return array_map(function($row){unset($row['payload']);return $row;},$rows);}
function indexSample($title,$body='Текст образца'){
    return '<section data-nwd-document="1" data-title="'.panelHtml($title).'"><p>'.$body.'</p></section>';
}
$cache=sys_get_temp_dir().'/nwd-library-test-'.bin2hex(random_bytes(10)).'.txt';
$rows=array();
for($i=1;$i<=66;$i++){
    $rows[]=indexRow($i,indexSample('Инструкция по охране труда для электромонтёра '.$i,
        'Содержимое образца '.str_repeat('</p><p>Перед началом работ необходимо проверить оборудование. ',300)));
}
$empty=indexRow(67,'<p>Статья без документов.</p>');
$rows[]=$empty;
$requests=array();$now=5000;
$load=function(array $ids)use(&$rows,&$requests){
    $requests=array_merge($requests,$ids);
    return array_values(array_filter($rows,function($row)use($ids){return in_array($row['id'],$ids,true);}));
};
try{
    $start=microtime(true);
    $expected=NwdDocumentLibrary::collect($rows);
    $directMs=(microtime(true)-$start)*1000;
    $start=microtime(true);
    $cold=NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now);
    $coldMs=(microtime(true)-$start)*1000;
    indexCheck($cold===$expected && count($cold)===66,'cold cache equals direct collection');
    indexCheck(count($requests)===67,'cold fetch includes articles without documents once');
    $requests=array();$before=file_get_contents($cache);
    indexCheck(strpos($before,'Содержимое образца')===false && strpos($before,'payload')===false,'only derived catalog data stored');
    $start=microtime(true);
    $warm=NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now+1);
    $warmMs=(microtime(true)-$start)*1000;
    indexCheck($warm===$expected && !$requests,'warm hit reads no full articles');
    indexCheck(file_get_contents($cache)===$before,'warm hit never rewrites cache');
    indexCheck(NwdDocumentLibrary::listing($warm,array('q'=>'электромонтёр'))===NwdDocumentLibrary::listing($expected,array('q'=>'электромонтёр')),'search and category results identical');

    // Edits in the same second change revision; metadata-only edits and new
    // articles must also invalidate the affected entries without a full rebuild.
    $rows[0]=indexRow(1,indexSample('Должностная инструкция электромонтёра'),2);
    $rows[1]['slug']='renamed-article';
    $rows[1]['title']='Переименованная статья';
    $rows[1]['published_at']+=500;
    $rows[] = indexRow(68,indexSample('Журнал учёта работ'));
    $requests=array();
    $updated=NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now+2);
    indexCheck($updated===NwdDocumentLibrary::collect($rows),'edits and new publication immediately visible');
    indexCheck($requests===array($rows[0]['id'],$rows[1]['id'],$rows[count($rows)-1]['id']),'only edited, renamed and new articles fetched');
    indexCheck($updated[0]['type']==='job' && strpos($updated[1]['url'],'/renamed-article/')!==false,'changed type and stable URL mapping');

    // Visibility is determined by the current database query, never by cache.
    $hidden=$rows[0]['id'];unset($rows[0]);$rows=array_values($rows);
    $requests=array();
    $visible=NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now+3);
    indexCheck($visible===NwdDocumentLibrary::collect($rows) && !$requests,'unpublished or deleted articles disappear immediately');
    indexCheck(!in_array($hidden,array_column($visible,'article'),true) && strpos(file_get_contents($cache),$hidden)===false,'removed article cache entry purged');

    // The article disappeared between the metadata and the payload query.
    $absent=indexRow(999,indexSample('Приказ о назначении ответственного'));
    $requests=array();
    $race=NwdDocumentLibrary::indexedCollect(indexMeta(array_merge($rows,array($absent))),$load,$cache,$now+4);
    indexCheck($race===$visible && $requests===array($absent['id']),'vanished article not shown');
    // Bounded lifetime covers exceptional out-of-band edits without a revision change.
    $requests=array();$rows[0]['payload']=panelJson(array('content'=>indexSample('Протокол испытаний')));
    $expired=NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now+NwdDocumentLibrary::INDEX_MAX_AGE+5);
    indexCheck($expired===NwdDocumentLibrary::collect($rows) && count($requests)===count($rows),'expired cache revalidated');
    file_put_contents($cache,'{broken');
    $requests=array();
    indexCheck(NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache,$now+NwdDocumentLibrary::INDEX_MAX_AGE+6)===$expired && count($requests)===count($rows),'damaged cache rebuilt');
    $requests=array();
    indexCheck(NwdDocumentLibrary::indexedCollect(indexMeta($rows),$load,$cache.'/missing.txt',$now+5)===$expired && count($requests)===count($rows),'unavailable cache falls back to collection');
    indexCheck(NwdDocumentLibrary::indexedCollect(array(),$load,$cache,$now+5)===array(),'empty public set never exposes cached documents');
    // Candidate-only XPath must retain mixed legacy/explicit order and ignore
    // a nested block, including a block nested in an old-style document.
    $html=indexSample('Инструкция по охране труда внешняя','Внешний блок').'<blockquote><p>УТВЕРЖДАЮ</p><p>ПРИКАЗ № 1</p><p>'.str_repeat('Текст документа для примера. ',12).'</p>'.indexSample('Инструкция по охране труда вложенная').'</blockquote>'.indexSample('Должностная инструкция электромонтёра');
    $nested=NwdDocumentLibrary::collect(array(indexRow(98,$html)));
    indexCheck(array_column($nested,'type')===array('iot','order','job'),'legacy order and nested block exclusion preserved');
    echo "LIBRARY_INDEX_PAYLOAD_READS_COLD=67\nLIBRARY_INDEX_PAYLOAD_READS_WARM=0\nLIBRARY_INDEX_PAYLOAD_READS_CHANGED=3\n";
    echo sprintf("LIBRARY_INDEX_SYNTHETIC_DIRECT_MS=%.2f\nLIBRARY_INDEX_SYNTHETIC_COLD_MS=%.2f\nLIBRARY_INDEX_SYNTHETIC_WARM_MS=%.2f\n",$directMs,$coldMs,$warmMs);
    echo "LIBRARY_INDEX_BEHAVIOR_OK=$checks\n";
}finally{if(is_file($cache)){unlink($cache);}}

// Optional local integration check against the actual public rows. This only
// reads the database and compares the optimized catalog to the old full scan.
if(in_array('--database',$argv,true)){
    $stamp=time();
    $start=microtime(true);
    $actual=NwdDocumentLibrary::all();
    $indexedMs=(microtime(true)-$start)*1000;
    $start=microtime(true);
    $publicRows=panelRows('SELECT a.id,a.slug,a.title,a.published_at,a.payload FROM '.NwdAuthorBlog::tables().
        " JOIN ".panelTable('rewrite')." r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' AND r.rewrite=CONCAT('articles/',a.slug) WHERE ".
        NwdAuthorBlog::visible()." AND s.access='0' AND (s.date_start=0 OR s.date_start<=?) AND (s.date_finish=0 OR s.date_finish>=?) AND a.published_at<=? ORDER BY a.published_at DESC,a.id",array($stamp,$stamp,$stamp));
    $full=NwdDocumentLibrary::collect($publicRows);
    $directMs=(microtime(true)-$start)*1000;
    indexCheck($actual===$full,'actual catalog parity with original full scan');
    echo sprintf("LIBRARY_INDEX_DATABASE_DOCUMENTS=%d\nLIBRARY_INDEX_DATABASE_MS=%.2f\nLIBRARY_INDEX_FULL_SCAN_MS=%.2f\n",count($actual),$indexedMs,$directMs);
    echo "LIBRARY_INDEX_DATABASE_OK\n";
}
