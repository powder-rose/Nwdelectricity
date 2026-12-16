<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('DIAFAN',true);define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
function publicCheck($ok,$why){if(!$ok){throw new RuntimeException($why);}}
try{
    $mode=$argv[1]??'';$html=file_get_contents($argv[2]??'');
    $doc=new DOMDocument('1.0','UTF-8');
    publicCheck($doc->loadHTML('<?xml encoding="UTF-8"?>'.$html,LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING),'HTML parse failed');
    $xp=new DOMXPath($doc);
    if($mode==='article'){
        $fragment=$argv[3]??'';publicCheck((bool)preg_match('/^doc-[a-f0-9]{32}$/D',$fragment),'Invalid test anchor');
        publicCheck($xp->query('//*[@id="'.$fragment.'"]/ancestor::section[@data-document-access="visitor"]')->length===1,'Article document anchor missing');
        publicCheck($xp->query('//*[@id="'.$fragment.'"]/ancestor::section//details[contains(@class,"nwd-document__details")]')->length===1,'Details missing');
        publicCheck(strpos($html,'data-document-copy hidden')!==false && strpos($html,'data-document-request')!==false,'Public document controls');
        echo "LIBRARY_PUBLIC_ARTICLE_OK\n";exit;
    }
    if($mode==='blog'){
        publicCheck($xp->query('//a[contains(@class,"nwd-library-entry") and @href="/biblioteka/"]')->length===1,'Blog library entry missing');
        echo "LIBRARY_PUBLIC_BLOG_OK\n";exit;
    }
    publicCheck($xp->query('//body[contains(@class,"nwd-library-page")]')->length===1,'Library route presentation not active');
    $heading=$xp->query('//h1');publicCheck($heading->length===1,'Not exactly one H1');
    $title=trim(preg_replace('/\s+/u',' ',$heading->item(0)->textContent));publicCheck($title===NwdDocumentLibrary::TITLE,'H1 mismatch');
    publicCheck($xp->query('//title')->item(0)->textContent===NwdDocumentLibrary::SEO_TITLE,'SEO title mismatch');
    publicCheck($xp->query('//meta[@name="description"]')->item(0)->getAttribute('content')===NwdDocumentLibrary::DESCRIPTION,'SEO description mismatch');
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
        echo $url."\n";
    }else{echo "LIBRARY_PUBLIC_FILTERED_OK\n";}
}catch(Throwable $e){fwrite(STDERR,'LIBRARY_PUBLIC_FAILED='.$e->getMessage()."\n");exit(1);}
