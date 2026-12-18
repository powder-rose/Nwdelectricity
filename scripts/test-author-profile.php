<?php
/** Offline checks through native DIAFAN shell evaluation and real profile rendering. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
define('DIAFAN',true);
define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require ABSOLUTE_PATH.'includes/diafan.php';
require ABSOLUTE_PATH.'includes/controller.php';
require ABSOLUTE_PATH.'includes/parser_theme.php';
require ABSOLUTE_PATH.'custom/energo/themes/editorial_pages.php';
require ABSOLUTE_PATH.'custom/energo/themes/author_blog.php';
require ABSOLUTE_PATH.'custom/energo/themes/author_profile.php';

class Custom {
    public static function path($path) {
        return is_file(ABSOLUTE_PATH.'custom/energo/'.$path) ? 'custom/energo/'.$path : $path;
    }
}
class AuthorProfileTestRoute {
    public $path='author/nikolay-boykov/';
    public function link($id) { return $this->path; }
}
class AuthorProfileTestContext {
    public $_site;
    public $_route;
    public function __construct() {
        $this->_route=new AuthorProfileTestRoute;
        $this->_site=(object)array('id'=>999,'rewrite'=>$this->_route->path);
    }
}
$checks=0;
function profileCheck($ok,$label) {
    global $checks;
    if (!$ok) { throw new RuntimeException($label); }
    $checks++;
}
$context=new AuthorProfileTestContext;
$parser=new Parser_theme($context);
$method=new ReflectionMethod('Parser_theme','php_in_theme');
$method->setAccessible(true);
$source=file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/site_and_order.php');
$shell=$method->invoke($parser,$source);
profileCheck(NwdEditorialPages::isAuthorProfile($context) && NwdEditorialPages::isEditorial($context),'profile route registered');
profileCheck(strpos($shell,'page-author-profile page-editorial')!==false,'profile scoped shell');
profileCheck(strpos($shell,'show_author_profile')!==false && strpos($shell,'show_about_content')===false,'profile dedicated insert');
profileCheck(strpos($shell,'show_breadcrumb')===false && strpos($shell,'class="home-callback"')!==false,'one breadcrumb and native callback');
profileCheck(strpos($shell,'about-editorial.js')===false && strpos($shell,'template="clients"')===false,'no duplicate or unrelated content');
$context->_route->path='o-nas/';
$context->_site->rewrite='o-nas/';
$shell=$method->invoke($parser,$source);
profileCheck(!NwdEditorialPages::isAuthorProfile($context) && strpos($shell,'show_about_content')!==false && strpos($shell,'show_author_profile')===false,'About route unchanged');
$context->_route->path='author/nikolay-boykov/extra/';
$context->_site->rewrite=$context->_route->path;
$shell=$method->invoke($parser,$source);
profileCheck(!NwdEditorialPages::isAuthorProfile($context) && strpos($shell,'show_author_profile')===false && strpos($shell,'show_text')!==false,'route is exact');

$items=array(
    array('title'=>'Проверка <script>','slug'=>'safe-article','category'=>'Электробезопасность','published_at'=>1734300000,
        'image'=>'/redaktsiya/image.php?id='.str_repeat('a',32),'intro'=>'<p>Проверка опубликованной статьи.</p>'),
    array('title'=>'Материал без обложки','slug'=>'no-image','category'=>'Практика','published_at'=>1734300000,
        'image'=>'javascript:alert(1)','intro'=>'<p>Текст без изображения.</p>')
);
ob_start(); nwdAuthorProfileRenderContent($items); $html=ob_get_clean();
profileCheck(strpos($html,'id="nwd-author-profile"')!==false,'profile root marker');
profileCheck(strpos($html,'/articles/safe-article/')!==false && strpos($html,'/articles/no-image/')!==false,'relative article destinations');
profileCheck(strpos($html,'&lt;script&gt;')!==false && strpos($html,'javascript:alert')===false,'escape titles and allowlist cover');
profileCheck(strpos($html,'article-fallback')!==false,'no-image fallback');
profileCheck(strpos($html,'data:image/')===false && strpos($html,'noindex')===false,'no embedded assets or prototype noindex');
$doc=new DOMDocument;
$previous=libxml_use_internal_errors(true);
try { $doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET); }
finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
$xpath=new DOMXPath($doc);
profileCheck($xpath->query('//h1')->length===1,'one H1');
profileCheck($xpath->query('//*[@id="career"]//ol/li')->length===7,'approved seven milestones');
profileCheck($xpath->query('//*[@id="publications"]//article')->length===4 && $xpath->query('//*[@id="publications"]//table')->length===0,'four journal cards, no table');
profileCheck($xpath->query('//*[@id="faq"]//details')->length===4,'four native FAQ controls');
profileCheck($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " metric ")]')->length===3,'only three indicators');
profileCheck($xpath->query('//*[@id="expertise"]//article')->length===6,'six approved specializations');
profileCheck($xpath->query('//*[@id="author-articles"]//article')->length===2,'current articles rendered');
foreach (array('author-profile-portrait.webp','author-profile-biography.webp') as $image) {
    $file=ABSOLUTE_PATH.'custom/energo/images/'.$image;
    $size=getimagesize($file);
    profileCheck($size && $size[0]===854 && $size[1]===1280 && $size['mime']==='image/webp','original portrait dimensions');
    profileCheck($xpath->query('//img[@src="/custom/energo/images/'.$image.'"]')->length===1,'portrait used once');
}
$ld=json_decode($xpath->query('//script[@type="application/ld+json"]')->item(0)->textContent,true,512,JSON_THROW_ON_ERROR);
profileCheck($ld['@type']==='ProfilePage' && $ld['mainEntity']['@type']==='Person' &&
    $ld['mainEntity']['@id']==='https://nwdelectricity.ru/author/nikolay-boykov/#person','canonical person schema');
ob_start(); nwdAuthorProfileRenderContent(array()); $empty=ob_get_clean();
profileCheck(strpos($empty,'article-empty')!==false && strpos($empty,'href="/articles/"')!==false,'empty journal keeps biography and blog link');
$source=file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/author_blog.php');
profileCheck(strpos($source,'$scope=panelArticleDocumentScope(time());')!==false && strpos($source,'ORDER BY a.published_at DESC,a.id LIMIT 6')!==false,'bounded public article scope');
$event=nwdComponentDiagnosticEvent('journal.profile_recent',null,new RuntimeException('fixture'));
profileCheck($event['event']==='operation.failure' && $event['component']==='journal' && $event['status']===null,'partial article failure diagnostics');
$head=file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/blocks/head.php');
profileCheck(strpos($head,"isAuthorProfile(\$this->diafan)) { \$editorialStyle = 'author-profile.css'; }")!==false,'profile stylesheet registered');
echo 'AUTHOR_PROFILE_PAGE_OK='.$checks.PHP_EOL;
