<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('DIAFAN',true);define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
$checks=0;
function libCheck($ok,$name){global $checks;if(!$ok){throw new RuntimeException($name);}++$checks;}
function block($title,$body='Текст образца',$id=''){
    return '<section data-nwd-document="1" data-title="'.panelHtml($title).'"'.($id?' data-nwd-id="'.$id.'"':'').'><p>'.$body.'</p></section>';
}
function row($id,$slug,$content,$date=100){
    return array('id'=>$id,'slug'=>$slug,'title'=>'Статья '.$slug,'published_at'=>$date,'payload'=>panelJson(array('content'=>$content)));
}
$a=block('Инструкция по охране труда при работе с УШМ');
$b=block('Должностная инструкция электромонтёра');
$c=block('Журнал учёта');
$d=block('Образец документа','ИНСТРУКЦИЯ ПО ОХРАНЕ ТРУДА для инженера');
$docs=NwdDocumentLibrary::collect(array(row('1','article-one',$a.$b.$c,200),row('2','article-two',$d,100)));
libCheck(count($docs)===3,'only instructions included');
libCheck($docs[0]['type']==='iot' && $docs[1]['type']==='job','types');
libCheck(strpos($docs[2]['title'],'ИНСТРУКЦИЯ ПО ОХРАНЕ ТРУДА')===0,'generic label resolved');
libCheck(NwdDocumentLibrary::listing($docs,array('q'=>'болгарка'))['total']===1,'synonym');
libCheck(NwdDocumentLibrary::listing($docs,array('q'=>'электромонтер'))['total']===1,'yo normalization');
libCheck(NwdDocumentLibrary::listing($docs,array('q'=>'ИОТ'))['total']===2,'IOT abbreviation');
libCheck(NwdDocumentLibrary::listing($docs,array('q'=>'ДИ','type'=>'iot'))['total']===0,'combined filter');
libCheck(NwdDocumentLibrary::listing($docs,array('type'=>'job'))['total']===1,'job filter');
libCheck(NwdDocumentLibrary::listing($docs,array('q'=>array('bad'),'type'=>array('bad'),'p'=>array(2)))['total']===3,'invalid query safe');
libCheck(NwdDocumentLibrary::listing($docs,array('sort'=>'alpha'))['items'][0]['type']==='job','alphabetical');
libCheck(NwdDocumentLibrary::listing($docs,array('sort'=>'new'))['items'][2]['published']===100,'newest');
$first=null;$guest=panelRenderDocuments($a.$b.$c,false,$first);
libCheck($first==='nwd-document-1','legacy first document');
foreach($docs as $doc){if($doc['article']==='1'){libCheck(strpos($guest,'id="'.parse_url($doc['url'],PHP_URL_FRAGMENT).'"')!==false,'exact matching anchor');}}
libCheck(substr_count($guest,'data-document-copy hidden')===3 && substr_count($guest,'data-document-request')===3,'guest permissions');
libCheck(strpos(panelRenderDocuments($a,true),'data-document-copy hidden')===false,'editor copy');
$editor=panelDocumentEditorHtml($a.$b);
$nodes=panelDocumentNodes(panelUtf8Document($editor));$ids=array_map(function($n){return $n->getAttribute('data-nwd-id');},$nodes);
libCheck($ids[0]===substr(parse_url($docs[0]['url'],PHP_URL_FRAGMENT),4),'old block keeps link on first edit');
$renamed=block('Инструкция по охране труда при работе с угловой шлифовальной машиной','Изменённый образец',$ids[0]);
$reordered=panelRenderDocuments($b.$renamed);
libCheck(strpos($reordered,'id="doc-'.$ids[0].'"')!==false && strpos($reordered,'id="nwd-document-2" data-nwd-document="1" data-nwd-id="'.$ids[0].'"')!==false,'stable after rename and reorder');
$twice=panelDocumentIds(panelUtf8Document($renamed.$renamed));
libCheck($twice[0]->getAttribute('data-nwd-id')!==$twice[1]->getAttribute('data-nwd-id'),'duplicate IDs deconflicted');
$many=array();for($i=0;$i<35;$i++){$many[]=row((string)$i,'article-'.$i,$a,$i);}
$pages=NwdDocumentLibrary::listing(NwdDocumentLibrary::collect($many),array('p'=>2));
libCheck($pages['pages']===2 && count($pages['items'])===5 && $pages['total']===35,'pagination');
libCheck(NwdDocumentLibrary::url(array('q'=>'УШМ','type'=>'iot','sort'=>'new','p'=>1))==='/biblioteka/?q=%D0%A3%D0%A8%D0%9C&type=iot&sort=new','query link');
$library=NwdDocumentLibrary::listing($docs,array());ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$view=ob_get_clean();
libCheck(substr_count($view,'data-library-document')===3 && strpos($view,'Текст образца')===false,'catalog does not duplicate content');
libCheck(strpos($view,'Журнал учёта')===false && strpos($view,'name="q"')!==false,'catalog taxonomy and GET search');
$searchView=panelUtf8Document($view);$searchXpath=new DOMXPath($searchView);
$searchForm=$searchXpath->query('//form[@role="search"]')->item(0);
libCheck($searchForm && $searchForm->getAttribute('method')==='get' && $searchForm->getAttribute('action')==='/biblioteka/','search GET fallback');
libCheck(trim($searchXpath->query('.//label[@for="nwd-library-q"]',$searchForm)->item(0)->textContent)==='Поиск по документам','approved search label');
libCheck(trim($searchXpath->query('.//button[@type="submit"]',$searchForm)->item(0)->textContent)==='Найти','visible search button');
libCheck($searchXpath->query('.//span[@class="nwd-library-search__icon"]',$searchForm)->length===1,'search icon');
$approvedExamples=array('электромонтёр','УШМ','электроинструмент');
libCheck($library['suggestions']===$approvedExamples,'approved fixed examples');
libCheck(NwdDocumentLibrary::listing(array(),array())['suggestions']===$approvedExamples,'examples visible in empty catalog');
$empty=NwdDocumentLibrary::listing($docs,array('q'=>'несуществующая инструкция','type'=>'job'));
libCheck($empty['total']===0 && $empty['suggestions']===$approvedExamples,'examples visible after no results');
$library=NwdDocumentLibrary::listing(array(),array());ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$emptyView=ob_get_clean();
$emptyDoc=panelUtf8Document($emptyView);$emptyXpath=new DOMXPath($emptyDoc);
// The sidebar retains the approved taxonomy, even with no documents.
$categoryLinks=$emptyXpath->query('//aside//nav[@aria-label="Виды документов"]/a');
libCheck($categoryLinks->length===3,'both supported categories persist in empty catalog');
$expectedCategories=array('Все документы','Инструкции по охране труда','Должностные инструкции');
foreach($categoryLinks as $i=>$link){
    libCheck(trim($link->getElementsByTagName('span')->item(0)->textContent)===$expectedCategories[$i] && trim($link->getElementsByTagName('b')->item(0)->textContent)==='0','empty category '.$i);
}
libCheck($categoryLinks->item(0)->getAttribute('aria-current')==='page' && $categoryLinks->item(1)->getAttribute('href')==='/biblioteka/?type=iot' && $categoryLinks->item(2)->getAttribute('href')==='/biblioteka/?type=job','empty category navigation');
libCheck(trim($emptyXpath->query('//div[@class="nwd-library-count"]/h2')->item(0)->textContent)==='0 документов' && $emptyXpath->query('//a[@data-library-document]')->length===0,'truthful empty count and no fake records');
$populatedLinks=$searchXpath->query('//aside//nav[@aria-label="Виды документов"]/a');
libCheck(array_map(function($i)use($populatedLinks){return trim($populatedLinks->item($i)->getElementsByTagName('b')->item(0)->textContent);},array(0,1,2))===array('3','2','1'),'populated counts');
libCheck(trim($searchXpath->query('//div[@class="nwd-library-count"]/h2')->item(0)->textContent)==='3 документа','populated count label');
libCheck(NwdDocumentLibrary::countLabel(1)==='1 документ' && NwdDocumentLibrary::countLabel(11)==='11 документов' && NwdDocumentLibrary::countLabel(21)==='21 документ' && NwdDocumentLibrary::countLabel(24)==='24 документа','Russian plural forms');
libCheck($searchXpath->query('//a[@data-library-document]//span[@class="nwd-library-document__action"]/span[normalize-space(.)="Открыть"]')->length===3 && $searchXpath->query('//span[@class="nwd-library-document__type"]')->length===0,'approved compact document rows');
libCheck($searchXpath->query('//a[@data-library-document]//span[@class="nwd-library-paper__sheet"]')->length===3,'approved paper icon');
libCheck($searchXpath->query('//form[@class="nwd-library-sort"]/select[@name="sort"]')->length===1 && $searchXpath->query('//form[@class="nwd-library-sort"]/button[@type="submit"]')->length===1,'native sort and no-script fallback');
$examples=$emptyXpath->query('//div[@class="nwd-library-suggestions"]/a');
libCheck($examples->length===3 && trim($examples->item(1)->textContent)==='УШМ' && $examples->item(1)->getAttribute('href')==='/biblioteka/?q=%D0%A3%D0%A8%D0%9C','all examples rendered and linked with zero documents');

libCheck(strpos($searchForm->textContent,'Выберите документ')===false,'no duplicate search notes');
$library=NwdDocumentLibrary::listing($docs,array('q'=>'УШМ','type'=>'iot','sort'=>'new'));ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$searched=ob_get_clean();
libCheck(strpos($searched,'>Очистить</a>')!==false && strpos($searched,'name="type" value="iot"')!==false && strpos($searched,'name="sort" value="new"')!==false,'clear, category and sort retained');

$real=NwdAuthorBlog::body('<p>До</p>'.$a.'<p>Между</p>'.$b.'<p>После</p>');
$selected=array_values(array_filter($docs,function($d){return $d['article']==='1';}));
$surrounded=NwdDocumentLibrary::surround($real['html'],$selected,array($docs[2]),3);
libCheck(strpos($surrounded,'nwd-library-in-article')<strpos($surrounded,'id="nwd-document-1"'),'navigation before first');
libCheck(strpos($surrounded,'nwd-library-related')>strpos($surrounded,'id="nwd-document-2"') && strpos($surrounded,'nwd-library-related')<strpos($surrounded,'После'),'recommendations after last');
libCheck(strpos($surrounded,'data-document-copy hidden')!==false,'surround retains access');
libCheck(NwdDocumentLibrary::score(array('title'=>'Инструкция по охране труда при использовании диэлектрических перчаток','terms'=>NwdDocumentLibrary::terms('Инструкция по охране труда при использовании диэлектрических перчаток','iot')),'перчатки')>0,'gloves inflection');
echo "LIBRARY_BEHAVIOR_OK=$checks\n";
