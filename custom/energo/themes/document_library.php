<?php
if (!defined('DIAFAN')) { exit; }
require_once __DIR__.'/author_blog.php';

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
    public static function all() {
        static $docs=null;
        if($docs===null){
            $rows=panelRows('SELECT a.id,a.slug,a.title,a.published_at,a.payload FROM '.NwdAuthorBlog::tables().
                " JOIN ".panelTable('rewrite')." r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' AND r.rewrite=CONCAT('articles/',a.slug) WHERE ".
                NwdAuthorBlog::visible()." AND s.access='0' AND (s.date_start=0 OR s.date_start<=?) AND (s.date_finish=0 OR s.date_finish>=?) AND a.published_at<=? ORDER BY a.published_at DESC,a.id",array(time(),time(),time()));
            $docs=self::collect($rows);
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
    public static function score(array $doc,$query) {
        $words=self::words($query);if(!$words){return 1;}
        $terms=self::words($doc['terms']);$title=self::normalize($doc['title']);$score=0;
        foreach($words as $word){
            $hit=0;$stem=self::stem($word);
            foreach($terms as $term){
                if($word===$term){$hit=max($hit,4);}
                elseif(mb_strlen($stem,'UTF-8')>=3 && (self::stem($term)===$stem || strpos($term,$stem)===0)){$hit=max($hit,2);}
            }
            if(!$hit){return 0;}
            $score+=$hit+(strpos($title,$word)!==false?3:0);
        }
        return $score+(strpos($title,self::normalize($query))!==false?12:0);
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
            foreach($related as $item){$after.='<li><a href="'.self::h($item['url']).'">'.self::h($item['title']).' <span aria-hidden="true">↗</span></a></li>';}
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

    public static function related($articleId,$html) {
        if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return array();}
        $current=array();
        foreach(panelDocumentNodes(panelUtf8Document($html)) as $node){
            $label=self::label($node);$type=self::type($label);
            if($type){$current[]=array('title'=>$label,'type'=>$type);}
        }
        if(!$current){return array();}
        $result=array();
        foreach(self::all() as $doc){
            if($doc['article']===(string)$articleId){continue;}
            $score=0;
            foreach($current as $source){
                if($source['type']!==$doc['type']){continue;}
                $weight=1;
                foreach(self::words($source['title']) as $word){
                    if(mb_strlen($word,'UTF-8')>=5 && !preg_match('/^(?:инструкц|должност|производствен|охран|труд|протокол|журнал|приказ)/u',$word)){
                        $weight+=self::score($doc,$word);
                    }
                }
                $score=max($score,$weight);
            }
            if($score>0){$doc['score']=$score;$result[]=$doc;}
        }
        usort($result,function($a,$b){return ($b['score']<=>$a['score']) ?: ($b['published']<=>$a['published']) ?: strcmp($a['url'],$b['url']);});
        return array_slice($result,0,4);
    }
}
