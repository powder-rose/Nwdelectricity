<?php
if(!defined('NWD_PANEL')){http_response_code(404);exit;}

require_once __DIR__.'/document_identity.php';

function panelDocumentEditorHtml($html,$convertLegacy=false,&$normalizedDocuments=null){
    $normalizedDocuments=false;
    if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return $html;}
    $doc=panelUtf8Document($html);$nodes=panelDocumentIds($doc);if(!$nodes){return $html;}
    $normalizedDocuments=true;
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
    return panelDocumentTreeHtml($doc);
}
function panelDocumentTreeHtml(DOMDocument $doc){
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
function panelDocumentViewMarkup($article,$document){
    return '<span class="nwd-document-view-count" data-document-view-count data-document-view-article="'.panelHtml($article).'" data-document-view-id="'.panelHtml($document).'" hidden><span class="nwd-document-view-eye" aria-hidden="true"></span><span data-document-view-number></span></span>';
}
function panelRenderDocuments($html,$copyAllowed=false,&$firstDocumentId=null){
    $firstDocumentId=null;
    if(strpos($html,'data-nwd-document')===false && stripos($html,'<blockquote')===false){return $html;}
    $doc=panelUtf8Document($html);
    if(!panelRenderDocumentsTree($doc,$copyAllowed,$firstDocumentId)){return $html;}
    return panelDocumentTreeHtml($doc);
}
/** Render the same cards in an already-normalized article tree.
 * Return false without changing the tree when there are no document nodes.
 * The string entry point above retains its original parsing/fallback contract. */
function panelRenderDocumentsTree(DOMDocument $doc,$copyAllowed=false,&$firstDocumentId=null){
    $firstDocumentId=null;
    $nodes=panelDocumentIds($doc);
    if(!$nodes){return false;}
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
    return true;
}
