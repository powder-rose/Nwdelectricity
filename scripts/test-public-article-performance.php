<?php
/** Differential regressions and informational microbenchmarks.
 * Reference functions below are the rendering and scoring paths from
 * 7014fb7, with renamed entry points and injected catalog for offline testing.
 * The optional --database mode is local/read-only and does not use all().
 */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
define('DIAFAN',true);
define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
$checks=0;
function performanceCheck($ok,$label){
    global $checks;
    if(!$ok){throw new RuntimeException('PUBLIC_ARTICLE_PERFORMANCE_FAILED='.$label);}
    ++$checks;
}

function performanceOldEditorHtml($html,$convertLegacy=false){
    if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return $html;}
    $doc=panelUtf8Document($html);$nodes=panelDocumentIds($doc);if(!$nodes){return $html;}
    if($convertLegacy){
        foreach($nodes as $node){
            if($node->tagName!=='blockquote'){continue;}
            $section=$doc->createElement('section');
            $section->setAttribute('data-nwd-document','1');
            $section->setAttribute('data-nwd-id',$node->getAttribute('data-nwd-id'));
            $section->setAttribute('data-title',panelDocumentTitle($node));
            while($node->firstChild){$section->appendChild($node->firstChild);}
            $node->parentNode->replaceChild($section,$node);
        }
    }
    $output='';
    foreach($doc->getElementsByTagName('body')->item(0)->childNodes as $node){$output.=$doc->saveHTML($node);}
    return $output;
}

function performanceOldRenderDocuments($html,$copyAllowed=false,&$firstDocumentId=null){
    $firstDocumentId=null;
    if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return $html;}
    $doc=panelUtf8Document($html);$nodes=panelDocumentIds($doc);
    if(!$nodes){return $html;}
    foreach($nodes as $index=>$node){
        $title=panelDocumentTitle($node);
        $body=panelDocumentBodyNode($node);$inside='';foreach($body->childNodes as $child){$inside.=$doc->saveHTML($child);}
        $documentId='nwd-document-'.($index+1);
        $id='nwd-document-title-'.($index+1);$label=panelHtml($title);
        $card='<section class="nwd-document" id="'.$documentId.'" data-nwd-document="1" data-nwd-id="'.$node->getAttribute('data-nwd-id').'" data-document-index="'.($index+1).'" data-document-access="'.($copyAllowed?'editor':'visitor').'" data-title="'.$label.'" aria-labelledby="'.$id.'">'
            .'<span class="nwd-document-anchor" id="doc-'.$node->getAttribute('data-nwd-id').'" aria-hidden="true"></span>'
            .'<header class="nwd-document__head"><span class="nwd-document__icon" aria-hidden="true"></span><div><span class="nwd-document__eyebrow">Образец документа</span><p class="nwd-document__title" id="'.$id.'">'.$label.'</p></div>'
            .'<a class="nwd-document__request" href="/kontakty/" data-document-request'.($copyAllowed?' hidden':'').'>Запросить документ <span aria-hidden="true">↗</span></a>'
            .'<button type="button" class="nwd-document__copy" data-document-copy'.($copyAllowed?'':' hidden').'>Скопировать образец</button></header>'
            .'<details class="nwd-document__details"><summary><span class="nwd-document__show">Открыть образец</span><span class="nwd-document__hide">Скрыть образец</span>'.panelDocumentViewMarkup('',$node->getAttribute('data-nwd-id')).'<i aria-hidden="true">+</i></summary>'
            .'<div class="nwd-document__body" data-nwd-document-body="1">'.$inside.'</div></details><p class="nwd-document__status" role="status" aria-live="polite"></p></section>';
        $rendered=panelUtf8Document($card)->getElementsByTagName('body')->item(0)->firstChild;
        $node->parentNode->replaceChild($doc->importNode($rendered,true),$node);
        if($index===0){$firstDocumentId=$documentId;}
    }
    $result='';foreach($doc->getElementsByTagName('body')->item(0)->childNodes as $node){$result.=$doc->saveHTML($node);}
    return $result;
}

function performanceOldBody($html) {
    require_once ABSOLUTE_PATH.'custom/energo/includes/thermal_links.php';
    $html=performanceOldEditorHtml($html);
    $html=nwdThermalMarkup($html,array('path'=>'services/teplovizionnoe-obsledovanie-elektrooborudovaniya'));
    $doc=panelUtf8Document($html);$toc=array();$used=array();$index=0;
    foreach($doc->getElementsByTagName('h2') as $heading) {
        $index++;$id=$heading->getAttribute('id');
        if(!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,99}$/D',$id) || isset($used[$id])) { $id='section-'.$index; }
        $used[$id]=true;$heading->setAttribute('id',$id);
        if(count($toc)<12 && !panelInsideDocument($heading)) { $toc[]=array('id'=>$id,'text'=>$heading->textContent); }
    }
    $result='';foreach($doc->getElementsByTagName('body')->item(0)->childNodes as $node){$result.=$doc->saveHTML($node);}
    $html=performanceOldRenderDocuments($result,false,$firstDocumentId);
    return array('html'=>$html,'toc'=>$toc,'firstDocumentId'=>$firstDocumentId);
}

function performanceOldStem($s) {
    if(mb_strlen($s,'UTF-8')<5){return $s;}
    return preg_replace('/(?:иями|ами|ями|ого|ему|ому|ыми|ими|ая|яя|ое|ее|ые|ие|ий|ый|ой|ей|ов|ев|ам|ям|ах|ях|ую|юю|а|я|ы|и|у|ю|е|о)$/u','',$s);
}

function performanceOldScore(array $doc,$query) {
    $words=NwdDocumentLibrary::words($query);if(!$words){return 1;}
    $terms=NwdDocumentLibrary::words($doc['terms']);$title=NwdDocumentLibrary::normalize($doc['title']);$score=0;
    foreach($words as $word){
        $hit=0;$stem=performanceOldStem($word);
        foreach($terms as $term){
            if($word===$term){$hit=max($hit,4);}
            elseif(mb_strlen($stem,'UTF-8')>=3 && (performanceOldStem($term)===$stem || strpos($term,$stem)===0)){$hit=max($hit,2);}
        }
        if(!$hit){return 0;}
        $score+=$hit+(strpos($title,$word)!==false?3:0);
    }
    return $score+(strpos($title,NwdDocumentLibrary::normalize($query))!==false?12:0);
}

function performanceOldRelated($articleId,$html,array $catalog) {
    if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return array();}
    $current=array();
    foreach(panelDocumentNodes(panelUtf8Document($html)) as $node){
        $label=NwdDocumentLibrary::label($node);$type=NwdDocumentLibrary::type($label);
        if($type){$current[]=array('title'=>$label,'type'=>$type);}
    }
    if(!$current){return array();}
    $result=array();
    foreach($catalog as $doc){
        if($doc['article']===(string)$articleId){continue;}
        $score=0;
        foreach($current as $source){
            if($source['type']!==$doc['type']){continue;}
            $weight=1;
            foreach(NwdDocumentLibrary::words($source['title']) as $word){
                if(mb_strlen($word,'UTF-8')>=5 && !preg_match('/^(?:инструкц|должност|производствен|охран|труд|протокол|журнал|приказ)/u',$word)){
                    $weight+=performanceOldScore($doc,$word);
                }
            }
            $score=max($score,$weight);
        }
        if($score>0){$doc['score']=$score;$result[]=$doc;}
    }
    usort($result,function($a,$b){return ($b['score']<=>$a['score']) ?: ($b['published']<=>$a['published']) ?: strcmp($a['url'],$b['url']);});
    return array_slice($result,0,4);
}

function performanceBlock($title,$html,$id=''){
    return '<section data-nwd-document="1" data-title="'.panelHtml($title).'"'
        .($id!==''?' data-nwd-id="'.panelHtml($id).'"':'').'>'.$html.'</section>';
}
function performanceRow($id,$slug,$content,$date){
    return array('id'=>(string)$id,'slug'=>$slug,'title'=>'Статья '.$slug,'published_at'=>$date,
        'payload'=>panelJson(array('content'=>$content)));
}
function performanceBodyParity($html,$label){
    $before=performanceOldBody($html);
    $after=NwdAuthorBlog::body($html);
    performanceCheck($before===$after,'body byte parity '.$label);
    return $after;
}
function performanceMedian(array $values){
    sort($values,SORT_NUMERIC);return $values[(int)floor(count($values)/2)];
}
function performanceBenchmark($label,callable $old,callable $new){
    // Warm both paths and alternate order. Timings are informational, not
    // assertions: dependent on the PHP version, CPU load and actual content.
    $expected=$old();
    performanceCheck($expected===$new(),'benchmark parity '.$label);
    $oldMs=array();$newMs=array();
    for($i=0;$i<5;$i++){
        foreach(($i%2===0?array('old','new'):array('new','old')) as $which){
            $fn=$which==='old'?$old:$new;
            $start=hrtime(true);$actual=$fn();$ms=(hrtime(true)-$start)/1000000;
            performanceCheck($actual===$expected,'benchmark output '.$label.' '.$i.' '.$which);
            if($which==='old'){$oldMs[]=$ms;}else{$newMs[]=$ms;}
        }
    }
    printf("ARTICLE_PERF_%s_OLD_MS=%.3f\n",$label,performanceMedian($oldMs));
    printf("ARTICLE_PERF_%s_NEW_MS=%.3f\n",$label,performanceMedian($newMs));
}

$id=str_repeat('a',32);
$job=performanceBlock('Должностная инструкция инженера-электрика',
    '<h2 id="duplicate">Заголовок документа</h2><p>Образец &amp; текст, ёлка, № 1 &nbsp; 220 В.</p>'
    .'<ol start="3"><li>Первый</li><li>Второй</li></ol><table><thead><tr><th>Графа</th></tr></thead>'
    .'<tbody><tr><td rowspan="2">Данные</td></tr><tr><td colspan="2">Сумма</td></tr></tbody></table>',
    $id);
$jobTwo=performanceBlock('Должностная инструкция электромонтёра электромонтёра','<p>УТВЕРЖДАЮ</p><p>Работа инженера.</p>',$id);
$iot=performanceBlock('Инструкция по охране труда при работе с диэлектрическими перчатками','<p>Перчатки &lt; 1000 В</p>');
$order=performanceBlock('Приказ о назначении ответственного за электрохозяйство','<p>Текст приказа.</p>','bad-id');
$unknown=performanceBlock('Акт обследования','<p>Другой документ.</p>');
$legacy='<blockquote><p>УТВЕРЖДАЮ</p><p>ДОЛЖНОСТНАЯ ИНСТРУКЦИЯ</p><p>'.str_repeat('Текст должностной инструкции. ',20).'</p></blockquote>';
$nested=performanceBlock('Производственная инструкция по эксплуатации','<div><p>Внешний документ</p>'.$legacy.$iot.'</div>');
$regular='<p>До</p><h2 id="duplicate">Раздел 1</h2>'.$job.'<p>Между</p>'
    .'<h2 id="duplicate">Раздел 2</h2>'.$jobTwo.$legacy.$iot.$order.'<p>После</p>';
$thermal='<p><a href="/services/teplovizionnyy-kontrol-sostoyaniya-elektrooborudovaniya/?a=1&amp;b=2#x">Тепловизионный контроль</a></p>'
    .'<table><tr><td>Тепловизионное обследование</td><td>11 000 ₽</td></tr></table>'.$job;
$fixtures=array(
    'plain article'=>'<h2>Первый</h2><p>Текст.</p><blockquote>Обычная цитата</blockquote>',
    'no block'=>'<h2 id="1">Один</h2><p>Текст &amp; &#8470; &nbsp; <img src="/redaktsiya/image.php?id='.str_repeat('b',32).'" alt="&quot;Фото&quot;"></p>',
    'standard four types'=>$regular,
    'mixed nested'=>$nested.$legacy.$job.$unknown,
    'legacy only'=>$legacy,
    'duplicate explicit IDs'=>$job.$jobTwo,
    'invalid ID'=>$order,
    'existing rendered block'=>performanceOldRenderDocuments($job),
    'malformed markup'=>'<h2>Ввод</h2><div><p>Незакрытые блоки '.$job.'<table><tr><td>Ячейка</table></div>',
    'entities and code'=>'<p>&laquo;Текст&raquo; &lt;h2&gt; 2 &gt; 1</p><pre><code>&lt;section&gt; &amp; &nbsp;</code></pre>'.$job,
    'thermal rewrite'=>$thermal,
    'comment fallback'=>'<!-- <h2>проверка</h2> -->'.$job,
    'unfamiliar markup fallback'=>'<figure><figcaption>Подпись</figcaption></figure>'.$job,
    'raw text fallback'=>'<textarea>текст &amp; &lt;b&gt;</textarea>'.$job,
    'ordinary blockquote inside document'=>performanceBlock('Должностная инструкция','<blockquote>Цитата.</blockquote><p>Продолжение.</p>'),
    'fifteen headings'=>str_repeat('<h2>Повтор</h2><p>Абзац.</p>',15).$job
);
foreach($fixtures as $label=>$html){
    performanceBodyParity($html,$label);
    performanceCheck(performanceOldEditorHtml($html)===panelDocumentEditorHtml($html),'editor parity '.$label);
    performanceCheck(performanceOldEditorHtml($html,true)===panelDocumentEditorHtml($html,true),'legacy conversion parity '.$label);
    foreach(array(false,true) as $copyAllowed){
        $oldFirst=$newFirst=null;
        $old=performanceOldRenderDocuments($html,$copyAllowed,$oldFirst);
        $new=panelRenderDocuments($html,$copyAllowed,$newFirst);
        performanceCheck($old===$new && $oldFirst===$newFirst,'string render and access parity '.$label);
    }
}
$normalized=false;$regularNormalized=panelDocumentEditorHtml($regular,false,$normalized);
$guard=new ReflectionMethod('NwdAuthorBlog','canReuseDocumentTree');
$guard->setAccessible(true);
performanceCheck($normalized && $guard->invoke(null,$regularNormalized),'regular article reaches DOM reuse');
performanceCheck(!$guard->invoke(null,'<!-- comment -->'.$regularNormalized)
    && !$guard->invoke(null,'<textarea>text</textarea>'.$regularNormalized)
    && !$guard->invoke(null,'<pre>text</pre>'.$regularNormalized)
    && !$guard->invoke(null,'<figure>text</figure>'.$regularNormalized),'unfamiliar input retains previous parse path');
$bodyResult=performanceBodyParity($regular,'explicit anchors');
performanceCheck($bodyResult['firstDocumentId']==='nwd-document-1' && strpos($bodyResult['html'],'id="doc-'.$id.'"')!==false,'first document and stable anchor');
performanceCheck(count($bodyResult['toc'])===2,'headings inside documents excluded');
performanceCheck(substr_count($bodyResult['html'],'data-document-copy hidden')===5,'visitor permissions and document count');
performanceCheck(count(NwdAuthorBlog::body($fixtures['fifteen headings'])['toc'])===12,'TOC limit');

$titles=array(
    'Должностная инструкция инженера-электрика',
    'Должностная инструкция инженера электротехнической лаборатории',
    'Должностная инструкция электромонтёра',
    'Должностная инструкция электромонтажника',
    'Должностная инструкция ответственного за электрохозяйство',
    'Инструкция по охране труда при работе с УШМ',
    'Инструкция по охране труда при использовании диэлектрических перчаток',
    'Приказ о назначении ответственного',
    'Журнал учёта работ по нарядам',
    'Протокол испытаний электролаборатории',
    'Производственная инструкция по эксплуатации электроустановок',
    'Образец должностной инструкции для инженеров электриков'
);
$rows=array();
for($i=0;$i<94;$i++){
    $slug='fixture-'.$i;
    $rows[]=performanceRow('fixture-'.$i,$slug,performanceBlock($titles[$i%count($titles)],'<p>Тестовый образец '.$i.'.</p>'),100+($i%5));
}
$catalog=NwdDocumentLibrary::collect($rows);
performanceCheck(count($catalog)===94,'representative catalog size');
$queries=array('','и в на','инженер электрик','инженера','инженеры','электромонтёр','перчаток','перчатки','ушм',
    'ЭЛЕКТРОЛАБОРАТОРИЯ','жо','журнал','протокол испытаний','приказ ответственного','12345','инженер инженер',
    'несуществующее слово','электро','должностные инструкции','электромонтёр электромонтажник','  ЁЛКА  ');
foreach($catalog as $entry){
    foreach($queries as $query){
        performanceCheck(performanceOldScore($entry,$query)===NwdDocumentLibrary::score($entry,$query),'search score parity');
    }
}
$relatedCases=array(
    'job collection'=>$job.$jobTwo.$legacy,
    'mixed related'=>$regular,
    'duplicate source term'=>performanceBlock('Должностная инструкция инженера инженера электрика','<p>Текст</p>').$job,
    'no eligible term'=>performanceBlock('Должностная инструкция','<p>Текст</p>'),
    'same type zero match'=>performanceBlock('Должностная инструкция крановщика','<p>Текст</p>'),
    'legacy source'=>$legacy,
    'nested source'=>$nested,
    'unsupported'=>$unknown,
    'plain'=>'<p>Обычный текст</p>',
);
foreach($relatedCases as $label=>$html){
    $old=performanceOldRelated('fixture-0',$html,$catalog);
    $new=NwdDocumentLibrary::related('fixture-0',$html,$catalog);
    performanceCheck($old===$new,'related ranking and ordering '.$label);
    foreach($new as $item){performanceCheck($item['article']!=='fixture-0','exclude own article');}
    performanceCheck(count($new)<=4,'recommendation limit');
}
performanceCheck(NwdDocumentLibrary::related('fixture-0',$job,array())===array(),'empty explicit catalog does not load global index');
$owned=NwdDocumentLibrary::collect(array(performanceRow('current','current',$regular,400)));
$oldBody=performanceOldBody($regular);
$newBody=NwdAuthorBlog::body($regular);
$oldRelated=performanceOldRelated('current',$regular,$catalog);
$newRelated=NwdDocumentLibrary::related('current',$regular,$catalog);
performanceCheck(NwdDocumentLibrary::surround($oldBody['html'],$owned,$oldRelated,count($catalog)+count($owned))
    ===NwdDocumentLibrary::surround($newBody['html'],$owned,$newRelated,count($catalog)+count($owned)),
    'surrounded HTML byte parity including target document counters and links');

$longPart='<p>Электротехнические работы: проверка, эксплуатация, защита электроустановок № 1. '
    .'<strong>Исправность оборудования.</strong> Результаты представлены в таблице.</p>'
    .'<table><tr><td>Соединение</td><td>Показатель</td></tr><tr><td>Проверка</td><td>Соответствует</td></tr></table>';
$longArticle='<h2>Общие требования</h2>';
for($i=0;$i<4;$i++){
    $longArticle.=performanceBlock($titles[$i],str_repeat($longPart,100)).'<h2>Раздел '.($i+1).'</h2>';
}
echo 'ARTICLE_PERF_SYNTHETIC_HTML_BYTES='.strlen($longArticle)."\n";
performanceBenchmark('BODY',function()use($longArticle){return performanceOldBody($longArticle);},
    function()use($longArticle){return NwdAuthorBlog::body($longArticle);});
performanceBenchmark('RELATED',function()use($longArticle,$catalog){return performanceOldRelated('fixture-0',$longArticle,$catalog);},
    function()use($longArticle,$catalog){return NwdDocumentLibrary::related('fixture-0',$longArticle,$catalog);});

// Optional integration acceptance on the separate local database only.
// Do not use NwdDocumentLibrary::all(): it may update a real library index.
if(in_array('--database',$argv,true)){
    performanceCheck(getenv('NWD_LOCAL')==='1','database parity requires NWD_LOCAL=1');
    $db=panelDb();
    performanceCheck($db->query('SET SESSION TRANSACTION READ ONLY')===true,'read-only session');
    performanceCheck($db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY),'read-only transaction');
    try{
        $repository=new NwdDocumentLibraryRepository(time());
        $metadata=$repository->metadata();
        $ids=array_values(array_unique(array_column($metadata,'id')));
        performanceCheck(count($ids)>0 && count($ids)<=500,'bounded public local dataset');
        $actualCatalog=array();$checkedBodies=0;$checkedRelated=0;$target=null;$targetId=null;
        foreach(array_chunk($ids,10) as $batch){
            $rows=$repository->payloads($batch);
            $byId=array();
            foreach($rows as $row){$byId[(string)$row['id']]=$row;}
            foreach($batch as $id){
                performanceCheck(isset($byId[(string)$id]),'metadata and payload same snapshot');
                $row=$byId[(string)$id];
                $form=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
                performanceCheck(is_string($form['content']??null),'public payload content');
                $html=panelRestoreUtf8Html($form['content']);
                performanceBodyParity($html,$row['slug']);
                ++$checkedBodies;
                $actualCatalog=array_merge($actualCatalog,NwdDocumentLibrary::collect(array($row)));
                if($row['slug']==='dolzhnostnye-instruktsii-inzhenera-elektrika'){
                    $target=$html;$targetId=$row['id'];
                }
            }
            unset($rows,$byId);
        }
        foreach(array_chunk($ids,10) as $batch){
            foreach($repository->payloads($batch) as $row){
                $form=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
                $html=panelRestoreUtf8Html($form['content']);
                performanceCheck(performanceOldRelated($row['id'],$html,$actualCatalog)
                    ===NwdDocumentLibrary::related($row['id'],$html,$actualCatalog),'database ranking '.$row['slug']);
                ++$checkedRelated;
            }
        }
        performanceCheck($checkedBodies===count($ids) && $checkedRelated===count($ids),'all snapshot public articles compared');
        echo 'ARTICLE_PERF_DATABASE_BODIES='.$checkedBodies."\n";
        echo 'ARTICLE_PERF_DATABASE_RELATED='.$checkedRelated."\n";
        echo 'ARTICLE_PERF_DATABASE_DOCUMENTS='.count($actualCatalog)."\n";
        if($target!==null){
            performanceBenchmark('DATABASE_BODY',function()use($target){return performanceOldBody($target);},
                function()use($target){return NwdAuthorBlog::body($target);});
            performanceBenchmark('DATABASE_RELATED',function()use($targetId,$target,$actualCatalog){return performanceOldRelated($targetId,$target,$actualCatalog);},
                function()use($targetId,$target,$actualCatalog){return NwdDocumentLibrary::related($targetId,$target,$actualCatalog);});
        }else{
            echo "ARTICLE_PERF_DATABASE_TARGET_MISSING=1\n";
        }
    }finally{
        performanceCheck($db->rollback(),'database rollback');
    }
    echo "ARTICLE_PERF_DATABASE_OK\n";
}
echo "PUBLIC_ARTICLE_PERFORMANCE_OK=$checks\n";
