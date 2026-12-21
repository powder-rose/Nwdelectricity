<?php
if (!defined('DIAFAN')) { exit; }
require_once __DIR__.'/author_blog.php';
require_once ABSOLUTE_PATH.'redaktsiya/lib/document_library_repository.php';

final class NwdDocumentLibrary {
    const PATH='/biblioteka/';
    const TITLE='Документы по электробезопасности и эксплуатации электроустановок';
    const LEGACY_SEO_TITLE='Документы по электробезопасности — образцы инструкций';
    const LEGACY_DESCRIPTION='Образцы документов по электробезопасности и эксплуатации электроустановок. Инструкции по охране труда и должностные инструкции для предприятий и организаций.';
    const SEO_TITLE='Документы по электробезопасности — образцы и инструкции';
    const DESCRIPTION='Образцы документов по электробезопасности и эксплуатации электроустановок: инструкции по охране труда, должностные и производственные инструкции, протоколы, журналы, приказы.';
    const TYPES=array('iot'=>'Инструкции по охране труда','job'=>'Должностные инструкции','production'=>'Производственные инструкции','protocol'=>'Протоколы','journal'=>'Журналы','order'=>'Приказы');
    const PAGE_SIZE=30;

    public static function h($s) { return NwdAuthorBlog::h($s); }
    // Accept only the exact old and new native metadata pairs, not custom edits.
    public static function metadataRevision($title,$description) {
        if($title===panelHtml(self::SEO_TITLE) && $description===panelHtml(self::DESCRIPTION)){return 'current';}
        if($title===panelHtml(self::LEGACY_SEO_TITLE) && $description===panelHtml(self::LEGACY_DESCRIPTION)){return 'legacy';}
        return '';
    }
    public static function normalize($s) {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',str_replace('ё','е',mb_strtolower($s,'UTF-8'))));
    }
    /** Ignore template-prefix words, but preserve the main document noun. */
    private static function titleCore($title) {
        $s=self::normalize($title);
        return trim(preg_replace('/^(?:(?:готовый|заполненный|примерный|типовой|типовая|типовое|примерная|примерное|образец|шаблон|пример|бланк|форма|заполнения|заполненного|заполненной|оформления|ведения|приведен|приведена|документа)(?: +|$))+/u','',$s));
    }
    public static function type($title) {
        $s=self::titleCore($title);
        // The actual document kind wins over references to other samples in its title.
        if(preg_match('/^протокол(?:а|ы|ов|у|ом|е)?(?: |$)/u',$s)){return 'protocol';}
        if(preg_match('/^журнал(?:а|ы|ов|у|ом|е)?(?: |$)/u',$s)){return 'journal';}
        if(preg_match('/^приказ(?:а|ы|ов|у|ом|е)?(?: |$)/u',$s)){return 'order';}
        if(preg_match('/^(?:акт|программ|перечень|положени)/u',$s)){return '';}
        if(preg_match('/^(?:производственн\p{L}* инструкц\p{L}*|инструкц\p{L}* производственн\p{L}*)(?: |$)/u',$s)){return 'production';}
        if(preg_match('/(?:^| )должностн\p{L}* инструкц\p{L}*(?: |$)|(?:^| )ди(?: |$)/u',$s)){return 'job';}
        if(preg_match('/(?:^| )инструкц\p{L}* по (?:охране труда|от)(?: |$)|(?:^| )иот(?: |$)/u',$s)){return 'iot';}
        return '';
    }
    private static function generic($title) {
        return in_array(self::titleCore($title),array('','образец','документ','документа','образец документа','шаблон','инструкция','инструкции','должностная инструкция','должностной инструкции','инструкция по охране труда','инструкции по охране труда','иот','ди','производственная инструкция','производственной инструкции','протокол','протокола','журнал','журнала','приказ','приказа'),true);
    }
    public static function label(DOMElement $node) {
        $title=panelDocumentTitle($node);
        if(!self::generic($title)){return $title;}
        $body=panelDocumentBodyNode($node);$n=0;$expected=self::type($title);$fallback='';
        foreach($body->getElementsByTagName('*') as $line){
            if(!in_array($line->tagName,array('p','h1','h2','h3','h4'),true)){continue;}
            if(++$n>20){break;}
            $value=trim(preg_replace('/\s+/u',' ',$line->textContent));
            $type=self::type($value);
            if($fallback!=='' && !$type && mb_strlen($fallback.' '.$value,'UTF-8')<=220 &&
                preg_match('/^(?:о |об |по |для |учета |регистрации |проверки |испытаний |измерений |осмотра )/u',self::normalize($value))){
                return $fallback.' '.$value;
            }
            if(!$type || ($expected && $expected!==$type) || mb_strlen($value,'UTF-8')>220){continue;}
            // Only heading-like prefixes qualify, not a sentence mentioning an instruction.
            if(!preg_match('/^(?:должностн|инструкц|производственн|протокол|журнал|приказ|иот(?: |$)|ди(?: |$))/u',self::titleCore($value))){continue;}
            if(!self::generic($value)){return $value;}
            if($fallback===''){$fallback=$value;$expected=$type;}
        }
        return $fallback!==''?$fallback:$title;
    }
    public static function terms($title,$type) {
        $aliases=array('iot'=>'иот','job'=>'ди','production'=>'','protocol'=>'протокол','journal'=>'журнал','order'=>'приказ');
        $s=self::normalize($title.' '.self::TYPES[$type].' '.$aliases[$type]);
        $extra=array();
        if(preg_match('/(?:^| )ушм(?: |$)|углов\p{L}* шлифов|болгарк/u',$s)){$extra[]='болгарка ушм угловая шлифовальная машина электроинструмент';}
        if(preg_match('/перчат(?:к|ок)/u',$s)){$extra[]='перчатки перчаток';}
        if(preg_match('/электромонтер|электромонтажник/u',$s)){$extra[]='электромонтер';}
        if(preg_match('/ответственн\p{L}* за электрохозяйств/u',$s)){$extra[]='оэх ответственный за электрохозяйство';}
        if(preg_match('/электролаборатори|электроизмерительн\p{L}* лаборатори/u',$s)){$extra[]='этл электролаборатория';}
        return self::normalize($s.' '.implode(' ',$extra));
    }
    public static function collect(array $rows) {
        $docs=array();$seen=array();
        foreach($rows as $row){
            if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$row['slug'])){continue;}
            $form=json_decode($row['payload'],true);
            if(!is_array($form) || !is_string($form['content'] ?? null)){continue;}
            $html=panelRestoreUtf8Html($form['content']);
            if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){continue;}
            $nodes=panelDocumentIds(panelUtf8Document($html));
            foreach($nodes as $node){
                $title=self::label($node);$type=self::type($title);
                if(!$type){continue;}
                $stable=$node->getAttribute('data-nwd-id');
                $key=$row['slug'].'#'.$stable;
                if(isset($seen[$key])){continue;}
                $seen[$key]=true;
                $docs[]=array('title'=>$title,'type'=>$type,'terms'=>self::terms($title,$type),
                    'article'=>(string)$row['id'],'articleTitle'=>$row['title'],
                    'published'=>(int)$row['published_at'],'url'=>NwdAuthorBlog::url($row['slug']).'#doc-'.$stable);
            }
        }
        return $docs;
    }
    // Cache only the derived public catalog, never article HTML or view counts.
    // Increase the version when extraction, classification or identity rules change.
    const INDEX_VERSION=1;
    const INDEX_MAX_AGE=3600;
    private static function indexSignature(array $row) {
        return hash('sha256',panelJson(array(
            (string)$row['id'],(string)$row['revision'],(string)$row['updated_at'],
            (string)$row['slug'],(string)$row['title'],(string)$row['published_at']
        )));
    }
    private static function indexRead($path) {
        if(!is_file($path) || is_link($path)){return array();}
        // Bound memory use, and regard truncated or malformed cache as a miss.
        $raw=@file_get_contents($path,false,null,0,8388609);
        if($raw===false || strlen($raw)>8388608){return array();}
        $data=json_decode($raw,true);
        return is_array($data) && ($data['version']??null)===self::INDEX_VERSION &&
            is_array($data['entries']??null)?$data['entries']:array();
    }
    private static function indexWrite($path,array $entries) {
        // Keep the temporary file under the same protected *.txt rule as the
        // final cache. Atomic rename permits simultaneous readers and writers.
        if(!is_dir(dirname($path)) || is_link(dirname($path)) || is_link($path)){return;}
        $tmp=null;
        try{
            $json=panelJson(array('version'=>self::INDEX_VERSION,'entries'=>$entries));
            if(strlen($json)>8388608){return;}
            $tmp=$path.'.'.bin2hex(random_bytes(8)).'.txt';
            if(@file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)){return;}
            @rename($tmp,$path);
        }catch(Throwable $e){
            // A disabled or full cache directory must never break the catalog.
            nwdComponentDiagnosticReport('library.cache_write', null, $e);
        }finally{
            if($tmp!==null && is_file($tmp)){@unlink($tmp);}
        }
    }
    private static function indexEntryValid($entry,array $row,$now) {
        if(!is_array($entry) || ($entry['signature']??null)!==self::indexSignature($row) ||
            !is_int($entry['built']??null) || $entry['built']>$now ||
            $now-$entry['built']>=self::INDEX_MAX_AGE || !is_array($entry['docs']??null)){return false;}
        foreach($entry['docs'] as $doc){
            if(!is_array($doc) || ($doc['article']??null)!==(string)$row['id'] ||
                ($doc['articleTitle']??null)!==$row['title'] || ($doc['published']??null)!==(int)$row['published_at'] ||
                !is_string($doc['title']??null) || !is_string($doc['terms']??null) ||
                !is_string($doc['type']??null) || !isset(self::TYPES[$doc['type']]) ||
                !is_string($doc['url']??null) ||
                !preg_match('~^'.preg_quote(NwdAuthorBlog::url($row['slug']),'~').'#doc-[a-f0-9]{32}$~D',$doc['url'])){return false;}
        }
        return true;
    }
    /** Reconcile with the live public metadata on every request.
     * The loader rechecks the same visibility predicate for missing revisions.
     * The cache is disposable; a missing entry never implies a missing article. */
    public static function indexedCollect(array $metadata,callable $load,$path,$now) {
        $old=self::indexRead($path);$next=array();$missing=array();$order=array();
        foreach($metadata as $row){
            $id=(string)$row['id'];
            if(isset($order[$id])){continue;}
            $order[$id]=true;
            if(self::indexEntryValid($old[$id]??null,$row,$now)){
                $next[$id]=$old[$id];
            }else{
                $missing[]=$id;
            }
        }
        // Fetch only articles which are new, changed or expired, in bounded
        // batches. Missing rows may have become private during this request.
        foreach(array_chunk($missing,20) as $ids){
            $wanted=array_fill_keys($ids,true);
            foreach($load($ids) as $row){
                $id=(string)$row['id'];
                if(!isset($wanted[$id]) || isset($next[$id])){continue;}
                $next[$id]=array('signature'=>self::indexSignature($row),'built'=>$now,'docs'=>self::collect(array($row)));
            }
        }
        $entries=array();$docs=array();
        foreach($order as $id=>$unused){
            if(!isset($next[$id])){continue;}
            $entries[$id]=$next[$id];
            foreach($next[$id]['docs'] as $doc){$docs[]=$doc;}
        }
        // Discard entries outside the current public list, including deleted,
        // restricted and not-yet-published articles. Avoid writes on warm hits.
        if($entries!==$old){self::indexWrite($path,$entries);}
        return $docs;
    }
    public static function all() {
        static $docs=null;
        if($docs===null){
            $now=time();
            $repository=new NwdDocumentLibraryRepository($now);
            // No payloads transferred to PHP on a warm request.
            $docs=self::indexedCollect(
                $repository->metadata(),array($repository,'payloads'),
                ABSOLUTE_PATH.'cache/nwd-document-library-index-v1.txt',$now
            );
        }
        return $docs;
    }
    /** Small, language-aware search, with exact phrases weighted above derived aliases. */
    public static function words($s) {
        $words=explode(' ',self::normalize($s));
        return array_values(array_filter($words,function($w){return $w!=='' && !in_array($w,array('по','в','на','для','и','о','с','при'),true);}));
    }
    private static function stem($s) {
        if(mb_strlen($s,'UTF-8')<5){return $s;}
        return preg_replace('/(?:иями|ами|ями|ого|ему|ому|ыми|ими|ая|яя|ое|ее|ые|ие|ий|ый|ой|ей|ов|ев|ам|ям|ах|ях|ую|юю|а|я|ы|и|у|ю|е|о)$/u','',$s);
    }
    /** Prepare only in request memory; never persist search/ranking state. */
    private static function scoreDocument(array $doc) {
        $terms=self::words($doc['terms']);
        $stems=array();
        foreach($terms as $term){$stems[]=self::stem($term);}
        return array('terms'=>$terms,'stems'=>$stems,'title'=>self::normalize($doc['title']));
    }
    private static function scorePrepared(array $doc,array $words,$phrase) {
        if(!$words){return 1;}
        $score=0;
        foreach($words as $word){
            $hit=0;$stem=self::stem($word);$canStem=mb_strlen($stem,'UTF-8')>=3;
            foreach($doc['terms'] as $index=>$term){
                // An exact hit is maximal; no later term can improve it.
                if($word===$term){$hit=4;break;}
                if($canStem && ($doc['stems'][$index]===$stem || strpos($term,$stem)===0)){$hit=max($hit,2);}
            }
            if(!$hit){return 0;}
            $score+=$hit+(strpos($doc['title'],$word)!==false?3:0);
        }
        return $score+(strpos($doc['title'],$phrase)!==false?12:0);
    }
    public static function score(array $doc,$query) {
        $words=self::words($query);if(!$words){return 1;}
        return self::scorePrepared(self::scoreDocument($doc),$words,self::normalize($query));
    }
    public static function state(array $q) {
        $search=is_string($q['q'] ?? null)?mb_substr(trim($q['q']),0,120,'UTF-8'):'';
        if(!mb_check_encoding($search,'UTF-8')){$search='';}
        $type=is_string($q['type'] ?? null) && isset(self::TYPES[$q['type']])?$q['type']:'';
        $sort=is_string($q['sort'] ?? null) && in_array($q['sort'],array('new','alpha','relevance'),true)?$q['sort']:'';
        $page=is_scalar($q['p'] ?? null)?max(1,(int)$q['p']):1;
        return array('q'=>$search,'type'=>$type,'sort'=>$sort,'p'=>$page);
    }
    public static function url(array $state,array $changes=array()) {
        $args=array_merge($state,$changes);
        foreach($args as $k=>$v){if($v==='' || ($k==='p' && $v===1)){unset($args[$k]);}}
        return self::PATH.($args?'?'.http_build_query($args,'','&',PHP_QUERY_RFC3986):'');
    }
    public static function countLabel($count) {
        $count=(int)$count;
        $last=$count%10;$lastTwo=$count%100;
        $word=$lastTwo>=11 && $lastTwo<=14?'документов':($last===1?'документ':($last>=2 && $last<=4?'документа':'документов'));
        return $count.' '.$word;
    }
    public static function listing(array $docs,array $query) {
        $state=self::state($query);$counts=array_fill_keys(array_merge(array(''),array_keys(self::TYPES)),0);$items=array();$present=array();
        foreach($docs as $doc){
            $present[$doc['type']]=true;
            $score=self::score($doc,$state['q']);if(!$score){continue;}
            $counts['']++;$counts[$doc['type']]=($counts[$doc['type']] ?? 0)+1;
            if($state['type']==='' || $state['type']===$doc['type']){$doc['score']=$score;$items[]=$doc;}
        }
        $sort=$state['sort'] ?: ($state['q']!==''?'relevance':'new');
        usort($items,function($a,$b)use($sort){
            if($sort==='alpha'){$d=strcmp(self::normalize($a['title']),self::normalize($b['title']));if($d){return $d;}}
            if($sort==='relevance' && $a['score']!==$b['score']){return $b['score']<=>$a['score'];}
            return ($b['published']<=>$a['published']) ?: strcmp($a['url'],$b['url']);
        });
        // These are fixed example queries, not a list of guaranteed matches.
        // Keep the approved search layout even for an empty or filtered catalog.
        $suggestions=array('электромонтёр','УШМ','электроинструмент');
        $total=count($items);$pages=max(1,(int)ceil($total/self::PAGE_SIZE));$state['p']=min($pages,$state['p']);
        return array('state'=>$state,'counts'=>$counts,'present'=>$present,'total'=>$total,'pages'=>$pages,
            'sort'=>$sort,'suggestions'=>$suggestions,'items'=>array_slice($items,($state['p']-1)*self::PAGE_SIZE,self::PAGE_SIZE));
    }
    /** Place lightweight navigation at the actual sample boundaries, not at the end of an unrelated article. */
    public static function surround($html,array $owned,array $related,$total) {
        if(!$owned){return $html;}
        $doc=panelUtf8Document($html);$xpath=new DOMXPath($doc);$cards=array();
        $wanted=array();
        foreach($owned as $entry){$wanted[substr(parse_url($entry['url'],PHP_URL_FRAGMENT),4)]=true;}
        foreach($xpath->query('//*[@data-nwd-id and @data-document-index]') as $card){
            if(isset($wanted[$card->getAttribute('data-nwd-id')])){$cards[]=$card;}
        }
        if(!$cards){return $html;}
        $category=count(array_unique(array_column($owned,'type')))===1?$owned[0]['type']:'';
        $before='<div class="nwd-library-in-article"><span>В этой статье: '.count($owned).' '.(count($owned)===1?'образец':(count($owned)>=2 && count($owned)<=4?'образца':'образцов')).'</span><a href="/biblioteka/">Все документы сайта ('.(int)$total.') ↗</a></div>';
        $after='<section class="nwd-library-related" aria-labelledby="nwd-library-related-title"><h2 id="nwd-library-related-title">'.($related?'Другие документы по теме':'Библиотека документов').'</h2>';
        if($related){
            $after.='<ul>';
            foreach($related as $item){
                // The recommendation belongs to the target article, not the current article.
                $document=substr((string)parse_url($item['url'],PHP_URL_FRAGMENT),4);
                $after.='<li><a data-document-view-link data-document-view-article="'.self::h($item['article']).'" data-document-view-id="'.self::h($document).'" href="'.self::h($item['url']).'">'.self::h($item['title']).' <span aria-hidden="true">↗</span></a></li>';
            }
            $after.='</ul>';
        }
        $after.='<a href="'.self::h(self::url(array('type'=>$category))).'">'.($category?self::h(self::TYPES[$category]):'Все документы в библиотеке').' ↗</a></section>';
        $first=$cards[0];$last=$cards[count($cards)-1];
        $first->parentNode->insertBefore($doc->importNode(panelUtf8Document($before)->getElementsByTagName('body')->item(0)->firstChild,true),$first);
        $tail=$doc->importNode(panelUtf8Document($after)->getElementsByTagName('body')->item(0)->firstChild,true);
        $last->parentNode->insertBefore($tail,$last->nextSibling);
        $out='';foreach($doc->getElementsByTagName('body')->item(0)->childNodes as $child){$out.=$doc->saveHTML($child);}
        return $out;
    }

    public static function related($articleId,$html,?array $catalog=null) {
        if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return array();}
        $current=array();
        foreach(panelDocumentNodes(panelUtf8Document($html)) as $node){
            $label=self::label($node);$type=self::type($label);
            if(!$type){continue;}
            $words=array();
            foreach(self::words($label) as $word){
                if(mb_strlen($word,'UTF-8')>=5 && !preg_match('/^(?:инструкц|должност|производствен|охран|труд|протокол|журнал|приказ)/u',$word)){
                    // Keep duplicate words within one title: they contributed
                    // independently to the existing sum.
                    $words[]=$word;
                }
            }
            $current[$type][]=$words;
        }
        if(!$current){return array();}
        $result=array();
        foreach(($catalog===null?self::all():$catalog) as $doc){
            if($doc['article']===(string)$articleId || !isset($current[$doc['type']])){continue;}
            $score=0;$prepared=null;$memo=array();
            foreach($current[$doc['type']] as $words){
                $weight=1;
                foreach($words as $word){
                    // A word can recur in several source titles. Normalize
                    // the target only once and reuse that same single-word
                    // score without changing the weight of each occurrence.
                    $key='w:'.$word;
                    if(!isset($memo[$key])){
                        if($prepared===null){$prepared=self::scoreDocument($doc);}
                        $memo[$key]=self::scorePrepared($prepared,array($word),$word);
                    }
                    $weight+=$memo[$key];
                }
                $score=max($score,$weight);
            }
            if($score>0){$doc['score']=$score;$result[]=$doc;}
        }
        usort($result,function($a,$b){return ($b['score']<=>$a['score']) ?: ($b['published']<=>$a['published']) ?: strcmp($a['url'],$b['url']);});
        return array_slice($result,0,4);
    }
}
