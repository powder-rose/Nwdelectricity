<?php
/** Native DIAFAN About render and form contract, without a live database or mail/CRM calls. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
define('DIAFAN', true);
define('_LANG', 1);
define('ABSOLUTE_PATH', dirname(__DIR__).'/');
require ABSOLUTE_PATH.'includes/diafan.php';
require ABSOLUTE_PATH.'includes/controller.php';
require ABSOLUTE_PATH.'includes/parser_theme.php';
require ABSOLUTE_PATH.'custom/energo/modules/feedback/about-form.php';

class Custom {
    public static function path($path) {
        return is_file(ABSOLUTE_PATH.'custom/energo/'.$path) ? 'custom/energo/'.$path : (is_file(ABSOLUTE_PATH.$path) ? $path : false);
    }
    public static function exists($path) { return (bool)self::path($path); }
    public static function inc($path) { require_once ABSOLUTE_PATH.self::path($path); }
}
class DB {
    public static function query_fetch_value($sql, ...$args) {
        if (strpos($sql, '{inserts_site_rel}') !== false) { return array(); }
        throw new RuntimeException('Unexpected insert override read');
    }
    public static function query_fetch_array($sql, ...$args) {
        if (strpos($sql, 'SELECT access, [name] FROM {site}') !== false && $args[0] === 27) {
            return array('access'=>'0', 'name'=>'Обратная связь');
        }
        throw new RuntimeException('Unexpected database read');
    }
}
class Model extends Diafan {
    public function get_params($config) {
        return array(
            array('id'=>109,'type'=>'text','name'=>'Ваше имя','text'=>'','required'=>true),
            array('id'=>110,'type'=>'phone','name'=>'Телефон','text'=>'','required'=>true),
            array('id'=>111,'type'=>'email','name'=>'Почта','text'=>'','required'=>true),
            array('id'=>112,'type'=>'textarea','name'=>'Сообщение','text'=>'','required'=>true)
        );
    }
    public function form_errors(&$result, $tag, $fields) {}
}
class NwdAboutTestTemplate {
    public function htmleditor($value) { return $value; }
    public function get($view, $module, $result, $template) {
        if ($view !== 'form' || $module !== 'feedback' || $template !== 'about') {
            throw new RuntimeException('Unexpected form view');
        }
        ob_start();
        require ABSOLUTE_PATH.'custom/energo/modules/feedback/views/feedback.view.form_about.php';
        return ob_get_clean();
    }
}
class NwdAboutTestRoute {
    public $path = 'o-nas/';
    public function link($id) { return $this->path; }
}
class NwdAboutTestContext {
    public $current_module = 'site';
    public $current_insert_tag;
    public $installed_modules = array('feedback');
    public $_tpl;
    public $_site;
    public $_route;
    public function configmodules(...$args) { return true; }
    public function attributes(&$attributes, ...$names) {
        foreach ($names as $name) { if (!isset($attributes[$name])) { $attributes[$name] = ''; } }
    }
}
$context = new NwdAboutTestContext;
$context->_tpl = new NwdAboutTestTemplate;
$context->_site = (object)array('id'=>999);
$context->_route = new NwdAboutTestRoute;
$parser = new Parser_theme($context);
$html = $parser->get_function_in_theme('<insert name="show_about_content" />');
$checks = 0;
function aboutCheck($ok, $label) {
    global $checks;
    if (!$ok) { throw new RuntimeException($label); }
    $checks++;
}
// Actual shell PHP blocks are evaluated exactly as DIAFAN evaluates them.
$method = new ReflectionMethod('Parser_theme', 'php_in_theme');
$method->setAccessible(true);
$source = file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/site_and_order.php');
$aboutShell = $method->invoke($parser, $source);
aboutCheck(strpos($aboutShell, 'page-about page-editorial') !== false && strpos($aboutShell, 'show_about_content') !== false, 'About is routed to native shell');
aboutCheck(strpos($aboutShell, 'id="15"') === false && strpos($aboutShell, 'id="9"') === false && strpos($aboutShell, 'template="clients"') === false, 'no duplicate sections');
$context->_route->path = 'another-page/';
$ordinaryShell = $method->invoke($parser, $source);
aboutCheck(strpos($ordinaryShell, 'page-about') === false && strpos($ordinaryShell, 'show_text') !== false && strpos($ordinaryShell, 'id="15"') !== false && strpos($ordinaryShell, 'id="9"') !== false && strpos($ordinaryShell, 'template="clients"') !== false, 'ordinary page unchanged');
aboutCheck(strpos($ordinaryShell, 'about-editorial.js') === false && strpos($aboutShell, 'about-editorial.js') !== false, 'script scoped');
$doc = new DOMDocument;
$prev = libxml_use_internal_errors(true);
$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
libxml_clear_errors();
libxml_use_internal_errors($prev);
$x = new DOMXPath($doc);
aboutCheck($x->query('//h1')->length === 1 && strpos($x->query('//h1')->item(0)->textContent, 'Спецэнергоразвитие') !== false, 'one approved H1');
aboutCheck($x->query('//section')->length === 12 && $x->query('//h2')->length === 10, 'approved editorial sections retained');
aboutCheck($x->query('//article[contains(@class,"nservice")]')->length === 4, 'four services');
aboutCheck($x->query('//img')->length === 6 && $x->query('//img[@fetchpriority="high"]')->length === 1 && $x->query('//img[@loading="lazy"]')->length === 5, 'six approved images and loading strategy');
foreach ($x->query('//img') as $img) {
    $file = ABSOLUTE_PATH.ltrim($img->getAttribute('src'), '/');
    aboutCheck(is_file($file) && $img->getAttribute('alt') !== '' && (int)$img->getAttribute('width') > 0 && (int)$img->getAttribute('height') > 0, 'local named image');
}
aboutCheck(strpos($html, 'Бойков Николай Александрович') !== false && strpos($html, 'Официальный сайт') === false && strpos($html, 'data-author') === false && strpos($html, 'PDF') === false, 'approved portrait and omitted controls');
aboutCheck($x->query('//header|//footer|//main|//script|//iframe')->length === 0, 'content only, no preview shell or demo JS');
aboutCheck($x->query('//a[starts-with(@href,"http")]')->length === 0, 'all page navigation local');
foreach ($x->query('//a[starts-with(@href,"#")]') as $link) {
    aboutCheck($x->query('//*[@id="'.substr($link->getAttribute('href'),1).'"]')->length === 1, 'anchor resolves');
}
aboutCheck($x->query('//form[@id="nwd-about-form" and @method="POST" and contains(@class,"ajax")]')->length === 1, 'native AJAX form');
foreach (array('module'=>'feedback', 'action'=>'add','site_id'=>'27','add_c'=>'4l') as $name=>$value) {
    aboutCheck($x->query('//input[@name="'.$name.'" and @value="'.$value.'"]')->length === 1, 'native field '.$name);
}
aboutCheck($x->query('//input[@name="p_name"]')->length === 1, 'native honeypot');
aboutCheck($x->query('//input[@name="nwd_consent" and @required and not(@checked)]')->length === 1, 'explicit consent');
aboutCheck((bool)preg_match('/^[a-f0-9]{32}$/D', $x->query('//input[@name="nwd_request_id"]')->item(0)->getAttribute('value')), 'request ID');
aboutCheck($x->query('//input[@name="p110" and @type="tel" and @required]')->length === 1 && $x->query('//textarea[@name="p112" and not(@required)]')->length === 1 && $x->query('//input[@name="p109" and not(@required)]|//input[@name="p111" and not(@required)]')->length === 2, 'native parameter IDs and approved required fields');
aboutCheck($x->query('//select[@name="nwd_about_service"]/option')->length === 6, 'all approved options');
$params = (new Model($context))->get_params(array());
$base = array('p110'=>'+7 900 000 00 00', 'p112'=>'Контрольный комментарий');
foreach (nwdAboutServices() as $key=>$label) {
    $post = $base + array('nwd_about_service'=>$key);
    aboutCheck(nwdAboutAppendService($params, $post, 27) && array_column($params, 'required') === array(false,true,false,false) && $post['p112'] === 'Интересующая услуга: '.$label."\n\n".$base['p112'], 'service saved in existing message '.$key);
}
$post = $base + array('nwd_about_service'=>'');
aboutCheck(nwdAboutAppendService($params, $post, 27) && $post['p112'] === $base['p112'], 'optional service');
foreach (array(array('bad',27), array(array('mounting'),27), array('mounting',166)) as $invalid) {
    $post = $base + array('nwd_about_service'=>$invalid[0]);
    aboutCheck(!nwdAboutAppendService($params, $post, $invalid[1]) && $post['p112'] === $base['p112'], 'invalid option or form rejected');
}
$post = $base + array('nwd_about_service'=>'mounting','nwd_service'=>'phase-neutral');
aboutCheck(!nwdAboutAppendService($params, $post, 27), 'no mixed modes');
$post = $base + array('nwd_about_service'=>'mounting','nwd_document_request'=>'1');
aboutCheck(!nwdAboutAppendService($params, $post, 27), 'no mixed document mode');
$post = array('nwd_about_service'=>'mounting', 'p110'=>'123', 'p112'=>'');
aboutCheck(!nwdAboutAppendService($params, $post, 27), 'invalid phone rejected');
$post = $base;
aboutCheck(nwdAboutAppendService($params, $post, 166) && $post === $base, 'other forms unchanged');
$post = array('nwd_about_service'=>'mounting','p110'=>array('bad'),'p112'=>'');
aboutCheck(!nwdAboutAppendService($params, $post, 27), 'array phone rejected before native validation');
$post = $base + array('nwd_about_service'=>'mounting','p111'=>array('bad'));
aboutCheck(!nwdAboutAppendService($params, $post, 27), 'array email rejected before native validation');
aboutCheck(nwdAboutFields(array_slice($params, 1)) === array(), 'missing native configuration fails closed');
if (in_array('--html', $argv, true)) { echo $html; } else { echo 'ABOUT_PAGE_OK='.$checks.PHP_EOL; }
