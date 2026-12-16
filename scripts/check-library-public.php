<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!defined('DIAFAN')){define('DIAFAN',true);}
if(!defined('ABSOLUTE_PATH')){define('ABSOLUTE_PATH',dirname(__DIR__).'/');}
require_once ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
function publicCheck($ok,$why){if(!$ok){throw new RuntimeException($why);}}
function nwdLibraryValidatePublicResponse($mode,$html,$fragment=''){
    publicCheck(in_array($mode,array('main','filtered','article','blog'),true),'Unknown public-check mode');
    publicCheck(is_string($html) && $html!=='','Empty response');
    $doc=new DOMDocument('1.0','UTF-8');
    publicCheck($doc->loadHTML('<?xml encoding="UTF-8"?>'.$html,LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING),'HTML parse failed');
    $xp=new DOMXPath($doc);
    if($mode==='article'){
        publicCheck((bool)preg_match('/^doc-[a-f0-9]{32}$/D',$fragment),'Invalid test anchor');
        publicCheck($xp->query('//*[@id="'.$fragment.'"]/ancestor::section[@data-document-access="visitor"]')->length===1,'Article document anchor missing');
        publicCheck($xp->query('//*[@id="'.$fragment.'"]/ancestor::section//details[contains(@class,"nwd-document__details")]')->length===1,'Details missing');
        publicCheck(strpos($html,'data-document-copy hidden')!==false && strpos($html,'data-document-request')!==false,'Public document controls');
        return 'LIBRARY_PUBLIC_ARTICLE_OK';
    }
    if($mode==='blog'){
        publicCheck($xp->query('//a[contains(@class,"nwd-library-entry") and @href="/biblioteka/"]')->length===1,'Blog library entry missing');
        return 'LIBRARY_PUBLIC_BLOG_OK';
    }
    // A noscript tracking pixel in the shared head may create an implicit
    // body in libxml's HTML4 parser, losing the real body's attributes.
    // Validate the single declared shell and parse its actual body tag
    // independently, while retaining every content check on the full HTML.
    publicCheck(!preg_match('/\[ERROR#\d+\]/',$html),'DIAFAN reported a page rendering error');
    publicCheck(!preg_match('~<\?(?:php\b|=)|<insert\b~i',$html),'Unexpanded PHP or CMS inserts');
    $markup=preg_replace('~<!--.*?-->|<(script|style|textarea|title)\b[^>]*>.*?</\1\s*>~is','',$html);
    foreach(array('html','head','body','main') as $tag){
        publicCheck(preg_match_all('/<'.$tag.'\b/i',$markup)===1,'Duplicated or missing page shell: '.$tag);
    }
    publicCheck(preg_match('~<body\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>~i',$markup,$bodyTag)===1,'Missing declared body');
    $bodyDoc=new DOMDocument('1.0','UTF-8');
    publicCheck($bodyDoc->loadHTML('<html><head><meta charset="utf-8"></head>'.$bodyTag[0].'</body></html>',LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING),'Declared body parse failed');
    $body=$bodyDoc->getElementsByTagName('body')->item(0);
    publicCheck($body && in_array('nwd-library-page',preg_split('/\s+/',trim($body->getAttribute('class'))),true),'Library route presentation not active');
    publicCheck(!$body->hasAttribute('style'),'Unexpected body inline style');
    $heading=$xp->query('//h1');publicCheck($heading->length===1,'Not exactly one H1');
    $title=trim(preg_replace('/\s+/u',' ',$heading->item(0)->textContent));publicCheck($title===NwdDocumentLibrary::TITLE,'H1 mismatch');
    $seoTitles=$xp->query('//title');publicCheck($seoTitles->length===1 && $seoTitles->item(0)->textContent===NwdDocumentLibrary::SEO_TITLE,'SEO title mismatch');
    $descriptions=$xp->query('//meta[@name="description"]');publicCheck($descriptions->length===1 && $descriptions->item(0)->getAttribute('content')===NwdDocumentLibrary::DESCRIPTION,'SEO description mismatch');
    $canonical=$xp->query('//link[@rel="canonical"]');publicCheck($canonical->length===1 && parse_url($canonical->item(0)->getAttribute('href'),PHP_URL_PATH)==='/biblioteka/','Canonical mismatch');
    $robots=$xp->query('//meta[@name="robots"]');publicCheck($robots->length===1,'Robots missing');
    $noindex=strpos(strtolower($robots->item(0)->getAttribute('content')),'noindex')!==false;
    publicCheck($mode==='filtered'?$noindex:!$noindex,'Wrong robots directive');
    publicCheck($xp->query('//a[contains(@class,"nwd-service-callback")]')->length===1,'Callback missing or duplicated');
    publicCheck($xp->query('//a[@href="/biblioteka/" and normalize-space(.)="Библиотека"]')->length>=2,'Navigation links missing');
    publicCheck($xp->query('//input[@name="q"]')->length===1 && $xp->query('//*[@id="nwd-library-results"]')->length===1,'Search or results missing');
    if($mode==='main'){
        $links=$xp->query('//a[@data-library-document]');
        publicCheck($links->length>0,'No published instructions found');
        $url=$links->item(0)->getAttribute('href');
        publicCheck((bool)preg_match('~^/articles/[a-z0-9-]+/#doc-[a-f0-9]{32}$~D',$url),'Unexpected document link');
        return $url;
    }
    return 'LIBRARY_PUBLIC_FILTERED_OK';
}
if(defined('NWD_LIBRARY_PUBLIC_TEST')){return;}
try{
    $mode=$argv[1]??'';$html=file_get_contents($argv[2]??'');
    echo nwdLibraryValidatePublicResponse($mode,$html,$argv[3]??'')."\n";
}catch(Throwable $e){fwrite(STDERR,'LIBRARY_PUBLIC_FAILED='.$e->getMessage()."\n");exit(1);}
