<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }
require_once __DIR__.'/encoding.php';
require_once __DIR__.'/documents.php';
// Keep the existing content entry point for API, CLI and legacy consumers.
require_once __DIR__.'/article_form.php';

function panelImageId($url) {
    return preg_match('~^/redaktsiya/image\.php\?id=([a-f0-9]{32})$~D', $url, $match) ? $match[1] : '';
}

function panelCleanNode(DOMNode $node, array &$images, $depth = 0) {
    if ($depth > 50) { panelFail('Слишком много вложенных элементов в тексте.'); }
    if ($node instanceof DOMText) { return panelHtml($node->nodeValue); }
    if (!($node instanceof DOMElement)) { return ''; }
    $tag = strtolower($node->tagName);
    if ($tag==='section' && $node->getAttribute('data-nwd-document')==='1') { return panelCleanDocument($node,$images,$depth); }
    if (in_array($tag,array('script','style','iframe','svg','object','template','form','math'),true)) { return ''; }
    if ($tag === 'h1') { $tag = 'h2'; }
    if ($tag === 'br' || $tag === 'hr') { return '<'.$tag.'>'; }
    if ($tag === 'img') {
        $id = panelImageId($node->getAttribute('src'));
        if (!$id) { return ''; }
        $images[$id] = true;
        return '<img src="/redaktsiya/image.php?id='.$id.'" alt="'.panelHtml($node->getAttribute('alt')).'" loading="lazy">';
    }
    $inside = '';
    foreach ($node->childNodes as $child) { $inside .= panelCleanNode($child,$images,$depth+1); }
    if (!in_array($tag, array('p','strong','b','em','i','s','code','pre','h2','h3','ul','ol','li','blockquote','a','table','thead','tbody','tfoot','tr','th','td'), true)) { return $inside; }
    $attrs = '';
    if ($tag === 'a') {
        $href = trim($node->getAttribute('href'));
        if (!preg_match('~^(?:https?://[^/]|mailto:|tel:|/(?!/)|#)~i',$href) || preg_match('~[\x00-\x20\x7f\\\\]~',$href)) { return $inside; }
        $attrs = ' href="'.panelHtml($href).'"';
        if ($node->getAttribute('target') === '_blank') { $attrs .= ' target="_blank" rel="noopener noreferrer"'; }
    }
    if ($tag === 'td' || $tag === 'th') {
        foreach (array('colspan','rowspan') as $attr) {
            $n=(int)$node->getAttribute($attr);
            if ($n>1 && $n<=50) { $attrs.=' '.$attr.'="'.$n.'"'; }
        }
    }
    if ($tag === 'ol' && ctype_digit($node->getAttribute('start'))) { $attrs.=' start="'.(int)$node->getAttribute('start').'"'; }
    $html='<'.$tag.$attrs.'>'.$inside.'</'.$tag.'>';
    return $tag==='table' ? '<div class="article-table-scroll">'.$html.'</div>' : $html;
}

function panelArticleHtml(array $form, $date, $copyAllowed=false) {
    $html='<article class="nwd-reading"><header class="nwd-reading-head">';
    $html.='<div class="nwd-reading-meta"><a href="/articles/">Статьи</a>';
    if ($form['category']!=='') { $html.='<span>'.panelHtml($form['category']).'</span>'; }
    if ($date) {
        $day=(new DateTimeImmutable('@'.(int)$date))->setTimezone(new DateTimeZone('Europe/Moscow'));
        $html.='<time datetime="'.$day->format('Y-m-d').'">'.$day->format('d.m.Y').'</time>';
    }
    $html.='</div><h1>'.panelHtml($form['title'] ?: 'Статья без названия').'</h1></header>';
    if ($form['image']) { $html.='<figure><img src="'.panelHtml($form['image']).'" alt="'.panelHtml($form['imageAlt']).'"></figure>'; }
    return $html.'<div class="nwd-prose">'.panelRenderDocuments($form['content'],$copyAllowed).'</div></article>';
}
