<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
define('NWD_PANEL',true);define('DIAFAN',true);define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'redaktsiya/lib/db.php';
require ABSOLUTE_PATH.'redaktsiya/lib/document_views.php';
$checks=0;
function viewCheck($condition,$name) { global $checks;if (!$condition) { throw new RuntimeException($name); } $checks++; }
function viewInvalid($input) {
    try { panelDocumentViewsInput($input); } catch (PanelError $e) { return $e->getCode()===400; }
    return false;
}
$a='d5d9c752-512c-4f90-bd4a-9f4f20006002';$b='d5d9c752-512c-4f90-bd4a-9f4f20006003';
$d=str_repeat('a',32);$e=str_repeat('b',32);$v=str_repeat('1',32);$v2=str_repeat('2',32);
$pair=array('article'=>$a,'document'=>$d);
$input=panelDocumentViewsInput($pair+array('action'=>'open','event'=>$e,'viewer'=>$v));
viewCheck($input['event']===$e && $input['document']===$d && $input['viewer']===$v,'valid open');
viewCheck(NWD_DOCUMENT_VIEW_WINDOW_SECONDS===1800,'thirty-minute cooldown');
$digest=panelDocumentViewsWindowKey($input);
viewCheck(strlen($digest)===64 && $digest!==$v && $digest===panelDocumentViewsWindowKey($input),'deterministic document-scoped digest');
foreach(array(array('article'=>$b),array('document'=>$e),array('viewer'=>$v2)) as $change) {
    viewCheck(panelDocumentViewsWindowKey(array_merge($input,$change))!==$digest,'separate viewer or document');
}
$batch=panelDocumentViewsInput(array('action'=>'counts','documents'=>array($pair,$pair,array('article'=>$b,'document'=>$d))));
viewCheck(count($batch['documents'])===2,'dedup and separate same document ID by article');
foreach (array(null,array('action'=>'counts','documents'=>array()),array('action'=>'counts','documents'=>array_fill(0,51,$pair)),
    array('action'=>'open','article'=>'1','document'=>$d,'event'=>$e,'viewer'=>$v),
    array('action'=>'open','article'=>$a,'document'=>array($d),'event'=>$e,'viewer'=>$v),
    $pair+array('action'=>'open','event'=>'x','viewer'=>$v),$pair+array('action'=>'open','viewer'=>$v),
    $pair+array('action'=>'open','event'=>$e),
    $pair+array('action'=>'open','event'=>$e,'viewer'=>'short'),
    $pair+array('action'=>'open','event'=>$e,'viewer'=>array($v)),array('action'=>'other')) as $bad) {
    viewCheck(viewInvalid($bad),'reject malformed input');
}
$html='<section data-nwd-document="1" data-nwd-id="'.$d.'" data-title="Инструкция по охране труда"><p>Текст первой инструкции.</p></section><section data-nwd-document="1" data-title="Должностная инструкция"><p>Текст второй инструкции.</p></section>';
viewCheck(panelDocumentViewsContains($html,$d),'existing explicit ID');
viewCheck(!panelDocumentViewsContains($html,$e),'reject unknown ID');
$identityOnly=!function_exists('panelCleanNode') && !function_exists('panelRenderDocuments');
viewCheck($identityOnly,'document lookup does not load editor cleaning or public rendering');
$nodes=panelDocumentIds(panelUtf8Document($html));$implicit=$nodes[1]->getAttribute('data-nwd-id');
viewCheck($implicit==='35cf6d42a0768573a86ec6edda67bfe9','unchanged legacy anchor for known input');
viewCheck(panelDocumentViewsContains($html,$implicit),'legacy generated identity');
require_once ABSOLUTE_PATH.'redaktsiya/lib/content.php';
$public=panelRenderDocuments($html);$doc=panelUtf8Document($public);$x=new DOMXPath($doc);
$markers=$x->query('//details/summary/*[@data-document-view-count and @hidden]');
viewCheck($markers->length===2,'one hidden display per document');
viewCheck($markers->item(0)->getAttribute('data-document-view-id')===$d && $markers->item(1)->getAttribute('data-document-view-id')===$implicit,'same stable identity as saved samples');
viewCheck($x->query('//details/summary/i')->length===2,'existing opening control retained');
viewCheck(strpos($public,'data-document-copy hidden')!==false,'copy policy unchanged');
$ids=array();$clean=panelCleanNode($doc->getElementsByTagName('section')->item(0),$ids);
viewCheck(strpos($clean,'data-document-view-count')===false && strpos($clean,'Текст первой инструкции.')!==false,'view UI not saved to article');
viewCheck(strpos(panelDocumentViewMarkup($a,$d),'data-document-view-article="'.$a.'"')!==false,'catalog identity');
echo "DOCUMENT_VIEWS_BEHAVIOR_OK=$checks\n";
if (in_array('--database',$argv,true)) {
    // All writes below are to connection-local temporary tables shadowing the permanent tables.
    panelDb();
    $created=array();
    try {
        foreach (panelDocumentViewsDefinitions() as $name=>$definition) {
            panelDb()->query('CREATE TEMPORARY TABLE '.panelTable($name)." ($definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $created[]=$name;
        }
        $now=time();$before=$checks;
        viewCheck(panelDocumentViewsIncrement($input,$now)===1,'first open');
        viewCheck(panelDocumentViewsIncrement($input,$now)===1,'duplicate transport event');
        $blocked=array_merge($input,array('event'=>str_repeat('c',32)));
        viewCheck(panelDocumentViewsIncrement($blocked,$now)===1,'new click in same second suppressed');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('event'=>str_repeat('d',32))),$now+1799)===1,'still suppressed after 29m59s');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('event'=>str_repeat('e',32))),$now+1800)===2,'next counted at exactly 30 minutes');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('event'=>str_repeat('f',32))),$now+1801)===2,'second window suppression');
        viewCheck(panelDocumentViewsIncrement($blocked,$now+3601)===2,'old suppressed event replay never counts');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('viewer'=>$v2,'event'=>str_repeat('3',32))),$now+1801)===3,'another viewer independent');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('article'=>$b,'event'=>str_repeat('4',32))),$now+1801)===1,'other article independent');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('document'=>$e,'event'=>str_repeat('5',32))),$now+1801)===1,'other document independent');
        $row=panelRow('SELECT LOWER(HEX(viewer_document)) AS digest,counted_at FROM '.panelTable('panel_document_view_window').' WHERE viewer_document=UNHEX(?)',array($digest));
        viewCheck($row && $row['digest']===$digest && (int)$row['counted_at']===$now+1800,'only scoped digest and last counted time stored');
        panelDocumentViewsCleanup($now+3599);
        viewCheck((int)panelRow('SELECT COUNT(*) AS n FROM '.panelTable('panel_document_view_window'))['n']===4,'cleanup retains unexpired windows');
        panelDocumentViewsCleanup($now+3600);
        viewCheck(!panelRow('SELECT counted_at FROM '.panelTable('panel_document_view_window').' WHERE viewer_document=UNHEX(?)',array($digest)),'cleanup removes expired window');
        viewCheck(panelDocumentViewsIncrement(array_merge($input,array('event'=>str_repeat('6',32))),$now+3600)===4,'new window after cleanup preserves total');
        echo "DOCUMENT_VIEWS_SQL_OK=".($checks-$before)."\n";
    } finally {
        foreach ($created as $name) { panelDb()->query('DROP TEMPORARY TABLE '.panelTable($name)); }
    }
}
