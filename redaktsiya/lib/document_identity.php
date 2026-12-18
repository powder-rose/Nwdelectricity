<?php
if (!defined('NWD_PANEL')) {
	http_response_code(404);
	exit;
}

/** Shared document recognition and stable identity, without rendering or SQL. */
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
function panelDocumentTitle(DOMElement $node){
    $title=$node->getAttribute('data-title') ?: panelLegacyDocumentTitle($node->textContent);
    return mb_substr(trim($title),0,160,'UTF-8') ?: 'Образец документа';
}
