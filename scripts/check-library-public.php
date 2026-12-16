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
        $anchors=$xp->query('//*[@id="'.$fragment.'"]');
        publicCheck($anchors->length===1,'Article document anchor missing or duplicated');
        $cards=$xp->query('ancestor::section[@data-document-access="visitor"]',$anchors->item(0));
        publicCheck($cards->length===1,'Article document access mismatch');
        $card=$cards->item(0);
        publicCheck($xp->query('.//details[contains(concat(" ",normalize-space(@class)," ")," nwd-document__details ")]',$card)->length===1,'Details missing');
        // Validate controls on the linked document itself, regardless of how
        // the HTML parser serializes boolean attributes or attribute order.
        $copies=$xp->query('.//button[@data-document-copy]',$card);
        $requests=$xp->query('.//a[@data-document-request]',$card);
        publicCheck($copies->length===1 && $copies->item(0)->hasAttribute('hidden') &&
            $requests->length===1 && !$requests->item(0)->hasAttribute('hidden'),'Public document controls');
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
    // The sort form deliberately carries a second, hidden q when searching.
    // Verify the visible search field and the sort state within their own
    // forms, not the number of inputs sharing a GET parameter on the page.
    $searchForms=$xp->query('//main//form[contains(concat(" ",normalize-space(@class)," ")," nwd-library-search ")]');
    publicCheck($searchForms->length===1,'Library search form missing or duplicated');
    $searchForm=$searchForms->item(0);
    publicCheck(strtolower($searchForm->getAttribute('method'))==='get' && $searchForm->getAttribute('action')==='/biblioteka/' && $searchForm->getAttribute('role')==='search','Invalid library search form');
    $searchInputs=$xp->query('.//input[@name="q"]',$searchForm);
    publicCheck($searchInputs->length===1 && $xp->query('//*[@id="nwd-library-q"]')->length===1,'Library search field missing or duplicated');
    $searchInput=$searchInputs->item(0);
    publicCheck($searchInput->getAttribute('id')==='nwd-library-q' && strtolower($searchInput->getAttribute('type'))==='search' && !$searchInput->hasAttribute('disabled') && !$searchInput->hasAttribute('hidden'),'Library search field is not usable');
    $results=$xp->query('//*[@id="nwd-library-results"]');
    publicCheck($results->length===1,'Library results missing or duplicated');
    $categories=$xp->query('.//aside//nav[@aria-label="Виды документов"]/a',$results->item(0));
    $categoryNames=array_values(array(''=>'Все документы')+NwdDocumentLibrary::TYPES);
    publicCheck($categories->length===count($categoryNames),'Document categories missing');
    foreach($categories as $i=>$link){
        $label=$xp->query('./span',$link);$count=$xp->query('./b',$link);
        publicCheck($label->length===1 && trim($label->item(0)->textContent)===$categoryNames[$i] && $count->length===1 && preg_match('/^\d+$/D',trim($count->item(0)->textContent)),'Invalid category entry');
    }
    $sortForms=$xp->query('.//form[contains(concat(" ",normalize-space(@class)," ")," nwd-library-sort ")]',$results->item(0));
    publicCheck($sortForms->length===1,'Library sort form missing or duplicated');
    $sortForm=$sortForms->item(0);
    publicCheck($xp->query('.//select[@name="sort" and @id="nwd-library-sort"]',$sortForm)->length===1,'Library sort control missing');
    if($mode==='filtered' && $fragment!==''){
        publicCheck(isset(NwdDocumentLibrary::TYPES[$fragment]),'Unknown expected category');
        $active=$xp->query('.//aside//nav[@aria-label="Виды документов"]/a[@aria-current="page"]',$results->item(0));
        publicCheck($active->length===1,'Selected category missing');
        parse_str((string)parse_url($active->item(0)->getAttribute('href'),PHP_URL_QUERY),$activeState);
        publicCheck(($activeState['type']??'')===$fragment,'Selected category mismatch');
        foreach(array($searchForm,$sortForm) as $form){
            $types=$xp->query('.//input[@name="type" and @type="hidden"]',$form);
            publicCheck($types->length===1 && $types->item(0)->getAttribute('value')===$fragment,'Category not retained by form');
        }
    }
    $sortQueries=$xp->query('.//input[@name="q"]',$sortForm);
    $query=$searchInput->getAttribute('value');
    if($query!==''){
        publicCheck($sortQueries->length===1 && strtolower($sortQueries->item(0)->getAttribute('type'))==='hidden' && !$sortQueries->item(0)->hasAttribute('disabled') && $sortQueries->item(0)->getAttribute('value')===$query,'Search query not retained by sorting');
    }else{
        publicCheck($sortQueries->length===0,'Unexpected sort search query');
    }
    if($mode==='main'){
        $links=$xp->query('//a[@data-library-document]');
        publicCheck($links->length>0,'No published documents found');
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
