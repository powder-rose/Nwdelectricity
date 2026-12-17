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
$c=block('Акт обследования');
$d=block('Образец документа','ИНСТРУКЦИЯ ПО ОХРАНЕ ТРУДА для инженера');
$docs=NwdDocumentLibrary::collect(array(row('1','article-one',$a.$b.$c,200),row('2','article-two',$d,100)));
libCheck(count($docs)===3,'excluded unrequested act');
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
libCheck(strpos($view,'Акт обследования')===false && strpos($view,'name="q"')!==false,'catalog taxonomy and GET search');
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
libCheck($categoryLinks->length===7,'all six categories persist in empty catalog');
$expectedCategories=array('Все документы','Инструкции по охране труда','Должностные инструкции','Производственные инструкции','Протоколы','Журналы','Приказы');
foreach($categoryLinks as $i=>$link){
    libCheck(trim($link->getElementsByTagName('span')->item(0)->textContent)===$expectedCategories[$i] && trim($link->getElementsByTagName('b')->item(0)->textContent)==='0','empty category '.$i);
}
libCheck($categoryLinks->item(0)->getAttribute('aria-current')==='page' && $categoryLinks->item(1)->getAttribute('href')==='/biblioteka/?type=iot' && $categoryLinks->item(2)->getAttribute('href')==='/biblioteka/?type=job','empty category navigation');
libCheck(trim($emptyXpath->query('//div[@class="nwd-library-count"]/h2')->item(0)->textContent)==='0 документов' && $emptyXpath->query('//a[@data-library-document]')->length===0,'truthful empty count and no fake records');
$populatedLinks=$searchXpath->query('//aside//nav[@aria-label="Виды документов"]/a');
libCheck(array_map(function($i)use($populatedLinks){return trim($populatedLinks->item($i)->getElementsByTagName('b')->item(0)->textContent);},range(0,6))===array('3','2','1','0','0','0','0'),'populated counts');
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
// A related link must carry the destination UUID and stable document ID, without adding a visible counter.
$targetArticle='d5d9c752-512c-4f90-bd4a-9f4f20006003';
$targetDocs=NwdDocumentLibrary::collect(array(row($targetArticle,'related-target',block('Должностная инструкция инженера'),300)));
libCheck(count($targetDocs)===1,'related target fixture');
$relatedView=NwdDocumentLibrary::surround($real['html'],$selected,$targetDocs,3);
$relatedXp=new DOMXPath(panelUtf8Document($relatedView));
$relatedLinks=$relatedXp->query('//section[contains(concat(" ",normalize-space(@class)," ")," nwd-library-related ")]//a[@data-document-view-link]');
libCheck($relatedLinks->length===1,'one related document link tracked');
$relatedLink=$relatedLinks->item(0);
libCheck($relatedLink->getAttribute('data-document-view-article')===$targetArticle
    && $relatedLink->getAttribute('data-document-view-id')===substr(parse_url($targetDocs[0]['url'],PHP_URL_FRAGMENT),4)
    && $relatedLink->getAttribute('href')===$targetDocs[0]['url'],'related link carries destination identity and original anchor');
libCheck($relatedXp->query('.//*[@data-document-view-count]',$relatedLink)->length===0,'related link has no extra visible counter');
libCheck($relatedXp->query('//section[@class="nwd-library-related"]/a[not(@data-document-view-link)]')->length===1,'category link is not a document view');

libCheck(NwdDocumentLibrary::score(array('title'=>'Инструкция по охране труда при использовании диэлектрических перчаток','terms'=>NwdDocumentLibrary::terms('Инструкция по охране труда при использовании диэлектрических перчаток','iot')),'перчатки')>0,'gloves inflection');

// New catalog categories: main document type, not a referenced sample in its heading.
$examplesByType=array(
 'protocol'=>array('Протокол проверки знаний','Образец заполнения протокола испытаний','ПРОТОКОЛ № 12','Шаблон протокола комиссии'),
 'journal'=>array('Журнал учёта инструкций по охране труда','Образец заполненного журнала учёта','ЖУРНАЛ регистрации работ','Форма журнала осмотров'),
 'order'=>array('Приказ об утверждении производственной инструкции','Образец приказа о назначении ответственного','ПРИКАЗ № 123','Пример оформления приказа'),
 'production'=>array('Производственная инструкция по эксплуатации','Образец производственной инструкции электромонтёра','Типовая производственная инструкция','Инструкция производственная по эксплуатации'),
 'iot'=>array('Образец инструкции по охране труда при ведении журнала','ИОТ для электромонтёра'),
 'job'=>array('Должностная инструкция ответственного за ведение журнала','Образец ДИ инженера')
);
foreach($examplesByType as $type=>$names){
    foreach($names as $name){libCheck(NwdDocumentLibrary::type($name)===$type,'classification: '.$name);}
}
foreach(array('Акт проверки','Образец заполнения акта','Положение о порядке утверждения инструкций по охране труда','Перечень инструкций по охране труда','Обычный текст о приказе') as $name){
    libCheck(NwdDocumentLibrary::type($name)==='','unsupported title: '.$name);
}
$expandedHtml=block('Образец документа','ПРОТОКОЛ проверки знаний электробезопасности')
    .block('Журнал учёта инструкций по охране труда')
    .block('Образец приказа','ПРИКАЗ о назначении ответственного')
    .block('Производственная инструкция по эксплуатации электроустановок')
    .block('Образец документа','ЖУРНАЛ</p><p>учёта работ по нарядам')
    .block('Акт проверки')
    .'<p>Упоминание приказа, журнала и протокола вне образца</p>';
$expanded=NwdDocumentLibrary::collect(array(row('3','expanded-article',$expandedHtml,300)));
libCheck(array_column($expanded,'type')===array('protocol','journal','order','production','journal'),'expanded catalog exact types');
libCheck($expanded[0]['title']==='ПРОТОКОЛ проверки знаний электробезопасности','generic protocol title');
libCheck($expanded[2]['title']==='ПРИКАЗ о назначении ответственного','generic order title');
libCheck($expanded[4]['title']==='ЖУРНАЛ учёта работ по нарядам','split heading title');
$expandedGuest=panelRenderDocuments($expandedHtml);
foreach($expanded as $entry){libCheck(strpos($expandedGuest,'id="'.parse_url($entry['url'],PHP_URL_FRAGMENT).'"')!==false,'expanded link targets real rendered sample');}
$combined=array_merge($docs,$expanded);$ext=NwdDocumentLibrary::listing($combined,array());
libCheck($ext['counts']===array(''=>8,'iot'=>2,'job'=>1,'production'=>1,'protocol'=>1,'journal'=>2,'order'=>1),'six category counts');
foreach(array('production'=>1,'protocol'=>1,'journal'=>2,'order'=>1) as $type=>$count){
    $filteredList=NwdDocumentLibrary::listing($combined,array('type'=>$type,'sort'=>'alpha'));
    libCheck($filteredList['total']===$count && $filteredList['state']['type']===$type && count(array_unique(array_column($filteredList['items'],'type')))===1,'category filter: '.$type);
}
libCheck(NwdDocumentLibrary::listing($combined,array('q'=>'журнал','type'=>'journal'))['total']===2,'journal search with category');
libCheck(NwdDocumentLibrary::listing($combined,array('q'=>'производственные инструкции','type'=>'production'))['total']===1,'production search');
libCheck(NwdDocumentLibrary::listing($combined,array('q'=>'протоколы','type'=>'protocol'))['total']===1,'protocol plural search');
libCheck(NwdDocumentLibrary::listing($combined,array('q'=>'приказы','type'=>'order'))['total']===1,'order plural search');
$legacy='<blockquote><p>УТВЕРЖДАЮ</p><p>ПРИКАЗ № 1</p><p>'.str_repeat('Текст документа для примера. ',12).'</p></blockquote>';
$legacyDoc=NwdDocumentLibrary::collect(array(row('4','legacy-order',$legacy)));
libCheck(count($legacyDoc)===1 && $legacyDoc[0]['type']==='order' && strpos(panelRenderDocuments($legacy),'id="'.parse_url($legacyDoc[0]['url'],PHP_URL_FRAGMENT).'"')!==false,'recognized legacy order and stable anchor');
libCheck(NwdDocumentLibrary::metadataRevision(panelHtml(NwdDocumentLibrary::LEGACY_SEO_TITLE),panelHtml(NwdDocumentLibrary::LEGACY_DESCRIPTION))==='legacy','accept existing metadata');
libCheck(NwdDocumentLibrary::metadataRevision(panelHtml(NwdDocumentLibrary::SEO_TITLE),panelHtml(NwdDocumentLibrary::DESCRIPTION))==='current','accept upgraded metadata');
libCheck(NwdDocumentLibrary::metadataRevision('Custom title',panelHtml(NwdDocumentLibrary::LEGACY_DESCRIPTION))==='' && NwdDocumentLibrary::metadataRevision(panelHtml(NwdDocumentLibrary::LEGACY_SEO_TITLE),panelHtml(NwdDocumentLibrary::DESCRIPTION))==='','reject unrelated or mixed metadata');

echo "LIBRARY_BEHAVIOR_OK=$checks\n";

// Deployment gate regression: the real library content and shared-head
// tracking-pixel shape, without making HTTP requests or using the database.
define('NWD_LIBRARY_PUBLIC_TEST',true);
require __DIR__.'/check-library-public.php';
$head='<head><meta charset="utf-8"><title>'.NwdDocumentLibrary::h(NwdDocumentLibrary::SEO_TITLE).'</title><meta name="description" content="'.NwdDocumentLibrary::h(NwdDocumentLibrary::DESCRIPTION).'"><link href="https://nwdelectricity.ru/biblioteka/" rel="canonical"><meta name="robots" content="all"></head>';
$body='<body class="page-inn page-editorial nwd-library-page"><header><a href="/biblioteka/">Библиотека</a></header><main>'.$view.'</main><footer><a href="/biblioteka/">Библиотека</a></footer><a class="nwd-service-callback" href="#modal">Заказать звонок</a></body>';
$catalog='<!doctype html><html lang="ru">'.$head.$body.'</html>';
$pixel='<noscript><img src="/tracking-pixel.gif" alt=""></noscript>';
$withPixel=str_replace('</head>',$pixel.'</head>',$catalog);
// Exercise the actual filtered page, including its independent sort form.
$filtered=str_replace(array('content="all"','<main>'.$view.'</main>'),array('content="noindex, follow"','<main>'.$searched.'</main>'),$withPixel);
$filteredDoc=panelUtf8Document($filtered);$filteredXp=new DOMXPath($filteredDoc);
if($filteredXp->query('//input[@name="q"]')->length!==2){throw new RuntimeException('Filtered fixture must reproduce both production q fields');}
$library=NwdDocumentLibrary::listing($docs,array('type'=>'iot'));ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$categoryView=ob_get_clean();
$library=NwdDocumentLibrary::listing($docs,array('q'=>'несуществующая инструкция'));ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$noResultsView=ob_get_clean();
$categoryPage=str_replace('<main>'.$searched.'</main>','<main>'.$categoryView.'</main>',$filtered);
$noResultsPage=str_replace('<main>'.$searched.'</main>','<main>'.$noResultsView.'</main>',$filtered);

$cases=array(
    array('clean catalog','main',$catalog,true),
    array('production head pixel','main',$withPixel,true),
    array('head div pixel','main',str_replace('</head>','<div><img src="/tracking.gif" alt=""></div></head>',$catalog),true),
    array('body shown in script','main',str_replace('</head>','<script>var markup="<body class=example>";</script></head>',$withPixel),true),
    array('body shown in comment','main',str_replace('</head>','<!-- <body class="example"> --></head>',$withPixel),true),
    array('real filtered query with hidden sort q','filtered',$filtered,true),
    array('category-only filter, no hidden q','filtered',$categoryPage,true),
    array('valid empty search results','filtered',$noResultsPage,true),
    array('hidden q must not substitute for search input','filtered',str_replace('type="search" name="q"','type="hidden" name="q"',$filtered),false),
    array('missing visible query, hidden remains','filtered',str_replace('type="search" name="q"','type="search" name="other"',$filtered),false),
    array('missing hidden sort query','filtered',str_replace('type="hidden" name="q"','type="hidden" name="other"',$filtered),false),
    array('wrong hidden search query','filtered',preg_replace('~(type="hidden" name="q" value=")[^"]*(")~u','$1wrong$2',$filtered,1),false),
    array('disabled visible search','filtered',str_replace('type="search" name="q"','type="search" name="q" disabled',$filtered),false),
    array('duplicate visible search','filtered',str_replace('<input type="search" name="q"','<input type="search" name="q"><input type="search" name="q"',$filtered),false),
    array('missing results container','filtered',str_replace('id="nwd-library-results"','id="old-results"',$filtered),false),
    array('wrong search method','filtered',str_replace('class="nwd-library-search" method="get"','class="nwd-library-search" method="post"',$filtered),false),
    array('missing sort control','filtered',str_replace('id="nwd-library-sort" name="sort"','id="old-sort" name="sort"',$filtered),false),
    array('main cannot be noindexed','main',$filtered,false),
    array('filtered must be noindexed','filtered',$withPixel,false),
    array('wrong body class','main',str_replace('nwd-library-page','page-old',$withPixel),false),
    array('partial body class','main',str_replace('nwd-library-page','nwd-library-page-old',$withPixel),false),
    array('diagnostic body style','main',str_replace('<body class=','<body style="color:red" class=',$withPixel),false),
    array('duplicate body','main',str_replace('</body>','</body><body class="nwd-library-page"></body>',$withPixel),false),
    array('duplicate main','main',str_replace('</main>','</main><main></main>',$withPixel),false),
    array('missing body with fake comment','main',preg_replace('~<body\\b[^>]*>~','<!-- <body class="nwd-library-page"> -->',$withPixel,1),false),
    array('missing body with fake script','main',preg_replace('~<body\\b[^>]*>~','<script>var markup="<body class=nwd-library-page>";</script>',$withPixel,1),false),
    array('CMS error','main',$withPixel.'[ERROR#4]',false),
    array('raw PHP','main',$withPixel.'<?php echo 1; ?>',false),
    array('wrong heading','main',preg_replace('~<h1\\b[^>]*>.*?</h1>~is','<h1>Wrong</h1>',$withPixel,1),false),
    array('missing SEO title','main',preg_replace('~<title>.*?</title>~is','',$withPixel,1),false),
    array('wrong canonical','main',str_replace('rel="canonical"','rel="alternate"',$withPixel),false),
    array('missing callback','main',str_replace('nwd-service-callback','old-callback',$withPixel),false),
    array('missing documents','main',str_replace('data-library-document','data-other-document',$withPixel),false),
    array('missing search','main',str_replace('name="q"','name="other"',$withPixel),false),
    array('missing results','main',str_replace('id="nwd-library-results"','id="old-results"',$withPixel),false),
);
$gateChecks=0;
foreach($cases as $case){
    $accepted=true;
    try{nwdLibraryValidatePublicResponse($case[1],$case[2]);}catch(RuntimeException $e){$accepted=false;}
    if($accepted!==$case[3]){throw new RuntimeException('Library public gate failed: '.$case[0]);}
    ++$gateChecks;
}
$actualLink=nwdLibraryValidatePublicResponse('main',$withPixel);
if($actualLink!==$docs[0]['url']){throw new RuntimeException('Public gate must return first real sample link');}
++$gateChecks;
$fragment=parse_url($docs[0]['url'],PHP_URL_FRAGMENT);
$articleHtml='<!doctype html><html><body>'.$surrounded.'</body></html>';
if(nwdLibraryValidatePublicResponse('article',$articleHtml,$fragment)!=='LIBRARY_PUBLIC_ARTICLE_OK'){throw new RuntimeException('Article gate failed');}
++$gateChecks;
$articleCases=array(
    array('explicit hidden attribute',str_replace('data-document-copy hidden','data-document-copy="" hidden="hidden"',$articleHtml),true),
    array('visible copy on linked card',preg_replace('~data-document-copy hidden~','data-document-copy', $articleHtml,1),false),
    array('missing request on linked card',preg_replace('~data-document-request~','data-other-request', $articleHtml,1),false),
);
foreach($articleCases as $case){
    $accepted=true;
    try{nwdLibraryValidatePublicResponse('article',$case[1],$fragment);}catch(RuntimeException $e){$accepted=false;}
    if($accepted!==$case[2]){throw new RuntimeException('Article public gate failed: '.$case[0]);}
    ++$gateChecks;
}
if(nwdLibraryValidatePublicResponse('blog','<!doctype html><html><body><a class="nwd-library-entry" href="/biblioteka/">Библиотека</a></body></html>')!=='LIBRARY_PUBLIC_BLOG_OK'){throw new RuntimeException('Blog gate failed');}
++$gateChecks;
$categoryLibrary=NwdDocumentLibrary::listing($combined,array('type'=>'journal'));
$library=$categoryLibrary;ob_start();include ABSOLUTE_PATH.'custom/energo/themes/library_content.php';$journalView=ob_get_clean();
$journalPage=str_replace(array('content="all"','<main>'.$view.'</main>'),array('content="noindex, follow"','<main>'.$journalView.'</main>'),$withPixel);
if(nwdLibraryValidatePublicResponse('filtered',$journalPage,'journal')!=='LIBRARY_PUBLIC_FILTERED_OK'){throw new RuntimeException('Journal public filter failed');}
++$gateChecks;
$wrong=false;try{nwdLibraryValidatePublicResponse('filtered',$journalPage,'order');}catch(RuntimeException $e){$wrong=true;}
if(!$wrong){throw new RuntimeException('Public filter accepted wrong category');}
++$gateChecks;
echo "LIBRARY_PUBLIC_BEHAVIOR_OK=$gateChecks\n";
