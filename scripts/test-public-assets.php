<?php
/** Offline checks for public font and script loading using the native DIAFAN parser/tag. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
define('DIAFAN', true);
define('ABSOLUTE_PATH', dirname(__DIR__).'/');
define('BASE_PATH', '/fixture/');
define('ADMIN_FOLDER', 'admin');
define('IS_MOBILE', false);
define('_LANG', 1);
require ABSOLUTE_PATH.'includes/diafan.php';
require ABSOLUTE_PATH.'includes/controller.php';
require ABSOLUTE_PATH.'includes/parser_theme.php';

class Custom {
	public static function path($path) {
		return is_file(ABSOLUTE_PATH.'custom/energo/'.$path) ? 'custom/energo/'.$path : $path;
	}
}
class File {
	public static function compress($path, $type) { return $path; }
}
class PublicAssetsRoute {
	public $path = '';
	public function link($id) { return $this->path; }
}
class PublicAssetsUser {
	public $useradmin = false;
	public $config = '';
	public function get_hash() { return 'fixture'; }
}
class PublicAssetsContext {
	public $_site;
	public $_route;
	public $_users;
	public $_languages;
	public $_visitors;
	public $installed_modules = array('visitors');
	public function __construct() {
		$this->_route = new PublicAssetsRoute;
		$this->_users = new PublicAssetsUser;
		$this->_languages = (object) array('all'=>array(array('id'=>1,'shortname'=>'ru')));
		$this->_visitors = new class { public function counter_is_enable() { return true; } };
		$this->_site = (object) array('id'=>1,'rewrite'=>'','deactivate'=>false,
			'js'=>'<script>window.fixtureModule=true;</script>',
			'js_view'=>array('js/main.js','js/main.js','https://example.invalid/fixture.js'),
			'js_code'=>array('<script>window.fixtureCode=true;</script>'),
			'css_view'=>array('css/jquery.fancybox.min.css'));
	}
	public function configmodules($name, $module = '') {
		if ($name === 'use_animation') { return true; }
		if ($name === 'yandex_js_counter') { return '<script>window.fixtureAnalytics=1;</script>'; }
		if ($name === 'google_js_counter') { return '<script>window.fixtureAnalytics=2;</script>'; }
		return false;
	}
}
class PublicAssetsParser extends Parser_theme {
	public function renderTag($path) {
		ob_start();
		try {
			$attributes = array();
			include ABSOLUTE_PATH.$path;
			return ob_get_contents();
		} finally { ob_end_clean(); }
	}
}
$checks = 0;
function assetsCheck($ok, $label) {
	global $checks;
	if (!$ok) { throw new RuntimeException($label); }
	$checks++;
}
$context = new PublicAssetsContext;
$parser = new PublicAssetsParser($context);
$method = new ReflectionMethod('Parser_theme', 'php_in_theme');
$method->setAccessible(true);
$source = file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/blocks/head.php');
foreach (array(
	array(1,'','home-editorial.css',true),
	array(42,'services/otvetstvennyy-za-elektrokhozyaystvo/','responsible-editorial.css',true),
	array(43,'biblioteka/','document-library.css',true),
	array(44,'articles/example/','author-blog.css',true),
	array(45,'another-page/','',false)
) as $page) {
	$context->_site->id = $page[0];
	$context->_site->rewrite = $context->_route->path = $page[1];
	$head = $method->invoke($parser, $source);
	assetsCheck(substr_count($head,'/fixture/custom/energo/css/public-fonts.css?v=') === 1,'one local shared fonts stylesheet');
	assetsCheck(strpos($head,'fonts.googleapis.com') === false && strpos($head,'fonts.gstatic.com') === false,'no external fonts request');
	assetsCheck((substr_count($head,'as="font" type="font/woff2" crossorigin') === 1) === $page[3],'preload only on pages using Inter');
	if ($page[3]) {
		assetsCheck(strpos($head,'href="/fixture/custom/energo/fonts/inter-public-latin-cyrillic.woff2"') !== false,'preload matches local CSS font URL');
		assetsCheck(strpos($head,$page[2]) !== false,'page-specific stylesheet preserved');
	}
	assetsCheck(strpos($head,'show_css') !== false && strpos($head,'traffic.js') !== false && strpos($head,'VK.Retargeting.Hit()') !== false,'CMS styles and analytics preserved');
}

$css = file_get_contents(ABSOLUTE_PATH.'custom/energo/css/public-fonts.css');
preg_match_all("~src:\\s*url\\(['\"]?\\.\\./fonts/([a-z0-9.-]+\\.woff2)['\"]?\\)~i",$css,$matches);
$files = array_unique($matches[1]);
assetsCheck(count($files) === 16,'full Inter, smaller Inter and 14 existing Google font subsets');
foreach ($files as $name) {
	$file = ABSOLUTE_PATH.'custom/energo/fonts/'.$name;
	assetsCheck(is_file($file) && file_get_contents($file,false,null,0,4) === 'wOF2','local WOFF2 asset '.$name);
}
assetsCheck(filesize(ABSOLUTE_PATH.'custom/energo/fonts/inter-public-latin-cyrillic.woff2') <
	filesize(ABSOLUTE_PATH.'custom/energo/fonts/inter-variable.woff2') * 0.65,'smaller Inter font budget');
foreach (array('home-editorial.css','editorial-pages.css','lead-forms.css') as $file) {
	$text = file_get_contents(ABSOLUTE_PATH.'custom/energo/css/'.$file);
	assetsCheck(strpos($text,'@font-face') === false && strpos($text,"'Nwd Inter'") !== false,'typography stays with shared declaration: '.$file);
}

$base = $parser->renderTag('themes/functions/show_js.php');
$local = $parser->renderTag(Custom::path('themes/functions/show_js.php'));
$restore = array(
	'src="/fixture/js/jquery-1.10.2.min.js"' => 'src="//ajax.googleapis.com/ajax/libs/jquery/1.10.2/jquery.min.js"',
	'src="/fixture/js/jquery-2.0.3.min.js"' => 'src="//ajax.googleapis.com/ajax/libs/jquery/2.0.3/jquery.min.js"',
	'src="/fixture/js/jquery-ui.min.js"' => 'src="//ajax.googleapis.com/ajax/libs/jqueryui/1.10.3/jquery-ui.min.js"'
);
foreach ($restore as $hosted => $remote) {
	assetsCheck(substr_count($local,$hosted) === 1 && strpos($local,$remote) === false,'one hosted library: '.$hosted);
}
assetsCheck($local !== $base && strtr($local,$restore) === $base,'entire native output unchanged apart from three script URLs');
assetsCheck(strpos($local,'timepicker.setDefaults') !== false && strpos($local,'datepicker.setDefaults') !== false &&
	strpos($local,'/fixture/js/timepicker.js') !== false && strpos($local,'/fixture/js/jquery.form.min.js') !== false,'locale, calendar and form dependencies stay loaded');
$context->_users->useradmin = true;
assetsCheck($parser->renderTag('themes/functions/show_js.php') === $parser->renderTag(Custom::path('themes/functions/show_js.php')),
	'admin mode uses unchanged native script output');
echo 'PUBLIC_ASSETS_OK='.$checks.PHP_EOL;
