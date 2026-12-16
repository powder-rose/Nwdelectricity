<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
function fail($reason) { fwrite(STDERR,"DOCUMENT_VIEWS_PUBLIC_FAILED=$reason\n");exit(1); }
function pageXPath($path) {
    $html=file_get_contents($path);
    if ($html===false) { fail('HTML unavailable'); }
    $doc=new DOMDocument;
    if (!@$doc->loadHTML('<?xml encoding="UTF-8"?>'.$html,LIBXML_NONET)) { fail('HTML parse'); }
    return new DOMXPath($doc);
}
function assets($x) {
    if (!$x->query('//script[starts-with(@src,"/redaktsiya/assets/document-views.js?v=")]')->length ||
        !$x->query('//link[starts-with(@href,"/redaktsiya/assets/document-views.css?v=")]')->length) { fail('View assets missing'); }
}
if ($argc!==4) { fail('arguments'); }
$x=pageXPath($argv[2]);
if ($argv[1]==='library') {
    assets($x);
    $links=$x->query('//a[@data-library-document]');
    if (!$links->length) { fail('No published instructions'); }
    foreach ($links as $link) {
        $markers=$x->query('.//*[@data-document-view-count and @hidden]',$link);
        if ($markers->length!==1) { fail('Catalog counter missing'); }
        $m=$markers->item(0);
        $href=$link->getAttribute('href');
        if (substr($href,-36)!=='doc-'.$m->getAttribute('data-document-view-id')) { fail('Catalog identity mismatch'); }
    }
    $link=$links->item(0);$m=$x->query('.//*[@data-document-view-count]',$link)->item(0);
    $article=$m->getAttribute('data-document-view-article');$document=$m->getAttribute('data-document-view-id');
    if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$article) || !preg_match('/^[a-f0-9]{32}$/D',$document)
        || !preg_match('~^/articles/[a-z0-9-]+/#doc-[a-f0-9]{32}$~D',$link->getAttribute('href'))) { fail('Invalid identity'); }
    file_put_contents($argv[3],json_encode(array('action'=>'counts','documents'=>array(array('article'=>$article,'document'=>$document)))));
    echo $link->getAttribute('href')."\n";
} elseif ($argv[1]==='article') {
    assets($x);
    $request=json_decode(file_get_contents($argv[3]),true);
    $pair=$request['documents'][0];
    $owners=$x->query('//*[@data-document-view-owner="'.$pair['article'].'"]');
    if ($owners->length!==1 || $x->query('.//details/summary/*[@data-document-view-count and @data-document-view-id="'.$pair['document'].'"]',$owners->item(0))->length!==1) { fail('Article counter missing'); }
    echo "DOCUMENT_VIEWS_PUBLIC_ARTICLE_OK\n";
} else { fail('Unknown mode'); }
