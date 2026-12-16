<?php
if(!defined('NWD_PANEL')){http_response_code(404);exit;}

function panelLegacyDocumentTitle($text){
    if(mb_strlen($text,'UTF-8')<180 || !preg_match('/УТВЕРЖДАЮ/iu',$text)){return '';}
    if(preg_match('/ДОЛЖНОСТНАЯ\s+ИНСТРУКЦИЯ/iu',$text)){return 'Должностная инструкция';}
    if(preg_match('/(?:ПРИКАЗ|ПОЛОЖЕНИЕ|ПРОТОКОЛ)\s*(?:№|N|ОБ|О\s)/iu',$text)){return 'Образец документа';}
    return '';
}
function panelIsDocumentNode($node){
    return $node instanceof DOMElement && (($node->tagName==='section' && $node->getAttribute('data-nwd-document')==='1') || ($node->tagName==='blockquote' && panelLegacyDocumentTitle($node->textContent)!==''));
}
function panelInsideDocument($node){
    for($p=$node->parentNode;$p;$p=$p->parentNode){if(panelIsDocumentNode($p)){return true;}}
    return false;
}
function panelDocumentBodyNode(DOMElement $node){
    if($node->getAttribute('class')==='nwd-document'){
        $xpath=new DOMXPath($node->ownerDocument);
        $body=$xpath->query('./details/*[@data-nwd-document-body="1"]',$node);
        if($body && $body->length){return $body->item(0);}
    }
    return $node;
}
/** One identity algorithm for saved blocks, public rendering and the library.
 * Existing ordinal anchors and request indices are deliberately not changed. */
function panelDocumentNodes(DOMDocument $doc){
    $nodes=array();
    // Only inspect candidate blocks; traversing the live all-elements list
    // repeatedly is expensive in long instructions on older libxml builds.
    // XPath union preserves document order for stable legacy IDs.
    $xpath=new DOMXPath($doc);
    foreach($xpath->query('//section[@data-nwd-document="1"] | //blockquote') as $node){
        if(panelIsDocumentNode($node) && !panelInsideDocument($node)){$nodes[]=$node;}
    }
    return $nodes;
}
function panelDocumentIds(DOMDocument $doc){
    $nodes=panelDocumentNodes($doc);$reserved=array();$used=array();
    foreach($nodes as $node){
        $id=$node->getAttribute('data-nwd-id');
        if(preg_match('/^[a-f0-9]{32}$/D',$id)){$reserved[$id]=true;}
    }
    foreach($nodes as $node){
        $id=$node->getAttribute('data-nwd-id');
        if(!preg_match('/^[a-f0-9]{32}$/D',$id) || isset($used[$id])){
            $body=panelDocumentBodyNode($node);
            $text=trim(preg_replace('/\s+/u',' ',$body->textContent));
            $key=panelDocumentTitle($node)."\n".$text;
            $attempt=0;
            do {$id=substr(hash('sha256',$key."\n".$attempt++),0,32);}
            while(isset($used[$id]) || isset($reserved[$id]));
        }
        $used[$id]=true;
        $node->setAttribute('data-nwd-id',$id);
    }
    return $nodes;
}
function panelDocumentEditorHtml($html,$convertLegacy=false){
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
function panelCleanDocument(DOMElement $node,array &$images,$depth){
    $inside='';$body=panelDocumentBodyNode($node);
    foreach($body->childNodes as $child){$inside.=panelCleanNode($child,$images,$depth+1);}
    if(panelInsideDocument($node)){return $inside;}
    if(trim(html_entity_decode(strip_tags($inside),ENT_QUOTES,'UTF-8')," \t\r\n\xc2\xa0")==='' && strpos($inside,'<img ')===false){return '';}
    $title=mb_substr(trim($node->getAttribute('data-title')),0,160,'UTF-8');
    if($title===''){$title='Образец документа';}
    $stable=$node->getAttribute('data-nwd-id');
    $attr=preg_match('/^[a-f0-9]{32}$/D',$stable)?' data-nwd-id="'.$stable.'"':'';
    return '<section data-nwd-document="1"'.$attr.' data-title="'.panelHtml($title).'">'.$inside.'</section>';
}
function panelDocumentTitle(DOMElement $node){
    $title=$node->getAttribute('data-title') ?: panelLegacyDocumentTitle($node->textContent);
    return mb_substr(trim($title),0,160,'UTF-8') ?: 'Образец документа';
}
function panelDocumentViewMarkup($article,$document){
    return '<span class="nwd-document-view-count" data-document-view-count data-document-view-article="'.panelHtml($article).'" data-document-view-id="'.panelHtml($document).'" hidden><span class="nwd-document-view-eye" aria-hidden="true"></span><span data-document-view-number></span></span>';
}
function panelRenderDocuments($html,$copyAllowed=false,&$firstDocumentId=null){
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
