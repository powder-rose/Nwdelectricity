<?php
/** Exercises the actual DIAFAN parser/controller/model and the service view with isolated adapters. */
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
define('DIAFAN',true);define('_LANG',1);define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require_once __DIR__.'/tehotchet-html.php';
require ABSOLUTE_PATH.'includes/diafan.php';
require ABSOLUTE_PATH.'includes/controller.php';
require ABSOLUTE_PATH.'includes/parser_theme.php';
class Custom {
    public static function path($path) { return is_file(ABSOLUTE_PATH.'custom/energo/'.$path) ? 'custom/energo/'.$path : (is_file(ABSOLUTE_PATH.$path) ? $path : false); }
    public static function exists($path) { return (bool)self::path($path); }
    public static function inc($path) { require_once ABSOLUTE_PATH.self::path($path); }
}
class DB {
    public static $useful=false;
    public static function query_fetch_all($sql,...$args) {
        $paths=array_filter($args,function($path){return self::$useful || strpos($path,'articles/')!==0;});
        return array_map(function($path){return array('rewrite'=>$path);},array_values($paths));
    }
    public static function query_fetch_value($sql,...$args) {
        if (strpos($sql,'{inserts_site_rel}')!==false) { return array(); }
        throw new RuntimeException('Unexpected insert override read');
    }
    public static function query_fetch_array($sql,...$args) {
        if (strpos($sql,'SELECT access, [name] FROM {site}')!==false && $args[0]===27) { return array('access'=>'0','name'=>'Обратная связь'); }
        throw new RuntimeException('Unexpected database read in rendering test');
    }
}
class Model extends Diafan {
    public function get_params($config) {
        return array(array('id'=>109,'type'=>'text','name'=>'Ваше имя','text'=>''),array('id'=>110,'type'=>'phone','name'=>'Телефон','text'=>''),array('id'=>111,'type'=>'email','name'=>'Почта','text'=>''),array('id'=>112,'type'=>'textarea','name'=>'Сообщение','text'=>''));
    }
    public function form_errors(&$result,$tag,$fields) {}
}
class NwdRenderTemplate {
    public function htmleditor($value) { return $value; }
    public function get($view,$module,$result,$template) {
        if ($view!=='form' || $module!=='feedback' || !in_array($template,array('tehotchet','popup','single_line','registration_etl','illumination','industrial','cable_repair','grounding_passport','soil_resistivity','protection_operation','phasing_ru','occupational_safety','fire_safety','grounding_loop','touch_step_voltage','paper_insulated_cable','xlpe_cable','mobile_hv_lab','hv_testing','power_transformer','instrument_transformer','hv_fuse','oil_breaker','capacitor_testing','tubular_arrester','power_quality'),true)) { throw new RuntimeException('Unexpected native form view'); }
        if($template==='popup'){$result['error']='';foreach($result['rows'] as &$row){$row['required']=$row['required']??false;$result['error_p'.$row['id']]='';}unset($row);}
        ob_start();require ABSOLUTE_PATH.'custom/energo/modules/feedback/views/feedback.view.form_'.$template.'.php';return ob_get_clean();
    }
}
class NwdRenderContext {
    public $current_module='site';public $current_insert_tag;public $installed_modules=array('feedback');public $_tpl;public $_site;
    public function attributes(&$attributes,...$names) { foreach ($names as $name) { if (!isset($attributes[$name])) { $attributes[$name]=''; } } }
}
$context=new NwdRenderContext;$context->_tpl=new NwdRenderTemplate;$context->_site=(object)array('id'=>999);
$parser=new Parser_theme($context);
$html=$parser->get_function_in_theme('<insert name="show_tehotchet_content" />');
$doc=new DOMDocument;$prev=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);$x=new DOMXPath($doc);
$copy=require ABSOLUTE_PATH.'custom/energo/themes/tehotchet_content.php';$checks=0;
function tehotchetRenderCheck($ok,$label){global $checks;if(!$ok){throw new RuntimeException($label);}$checks++;}
tehotchetRenderCheck($x->query('//h1')->length===1 && nwdTehotchetHeadingText($x->query('//h1')->item(0))===$copy['name'],'one exact H1');
tehotchetRenderCheck($x->query('//section')->length===6 && $x->query('//h2')->length===5,'six ordered sections');
$order=array();foreach($x->query('//section') as $node){$order[]=$node->getAttribute('aria-labelledby');}
tehotchetRenderCheck($order===array('trp-title','trp-contents-title','trp-when-title','trp-process-title','trp-cost-title','trp-faq-title'),'brief section order');
tehotchetRenderCheck($x->query('//form[@data-fn-form]')->length===1,'native form expanded');
tehotchetRenderCheck($x->query('//input[@name="nwd_service" and @value="tehotchet"]')->length===1,'scoped native service');
tehotchetRenderCheck($x->query('//input[@name="p_name"]')->length===1,'one native trap');
tehotchetRenderCheck($x->query('//input[@type="tel" and @required]')->length===1 && $x->query('//input[@type="email" and not(@required)]')->length===1,'only phone required');
tehotchetRenderCheck($x->query('//input[@name="nwd_consent" and @required and not(@checked)]')->length===1,'unchecked consent');
tehotchetRenderCheck($x->query('//li')->length>=14 && $x->query('//details')->length===5,'all groups and FAQs');
tehotchetRenderCheck($x->query('//a[starts-with(@href,"http")]')->length===0,'internal publication links only');
tehotchetRenderCheck($x->query('//a[@href="#raschet-stoimosti"]')->length===1 && $x->query('//*[@id="raschet-stoimosti"]')->length===1,'hero anchor has one destination');
tehotchetRenderCheck($x->query('//p[@class="trp-included"]')->length===1 && $x->query('//p[@class="trp-cost__included"]')->length===1,'two commercial statements without a separate report price');
tehotchetRenderCheck($x->query('//img[@fetchpriority="high"]')->length===1,'hero image eager');
$schema=json_decode($x->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck(count($schema['@graph'][2]['itemListElement'])===4 && !isset($schema['@graph'][1]['offers']) && strpos($schema['@graph'][1]['description'],$copy['included'])!==false,'four crumbs and service without numeric price');
// Render the new service through the same real parser and native feedback view.
$singleContext=new NwdRenderContext;$singleContext->_tpl=new NwdRenderTemplate;$singleContext->_site=(object)array('id'=>999);
$singleParser=new Parser_theme($singleContext);
$singleHtml=$singleParser->get_function_in_theme('<insert name="show_single_line_content" />');
$singleDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$singleDoc->loadHTML('<?xml encoding="UTF-8">'.$singleHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$sx=new DOMXPath($singleDoc);
tehotchetRenderCheck($sx->query('//h1')->length===1 && nwdTehotchetHeadingText($sx->query('//h1')->item(0))==='Разработка однолинейной схемы электроснабжения','single-line H1');
tehotchetRenderCheck($sx->query('//section')->length===7 && $sx->query('//details')->length===9,'seven sections and nine FAQ items');
tehotchetRenderCheck($sx->query('//form[@data-fn-form]')->length===1 && $sx->query('//input[@name="nwd_service" and @value="single-line"]')->length===1,'new native form');
tehotchetRenderCheck($sx->query('//a[@href="#raschet-stoimosti" and @data-fn-price]')->length===3 && $sx->query('//*[@id="raschet-stoimosti"]')->length===1,'three anchors and one form destination');
tehotchetRenderCheck($sx->query('//img[@fetchpriority="high" and @width="1448" and @height="1086"]')->length===1,'local WebP eager');
$singleSchema=json_decode($sx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($singleSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===2000 && count($singleSchema['@graph'][2]['itemListElement'])===3,'minimum price and matching breadcrumbs');
$regContext=new NwdRenderContext;$regContext->_tpl=new NwdRenderTemplate;$regContext->_site=(object)array('id'=>999);
$regParser=new Parser_theme($regContext);
$regHtml=$regParser->get_function_in_theme('<insert name="show_registration_etl_content" />');
$regDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$regDoc->loadHTML('<?xml encoding="UTF-8">'.$regHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$rx=new DOMXPath($regDoc);
tehotchetRenderCheck($rx->query('//h1')->length===1 && nwdTehotchetHeadingText($rx->query('//h1')->item(0))==='Регистрация электролаборатории в Ростехнадзоре под ключ','registration H1');
tehotchetRenderCheck($rx->query('//section')->length===8 && $rx->query('//details')->length===12,'registration sections and FAQ');
tehotchetRenderCheck($rx->query('//form[@data-fn-form]')->length===1 && $rx->query('//select[@name="nwd_registration_task"]/option')->length===7,'native registration form and six tasks');
tehotchetRenderCheck($rx->query('//input[@name="nwd_service" and @value="registration-etl"]')->length===1 && $rx->query('//*[@id="raschet-stoimosti"]')->length===1,'native mode and anchor');
tehotchetRenderCheck($rx->query('//a[@data-fn-task]')->length===5,'task preselection links');
$regSchema=json_decode($rx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($regSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===30000,'registration minimum cost');
$illContext=new NwdRenderContext;$illContext->_tpl=new NwdRenderTemplate;$illContext->_site=(object)array('id'=>999);
$illParser=new Parser_theme($illContext);
$illHtml=$illParser->get_function_in_theme('<insert name="show_illumination_content" />');
$illDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$illDoc->loadHTML('<?xml encoding="UTF-8">'.$illHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$ix=new DOMXPath($illDoc);
tehotchetRenderCheck($ix->query('//h1')->length===1 && nwdTehotchetHeadingText($ix->query('//h1')->item(0))==='Замер освещённости помещений и рабочих мест','illumination H1');
tehotchetRenderCheck($ix->query('//section')->length===8 && $ix->query('//details')->length===13,'illumination sections, result table and FAQ');
tehotchetRenderCheck($ix->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $ix->query('//input[@name="nwd_service" and @value="illumination"]')->length===1,'native illumination form and bounded anchor');
$illSchema=json_decode($ix->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($illSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($illSchema['@graph'][2]['itemListElement'])===4,'illumination minimum price and breadcrumbs');
$indContext=new NwdRenderContext;$indContext->_tpl=new NwdRenderTemplate;$indContext->_site=(object)array('id'=>999);
$indParser=new Parser_theme($indContext);
$indHtml=$indParser->get_function_in_theme('<insert name="show_industrial_content" />');
$indDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$indDoc->loadHTML('<?xml encoding="UTF-8">'.$indHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$px=new DOMXPath($indDoc);
tehotchetRenderCheck($px->query('//h1')->length===1 && nwdTehotchetHeadingText($px->query('//h1')->item(0))==='Электроизмерения и испытания электрооборудования на промышленных предприятиях','industrial H1');
tehotchetRenderCheck($px->query('//section')->length===9 && $px->query('//*[@data-zone-detail]')->length===7 && $px->query('//*[@data-zone]')->length===7 && $px->query('//details')->length===20,'industrial sections zones and FAQ');
tehotchetRenderCheck($px->query('//tr[@data-category]')->length===12 && $px->query('//*[@data-filter]')->length===5,'equipment categories');
tehotchetRenderCheck($px->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $px->query('//input[@name="nwd_service" and @value="industrial"]')->length===1,'native industrial form and bounded anchor');
tehotchetRenderCheck($px->query('//a[@data-fancybox="industrial-certificate"]')->length===2,'two certificate pages');
$indSchema=json_decode($px->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($indSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===30000 && count($indSchema['@graph'][2]['itemListElement'])===4,'industrial minimum price and breadcrumbs');
$crContext=new NwdRenderContext;$crContext->_tpl=new NwdRenderTemplate;$crContext->_site=(object)array('id'=>999);
$crParser=new Parser_theme($crContext);
$crHtml=$crParser->get_function_in_theme('<insert name="show_cable_repair_content" />');
$crDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$crDoc->loadHTML('<?xml encoding="UTF-8">'.$crHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$cx=new DOMXPath($crDoc);
tehotchetRenderCheck($cx->query('//h1')->length===1 && nwdTehotchetHeadingText($cx->query('//h1')->item(0))==='Ремонт кабельных линий и монтаж кабельных муфт','cable repair H1');
tehotchetRenderCheck($cx->query('//section')->length===10 && $cx->query('//details[@data-fault]')->length===8 && $cx->query('//div[contains(@class,"cr-faq-list")]/details')->length===15,'cable sections faults and FAQ');
tehotchetRenderCheck($cx->query('//button[@data-type and @data-task-value]')->length===3 && $cx->query('//div[contains(@class,"cr-fault-network")]')->length===1,'interactive mufts and fault scheme');
tehotchetRenderCheck($cx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $cx->query('//input[@name="nwd_service" and @value="cable-repair"]')->length===1,'native cable repair form');
tehotchetRenderCheck($cx->query('//select[@name="nwd_cable_repair_task"]/option')->length===8 && $cx->query('//a[@data-fn-task]')->length===2,'seven work types and task preselection links');
tehotchetRenderCheck($cx->query('//img[@fetchpriority="high"]')->length===1 && $cx->query('//img[@loading="lazy"]')->length===1,'local WebP illustrations');
$crSchema=json_decode($cx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($crSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===30000 && count($crSchema['@graph'][2]['itemListElement'])===3,'cable repair minimum price and breadcrumbs');
$gpContext=new NwdRenderContext;$gpContext->_tpl=new NwdRenderTemplate;$gpContext->_site=(object)array('id'=>999);
$gpParser=new Parser_theme($gpContext);
$gpHtml=$gpParser->get_function_in_theme('<insert name="show_grounding_passport_content" />');
$gpDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$gpDoc->loadHTML('<?xml encoding="UTF-8">'.$gpHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$gx=new DOMXPath($gpDoc);
tehotchetRenderCheck($gx->query('//h1')->length===1 && nwdTehotchetHeadingText($gx->query('//h1')->item(0))==='Составление паспорта заземляющего устройства','grounding passport H1');
tehotchetRenderCheck($gx->query('//section')->length===8 && $gx->query('//tr[@data-zone]')->length===11 && $gx->query('//div[contains(@class,"gp-faq-list")]/details')->length===12,'grounding passport sections table and FAQ');
tehotchetRenderCheck($gx->query('//button[contains(@class,"gp-passport-select")]')->length===11 && $gx->query('//*[contains(@class,"gp-ground-map") and @data-active="building"]')->length===1,'interactive passport scheme');
tehotchetRenderCheck($gx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $gx->query('//input[@name="nwd_service" and @value="grounding-passport"]')->length===1,'native passport form');
tehotchetRenderCheck($gx->query('//form//*[@data-fn-field]')->length===4 && $gx->query('//a[@data-purpose]')->length===3,'four native fields and three purpose links');
tehotchetRenderCheck($gx->query('//img[@fetchpriority="high"]')->length===1 && $gx->query('//img[contains(@src,"/grounding-passport/")]')->length===2,'local WebP illustrations');
tehotchetRenderCheck($gx->query('//a[@data-fancybox="grounding-passport-certificate"]')->length===2 && $gx->query('//a[contains(@href,"svidetelstvo-elektrolaboratorii-specenergorazvitie-10198.pdf")]')->length===2,'existing two-page certificate and PDF');
$gpSchema=json_decode($gx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($gpSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($gpSchema['@graph'][2]['itemListElement'])===3,'grounding passport minimum price and breadcrumbs');
$srContext=new NwdRenderContext;$srContext->_tpl=new NwdRenderTemplate;$srContext->_site=(object)array('id'=>999);
$srParser=new Parser_theme($srContext);
$srHtml=$srParser->get_function_in_theme('<insert name="show_soil_resistivity_content" />');
$srDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$srDoc->loadHTML('<?xml encoding="UTF-8">'.$srHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$sx=new DOMXPath($srDoc);
tehotchetRenderCheck($sx->query('//h1')->length===1 && nwdTehotchetHeadingText($sx->query('//h1')->item(0))==='Измерение удельного сопротивления грунта','soil resistivity H1');
tehotchetRenderCheck($sx->query('//section')->length===7 && $sx->query('//table/tbody/tr')->length===4 && $sx->query('//div[contains(@class,"sr-faq-list")]/details')->length===11,'soil sections example and FAQ');
tehotchetRenderCheck($sx->query('//button[@data-point]')->length===2 && $sx->query('//button[@data-spacing]')->length===2 && $sx->query('//*[@data-method="far" and @hidden]')->length===1,'interactive site plan and Wenner spacing');
tehotchetRenderCheck($sx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $sx->query('//input[@name="nwd_service" and @value="soil-resistivity"]')->length===1,'native soil form');
tehotchetRenderCheck($sx->query('//form//*[@data-fn-field]')->length===4,'four native fields');
tehotchetRenderCheck($sx->query('//img[@fetchpriority="high"]')->length===1 && $sx->query('//img[contains(@src,"/soil-resistivity/")]')->length===1,'local WebP illustration');
tehotchetRenderCheck($sx->query('//a[@data-fancybox="soil-resistivity-certificate"]')->length===2 && $sx->query('//a[contains(@href,"svidetelstvo-elektrolaboratorii-specenergorazvitie-10198.pdf")]')->length===2,'existing two-page certificate and PDF');
$srSchema=json_decode($sx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($srSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($srSchema['@graph'][2]['itemListElement'])===4,'soil minimum price and breadcrumbs');
$poContext=new NwdRenderContext;$poContext->_tpl=new NwdRenderTemplate;$poContext->_site=(object)array('id'=>999);
$poParser=new Parser_theme($poContext);
$poHtml=$poParser->get_function_in_theme('<insert name="show_protection_operation_content" />');
$poDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$poDoc->loadHTML('<?xml encoding="UTF-8">'.$poHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$px=new DOMXPath($poDoc);
tehotchetRenderCheck($px->query('//h1')->length===1 && str_replace("\xC2\xA0",' ',$px->query('//h1')->item(0)->textContent)==='Проверка срабатывания защиты в электроустановках до 1 000 В','protection H1');
tehotchetRenderCheck($px->query('//h1//span[@class="po-voltage"]')->item(0)->textContent==="1\xC2\xA0000\xC2\xA0В",'voltage unit cannot be orphaned');
tehotchetRenderCheck($px->query('//section')->length===8 && $px->query('//div[contains(@class,"po-faq-list")]/details')->length===11,'protection sections and FAQ');
tehotchetRenderCheck($px->query('//*[@data-network-visual]')->length===3 && $px->query('//*[@data-network-visual and @hidden]')->length===2 && $px->query('//button[@data-network]')->length===6,'three system diagrams and controls');
tehotchetRenderCheck($px->query('//button[@data-check]')->length===8 && $px->query('//*[@data-check-node]')->length===6,'interactive check scope');
tehotchetRenderCheck($px->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $px->query('//input[@name="nwd_service" and @value="protection-operation"]')->length===1,'native protection form');
tehotchetRenderCheck($px->query('//form//*[@data-fn-field]')->length===4,'four native fields');
tehotchetRenderCheck($px->query('//img[@fetchpriority="high"]')->length===1 && $px->query('//img[contains(@src,"/protection-operation/")]')->length===1,'local WebP illustration');
tehotchetRenderCheck($px->query('//a[@data-fancybox="protection-operation-certificate"]')->length===2 && $px->query('//a[contains(@href,"svidetelstvo-elektrolaboratorii-specenergorazvitie-10198.pdf")]')->length===2,'existing two-page certificate and PDF');
$poSchema=json_decode($px->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($poSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($poSchema['@graph'][2]['itemListElement'])===4,'protection minimum price and breadcrumbs');
$ruContext=new NwdRenderContext;$ruContext->_tpl=new NwdRenderTemplate;$ruContext->_site=(object)array('id'=>999);
$ruParser=new Parser_theme($ruContext);
$ruHtml=$ruParser->get_function_in_theme('<insert name="show_phasing_ru_content" />');
$ruDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$ruDoc->loadHTML('<?xml encoding="UTF-8">'.$ruHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$rx=new DOMXPath($ruDoc);
tehotchetRenderCheck($rx->query('//h1')->length===1 && nwdTehotchetHeadingText($rx->query('//h1')->item(0))==='Проверка фазировки РУ и их присоединений','RU H1');
tehotchetRenderCheck($rx->query('//section')->length===9 && $rx->query('//div[@class="faq-list"]/details')->length===12,'RU sections and FAQ');
tehotchetRenderCheck($rx->query('//*[@id="scheme"]//*[@data-zone]')->length>=5 && $rx->query('//button[@data-zones]')->length===8,'RU interactive scope');
tehotchetRenderCheck($rx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $rx->query('//input[@name="nwd_service" and @value="phasing-ru"]')->length===1,'RU native form');
tehotchetRenderCheck($rx->query('//form//*[@data-fn-field]')->length===4 && $rx->query('//select[@name="nwd_ru_equipment"]/option')->length===9 && $rx->query('//select[@name="nwd_ru_voltage"]/option')->length===6,'RU native fields and choice lists');
tehotchetRenderCheck($rx->query('//img[@fetchpriority="high"]')->length===1 && $rx->query('//img[contains(@src,"/phasing-ru/")]')->length===1,'RU local WebP');
tehotchetRenderCheck($rx->query('//a[@data-fancybox="phasing-ru-certificate"]')->length===2 && $rx->query('//a[contains(@href,"svidetelstvo-elektrolaboratorii-specenergorazvitie-10198.pdf")]')->length===1,'RU actual certificate');
$ruSchema=json_decode($rx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($ruSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && strpos($ruSchema['@graph'][1]['offers']['name'],'до 1 кВ')!==false && count($ruSchema['@graph'][2]['itemListElement'])===4,'RU qualified offer and breadcrumbs');
$osContext=new NwdRenderContext;$osContext->_tpl=new NwdRenderTemplate;$osContext->_site=(object)array('id'=>999);
$osParser=new Parser_theme($osContext);
$osHtml=$osParser->get_function_in_theme('<insert name="show_occupational_safety_content" />');
$osDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$osDoc->loadHTML('<?xml encoding="UTF-8">'.$osHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$ox=new DOMXPath($osDoc);
tehotchetRenderCheck($ox->query('//h1')->length===1 && nwdTehotchetHeadingText($ox->query('//h1')->item(0))==='Разработка документации по охране труда для организаций','occupational safety H1');
tehotchetRenderCheck($ox->query('//section')->length===11 && $ox->query('//div[@class="faq-list"]/details')->length===14,'occupational safety sections and FAQ');
tehotchetRenderCheck($ox->query('//button[@data-group]')->length===4 && $ox->query('//*[@data-doc-group]')->length===4 && $ox->query('//article[@class="doc-row"]')->length===14,'occupational safety interactive groups');
tehotchetRenderCheck($ox->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $ox->query('//input[@name="nwd_service" and @value="occupational-safety"]')->length===1,'occupational safety native form');
tehotchetRenderCheck($ox->query('//form//*[@data-fn-field]')->length===4 && $ox->query('//select[@name="nwd_os_task"]/option')->length===8,'occupational safety native fields and tasks');
tehotchetRenderCheck($ox->query('//img[@fetchpriority="high"]')->length===1 && $ox->query('//img[@loading="lazy"]')->length===1 && $ox->query('//img[contains(@src,"/occupational-safety/")]')->length===2,'occupational safety local WebP');
tehotchetRenderCheck($ox->query('//*[contains(concat(" ",normalize-space(@class)," ")," sticky ")]')->length===2 && $ox->query('//a[@data-fn-task]')->length===7 && $ox->query('//*[@class="contractor-card"]')->length===2,'bounded panels, task CTA and aligned contractor cards');
$osSchema=json_decode($ox->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($osSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===4900 && $osSchema['@graph'][1]['areaServed']['name']==='Россия' && count($osSchema['@graph'][2]['itemListElement'])===3,'occupational safety qualified offer and breadcrumbs');
$fsContext=new NwdRenderContext;$fsContext->_tpl=new NwdRenderTemplate;$fsContext->_site=(object)array('id'=>999);
$fsParser=new Parser_theme($fsContext);
$fsHtml=$fsParser->get_function_in_theme('<insert name="show_fire_safety_content" />');
$fsDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$fsDoc->loadHTML('<?xml encoding="UTF-8">'.$fsHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$fx=new DOMXPath($fsDoc);
tehotchetRenderCheck($fx->query('//h1')->length===1 && nwdTehotchetHeadingText($fx->query('//h1')->item(0))==='Разработка документации по пожарной безопасности для организаций','fire safety H1');
tehotchetRenderCheck($fx->query('//section')->length===9 && $fx->query('//div[@class="faq-list"]/details')->length===12,'fire safety sections and FAQ');
tehotchetRenderCheck($fx->query('//button[@data-group]')->length===4 && $fx->query('//tbody[@data-doc-group]')->length===4 && $fx->query('//tbody[@data-doc-group]/tr[td]')->length===10,'fire safety interactive document table');
tehotchetRenderCheck($fx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $fx->query('//input[@name="nwd_service" and @value="fire-safety"]')->length===1,'fire safety native form');
tehotchetRenderCheck($fx->query('//form//*[@data-fn-field]')->length===4 && $fx->query('//form//select')->length===0,'fire safety native fields');
tehotchetRenderCheck($fx->query('//img[@fetchpriority="high"]')->length===1 && $fx->query('//img[@loading="lazy"]')->length===1 && $fx->query('//img[contains(@src,"/fire-safety/")]')->length===2,'fire safety local WebP');
tehotchetRenderCheck($fx->query('//*[contains(concat(" ",normalize-space(@class)," ")," sticky ")]')->length===2,'fire safety bounded panels');
$fsSchema=json_decode($fx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($fsSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===4900 && $fsSchema['@graph'][1]['areaServed']['name']==='Россия' && count($fsSchema['@graph'][2]['itemListElement'])===3 && count($fsSchema['@graph'][4]['mainEntity'])===12,'fire safety qualified offer, breadcrumbs and FAQ');
$glContext=new NwdRenderContext;$glContext->_tpl=new NwdRenderTemplate;$glContext->_site=(object)array('id'=>999);
$glParser=new Parser_theme($glContext);
$glHtml=$glParser->get_function_in_theme('<insert name="show_grounding_loop_content" />');
$glDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$glDoc->loadHTML('<?xml encoding="UTF-8">'.$glHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$gx=new DOMXPath($glDoc);
tehotchetRenderCheck($gx->query('//h1')->length===1 && nwdTehotchetHeadingText($gx->query('//h1')->item(0))==='Проверка контура заземления','grounding loop H1');
tehotchetRenderCheck($gx->query('//section')->length===9 && $gx->query('//div[@class="faq-list"]/details')->length===12,'grounding loop sections and FAQ');
tehotchetRenderCheck($gx->query('//button[@data-stage]')->length===8 && $gx->query('//tr[@data-stage-row]')->length===8 && $gx->query('//*[@data-zone]')->length===8,'grounding loop interactive scheme');
tehotchetRenderCheck($gx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $gx->query('//input[@name="nwd_service" and @value="grounding-loop"]')->length===1,'grounding loop native form');
tehotchetRenderCheck($gx->query('//form//*[@data-fn-field]')->length===4 && $gx->query('//form//input[@name="nwd_grounding_address" and @maxlength="250" and not(@required)]')->length===1,'grounding loop native fields and optional address');
tehotchetRenderCheck($gx->query('//img[@fetchpriority="high"]')->length===1 && $gx->query('//img[@loading="lazy"]')->length===1 && $gx->query('//img[contains(@src,"/grounding-loop/")]')->length===2,'grounding loop local WebP');
tehotchetRenderCheck($gx->query('//*[contains(concat(" ",normalize-space(@class)," ")," sticky ")]')->length===2 && $gx->query('//button[@data-document]')->length===2 && $gx->query('//dialog[@id="document-dialog"]')->length===1,'grounding loop bounded panels and previews');
$glSchema=json_decode($gx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($glSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($glSchema['@graph'][1]['areaServed'])===3 && count($glSchema['@graph'][2]['itemListElement'])===3 && count($glSchema['@graph'][4]['mainEntity'])===12,'grounding loop qualified offer, breadcrumbs and FAQ');
foreach (array('/services/proverka-soprotivleniya-zazemliteley/','/services/zamer-metallosvyazi/','/services/sostavlenie-pasporta-zazemlyayuschego-ustroystva/') as $href) {
    tehotchetRenderCheck($gx->query('//a[@href="'.$href.'"]')->length===1,'grounding loop related service link');
}
$tsvContext=new NwdRenderContext;$tsvContext->_tpl=new NwdRenderTemplate;$tsvContext->_site=(object)array('id'=>999);
$tsvParser=new Parser_theme($tsvContext);
$tsvHtml=$tsvParser->get_function_in_theme('<insert name="show_touch_step_voltage_content" />');
$tsvDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$tsvDoc->loadHTML('<?xml encoding="UTF-8">'.$tsvHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($tsvDoc);
tehotchetRenderCheck($tx->query('//h1')->length===1 && nwdTehotchetHeadingText($tx->query('//h1')->item(0))==='Измерение напряжения прикосновения и шага','touch and step voltage H1');
tehotchetRenderCheck($tx->query('//section')->length===9 && $tx->query('//div[@class="faq-list"]/details')->length===12,'touch and step voltage sections and FAQ');
tehotchetRenderCheck($tx->query('//button[@data-stage]')->length===7 && $tx->query('//tr[@data-stage-row]')->length===7 && $tx->query('//*[@data-zone]')->length===7,'touch and step voltage interactive scheme');
tehotchetRenderCheck($tx->query('//*[@id="raschet-stoimosti"]//form[@data-fn-form]')->length===1 && $tx->query('//input[@name="nwd_service" and @value="touch-step-voltage"]')->length===1,'touch and step voltage native form');
tehotchetRenderCheck($tx->query('//form//*[@data-fn-field]')->length===4 && $tx->query('//form//input[@name="nwd_touch_step_address" and @maxlength="250" and not(@required)]')->length===1,'touch and step voltage native fields and optional address');
tehotchetRenderCheck($tx->query('//img[@fetchpriority="high"]')->length===1 && $tx->query('//img[@loading="lazy"]')->length===3 && $tx->query('//img[contains(@src,"/touch-step-voltage/")]')->length===4,'touch and step voltage local WebP and SVG');
tehotchetRenderCheck($tx->query('//*[contains(concat(" ",normalize-space(@class)," ")," sticky ")]')->length===2 && $tx->query('//button[@data-document]')->length===2 && $tx->query('//dialog[@id="document-dialog"]')->length===1,'touch and step voltage bounded panels and previews');
$tsvSchema=json_decode($tx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($tsvSchema['@graph'][1]['offers']['priceSpecification']['minPrice']===9900 && count($tsvSchema['@graph'][1]['areaServed'])===3 && count($tsvSchema['@graph'][2]['itemListElement'])===3 && count($tsvSchema['@graph'][4]['mainEntity'])===12,'touch and step voltage qualified offer, breadcrumbs and FAQ');
foreach (array('/services/proverka-soprotivleniya-zazemliteley/','/services/zamer-metallosvyazi/','/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/') as $href) {
    tehotchetRenderCheck($tx->query('//a[@href="'.$href.'"]')->length===1,'touch and step voltage related service link');
}
tehotchetRenderCheck($tx->query('//table')->length===3 && $tx->query('//img[contains(@src,"shema-") and @width="560" and @height="320"]')->length===2,'voltage comparison tables and SVG dimensions');
tehotchetRenderCheck($tsvSchema['@graph'][5]['@type']==='ImageObject' && $tsvSchema['@graph'][6]['@type']==='ImageObject','voltage diagram image objects');
$etvContext=new NwdRenderContext;$etvContext->_tpl=new NwdRenderTemplate;$etvContext->_site=(object)array('id'=>999);
$etvParser=new Parser_theme($etvContext);
$etvHtml=$etvParser->get_function_in_theme('<insert name="show_emergency_touch_voltage_content" />');
$etvDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$etvDoc->loadHTML('<?xml encoding="UTF-8">'.$etvHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$ex=new DOMXPath($etvDoc);
tehotchetRenderCheck($ex->query('//h1')->length===1 && nwdTehotchetHeadingText($ex->query('//h1')->item(0))==='Напряжение прикосновения в аварийном режиме электроустановки','expert H1');
tehotchetRenderCheck($ex->query('//section')->length===9 && $ex->query('//div[@class="faq-list"]/details')->length===10 && $ex->query('//table')->length===3,'expert nine sections and content');
tehotchetRenderCheck($ex->query('//form')->length===0 && $ex->query('//a[@href="/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/#raschet-stoimosti"]')->length===1,'expert directs to existing main form');
tehotchetRenderCheck($ex->query('//*[@data-stage-select]')->length===4 && $ex->query('//figure[@data-zoom-src]')->length===2 && $ex->query('//button[@class="dialog-close"]')->length===1,'expert interactive drawings and close control');
tehotchetRenderCheck($ex->query('//*[@class="method-visual"]')->length===1 && $ex->query('//*[@class="limit-layout"]/aside')->length===1 && $ex->query('//*[@class="faq-side"]')->length===1,'expert bounded sticky panels');
$etvSchema=json_decode($ex->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
tehotchetRenderCheck($etvSchema['@graph'][1]['@type']==='TechArticle' && count($etvSchema['@graph'][3]['mainEntity'])===10 && strpos(json_encode($etvSchema),'"offers"')===false,'expert structured data without commercial offer');
$bpiContext=new NwdRenderContext;$bpiContext->_tpl=new NwdRenderTemplate;$bpiContext->_site=(object)array('id'=>999);
$bpiParser=new Parser_theme($bpiContext);
$bpiHtml=$bpiParser->get_function_in_theme('<insert name="show_paper_insulated_cable_content" />');
$bpiDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$bpiDoc->loadHTML('<?xml encoding="UTF-8">'.$bpiHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$bx=new DOMXPath($bpiDoc);
tehotchetRenderCheck($bx->query('//h1')->length===1 && $bx->query('//section')->length===10,'BPI ten sections and single H1');
tehotchetRenderCheck($bx->query('//div[@class="faq-list"]/details')->length===13,'BPI thirteen FAQ answers');
tehotchetRenderCheck($bx->query('//button[contains(@class,"legend-btn")]')->length===7 && $bx->query('//*[contains(@class,"diagram-sticky")]')->length===1,'BPI seven interactive layers and sticky drawing');
tehotchetRenderCheck($bx->query('//*[contains(@class,"form-sticky")]')->length===1 && $bx->query('//form[@data-fn-form]')->length===1,'BPI sticky native form');
tehotchetRenderCheck($bx->query('//*[@data-fn-field]')->length===4 && $bx->query('//*[@name="nwd_bpi_mark" or @name="nwd_bpi_voltage" or @name="nwd_bpi_purpose"]')->length===3,'BPI native and optional fields');
tehotchetRenderCheck($bx->query('//*[contains(concat(" ",normalize-space(@class)," ")," doc-entry ")]')->length===4 && $bx->query('//*[contains(concat(" ",normalize-space(@class)," ")," doc-main ")]')->length===1,'BPI emphasized report and four protocols');
$xlpeContext=new NwdRenderContext;$xlpeContext->_tpl=new NwdRenderTemplate;$xlpeContext->_site=(object)array('id'=>999);
$xlpeParser=new Parser_theme($xlpeContext);
$xlpeHtml=$xlpeParser->get_function_in_theme('<insert name="show_xlpe_cable_content" />');
$xlpeDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$xlpeDoc->loadHTML('<?xml encoding="UTF-8">'.$xlpeHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$xx=new DOMXPath($xlpeDoc);
tehotchetRenderCheck($xx->query('//h1')->length===1 && $xx->query('//div[@class="xlpe-content"]/section')->length===12,'XLPE twelve sections and single H1');
tehotchetRenderCheck($xx->query('//div[@class="faq-list"]/details')->length===15,'XLPE fifteen FAQ answers');
tehotchetRenderCheck($xx->query('//button[contains(@class,"legend-btn")]')->length===7 && $xx->query('//*[contains(@class,"diagram-sticky")]')->length===1,'XLPE seven interactive layers and sticky drawing');
$xlpeForms=$xx->query('//form[@data-fn-form]');
$xlpeSticky=$xx->query('//*[@id="raschet-stoimosti"]//*[contains(concat(" ",normalize-space(@class)," ")," form-sticky ")]');
tehotchetRenderCheck($xlpeSticky->length===1 && $xlpeForms->length===1
    && $xx->query('.//form[@data-fn-form]/input[@name="nwd_service" and @value="xlpe-cable"]',$xlpeSticky->item(0))->length===1
    && $xx->query('//insert[@module="feedback"]')->length===0,'XLPE sticky native form expanded by DIAFAN');
$xlpeForm=$xlpeForms->item(0);
tehotchetRenderCheck($xx->query('.//*[@data-fn-field]',$xlpeForm)->length===4
    && $xx->query('.//input[@name="nwd_xlpe_mark" and @maxlength="120" and not(@required)]',$xlpeForm)->length===1
    && $xx->query('.//select[@name="nwd_xlpe_voltage" and not(@required)]',$xlpeForm)->length===1
    && $xx->query('.//select[@name="nwd_xlpe_purpose" and not(@required)]',$xlpeForm)->length===1,'XLPE native and optional fields');
$xlpeDocuments=array();
foreach($xx->query('//*[@id="report"]//*[contains(concat(" ",normalize-space(@class)," ")," doc-entry ")]//h4') as $node) {
    $xlpeDocuments[]=nwdTehotchetHeadingText($node);
}
tehotchetRenderCheck($xlpeDocuments===array(
    'Протокол проверки целостности и фазировки жил',
    'Протокол измерения сопротивления изоляции',
    'Протокол испытания основной изоляции',
    'Протокол испытания наружной оболочки',
    'Ведомость выявленных дефектов'
) && $xx->query('//*[@id="report"]//*[contains(concat(" ",normalize-space(@class)," ")," doc-main ")]')->length===1,'XLPE emphasized report, four protocols and defect list');
$footerSource=file_get_contents(ABSOLUTE_PATH.'custom/energo/themes/blocks/footer.php');
preg_match_all('~<\?php(.*?)\?>~s',$footerSource,$footerFragments);
foreach($footerFragments[1] as $index=>$fragment){
    token_get_all('<?php '.$fragment,TOKEN_PARSE);
}
tehotchetRenderCheck(count($footerFragments[1])>0,'footer parser fragments');

$hvContext=new NwdRenderContext;$hvContext->_tpl=new NwdRenderTemplate;$hvContext->_site=(object)array('id'=>999);
$hvParser=new Parser_theme($hvContext);
$hvHtml=$hvParser->get_function_in_theme('<insert name="show_mobile_hv_lab_content" />');
$hvDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);
$hvDoc->loadHTML('<?xml encoding="UTF-8">'.$hvHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$hx=new DOMXPath($hvDoc);
tehotchetRenderCheck($hx->query('//h1')->length===1 && $hx->query('//div[@class="mobile-hv-content"]/section')->length===10,'HV ten sections and single H1');
tehotchetRenderCheck($hx->query('//form[@data-fn-form]')->length===1 && $hx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="mobile-hv-lab"]')->length===1,'HV real native feedback');
tehotchetRenderCheck($hx->query('//input[@name="nwd_hv_location" and not(@required)]')->length===1 && $hx->query('//select[@name="nwd_hv_object"]')->length===1 && $hx->query('//select[@name="nwd_hv_voltage"]')->length===1,'HV optional location, object and voltage');

$hvtestContext=new NwdRenderContext;$hvtestContext->_tpl=new NwdRenderTemplate;$hvtestContext->_site=(object)array('id'=>999);
$hvtestParser=new Parser_theme($hvtestContext);
$hvtestHtml=$hvtestParser->get_function_in_theme('<insert name="show_hv_testing_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$hvtestHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="hv-testing-content"]/section')->length===13,'HV testing thirteen sections and single H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="hv-testing"]')->length===1,'HV testing native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_hvtest_") and not(@required)]')->length===3,'HV testing optional selects');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===11 && $tx->query('//*[@role="tab"]')->length===11,'HV testing complete scope selector');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===14,'HV testing full FAQ');

$ptrContext=new NwdRenderContext;$ptrContext->_tpl=new NwdRenderTemplate;$ptrContext->_site=(object)array('id'=>999);
$ptrParser=new Parser_theme($ptrContext);
$ptrHtml=$ptrParser->get_function_in_theme('<insert name="show_power_transformer_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$ptrHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="power-transformer-content"]/section')->length===13,'Transformer thirteen sections and single H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="power-transformer"]')->length===1,'Transformer native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ptr_") and not(@required)]')->length===3,'Transformer optional selects');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===12 && $tx->query('//*[@role="tab"]')->length===12,'Transformer complete scope selector');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===16,'Transformer full FAQ');

tehotchetRenderCheck($tx->query('//*[@data-layer-select]')->length===5,'Transformer five diagram layers');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-dialog"]')->length===1,'Transformer diagram modal');
tehotchetRenderCheck($tx->query('//div[@class="transformer-grid"]/article')->length===4,'Transformer single gallery');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ptr_")]/option')->length===21,'Transformer exact optional option counts');


$itContext=new NwdRenderContext;$itContext->_tpl=new NwdRenderTemplate;$itContext->_site=(object)array('id'=>999);
$itParser=new Parser_theme($itContext);
$itHtml=$itParser->get_function_in_theme('<insert name="show_instrument_transformer_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$itHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="instrument-transformer-content"]//section')->length===12,'Instrument transformer twelve sections and one H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="instrument-transformer"]')->length===1,'Instrument transformer native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_it_") and not(@required)]')->length===2 && $tx->query('//input[@name="nwd_it_quantity" and @type="number" and not(@required)]')->length===1,'Instrument transformer optional details');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_it_")]/option')->length===11,'Instrument transformer exact options');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===2 && $tx->query('//*[@role="tab"]')->length===2 && $tx->query('//*[@data-part]')->length===10,'Two annotated technical drawings');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===12 && $tx->query('//table')->length===4,'Instrument transformer full FAQ and four meaningful tables');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-modal"]')->length===1 && $tx->query('//img[starts-with(@src,"/custom/energo/images/instrument-transformer/")]')->length===4,'Instrument transformer modal and approved images');
tehotchetRenderCheck($tx->query('//a[@data-it-related]')->length===2 && $tx->query('//a[@data-fn-price]')->length===2,'Instrument transformer native calculation and related links');


$hvfContext=new NwdRenderContext;$hvfContext->_tpl=new NwdRenderTemplate;$hvfContext->_site=(object)array('id'=>999);
$hvfParser=new Parser_theme($hvfContext);
$hvfHtml=$hvfParser->get_function_in_theme('<insert name="show_hv_fuse_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$hvfHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="hv-fuse-content"]//section')->length===9,'HV fuse nine sections and one H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="hv-fuse"]')->length===1,'HV fuse native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_hvf_") and not(@required)]')->length===2 && $tx->query('//input[@name="nwd_hvf_quantity" and @type="number" and not(@required)]')->length===1 && $tx->query('//input[@name="nwd_hvf_equipment" and @type="text" and not(@required)]')->length===1,'HV fuse optional details');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_hvf_")]/option')->length===10,'HV fuse exact options');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===2 && $tx->query('//*[@role="tab"]')->length===2 && $tx->query('//*[@data-part]')->length===9,'Two annotated technical drawings');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===8 && $tx->query('//table')->length===3,'HV fuse full FAQ and three tables');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-modal"]')->length===1 && $tx->query('//img[starts-with(@src,"/custom/energo/images/hv-fuse/")]')->length===3,'HV fuse modal and approved images');
tehotchetRenderCheck($tx->query('//a[@data-hvf-related]')->length===1 && $tx->query('//a[@data-fn-price]')->length===2,'HV fuse native calculation and related links');


$ocbContext=new NwdRenderContext;$ocbContext->_tpl=new NwdRenderTemplate;$ocbContext->_site=(object)array('id'=>999);
$ocbParser=new Parser_theme($ocbContext);
$ocbHtml=$ocbParser->get_function_in_theme('<insert name="show_oil_breaker_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$ocbHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="oil-breaker-content"]//section')->length===11,'Oil breaker eleven sections and one H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="oil-breaker"]')->length===1,'Oil breaker native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ocb_") and not(@required)]')->length===3 && $tx->query('//input[@name="nwd_ocb_quantity" and @type="number" and not(@required)]')->length===1 && $tx->query('//input[@name="nwd_ocb_model" and @type="text" and not(@required)]')->length===1,'Oil breaker optional details');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ocb_")]/option')->length===19,'Oil breaker exact options');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===2 && $tx->query('//*[@role="tab"]')->length===2 && $tx->query('//*[@data-part]')->length===10,'Two annotated technical drawings');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===12 && $tx->query('//table')->length===3,'Oil breaker full FAQ and three tables');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-modal"]')->length===1 && $tx->query('//img[starts-with(@src,"/custom/energo/images/oil-breaker/")]')->length===5,'Oil breaker modal and approved images');
tehotchetRenderCheck($tx->query('//a[@data-ocb-related]')->length===1 && $tx->query('//a[@data-fn-price]')->length===3,'Oil breaker native calculation and related links');


$capContext=new NwdRenderContext;$capContext->_tpl=new NwdRenderTemplate;$capContext->_site=(object)array('id'=>999);
$capParser=new Parser_theme($capContext);
$capHtml=$capParser->get_function_in_theme('<insert name="show_capacitor_testing_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$capHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="capacitor-testing-content"]//section')->length===11,'Capacitor testing eleven sections and one H1');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="capacitor-testing"]')->length===1,'Capacitor testing native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_cap_") and not(@required)]')->length===2 && $tx->query('//input[starts-with(@name,"nwd_cap_") and @type="number" and not(@required)]')->length===2 && $tx->query('//input[@name="nwd_cap_power" and @type="text" and @inputmode="decimal" and not(@required)]')->length===1,'Capacitor testing optional details');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_cap_")]/option')->length===13,'Capacitor testing exact options');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===2 && $tx->query('//*[@role="tab"]')->length===2 && $tx->query('//*[@data-part]')->length===11,'Two annotated technical drawings');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===12 && $tx->query('//table')->length===5,'Five tables and full FAQ');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-modal"]')->length===1 && $tx->query('//img[starts-with(@src,"/custom/energo/images/capacitor-testing/")]')->length===4,'Capacitor testing modal and approved images');
tehotchetRenderCheck($tx->query('//a[@data-cap-related]')->length===2 && $tx->query('//a[@data-fn-price]')->length===2,'Capacitor testing native calculation and related links');
tehotchetRenderCheck($tx->query('//*[@class="cap-checks-group"]')->length===3 && $tx->query('//*[@class="results-spread"]/table')->length===1,'Approved revision group and full-width results');
tehotchetRenderCheck($tx->query('//*[@id="sostav-ispytaniy"]/div/table[@class="test-program"]/tbody')->length===3 && $tx->query('//*[@id="sostav-ispytaniy"]//tr[@class="test-program__item"]')->length===11,'Capacitor testing three program groups preserve all eleven tests');
tehotchetRenderCheck($tx->query('//*[@id="sostav-ispytaniy"]//article[@class="measurement-panel"]')->length===4 && $tx->query('//*[@id="sostav-ispytaniy"]//span[@class="measurement-mark"]')->length===4,'Capacitor testing four technical measurement panels');


$taContext=new NwdRenderContext;$taContext->_tpl=new NwdRenderTemplate;$taContext->_site=(object)array('id'=>999);
$taParser=new Parser_theme($taContext);
$taHtml=$taParser->get_function_in_theme('<insert name="show_tubular_arrester_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$taHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$tx=new DOMXPath($dt);
tehotchetRenderCheck($tx->query('//h1')->length===1 && $tx->query('//div[@class="tubular-arrester-content"]//section')->length===9,'Tubular arrester full section and H1 inventory');
tehotchetRenderCheck($tx->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="tubular-arrester"]')->length===1,'Tubular arrester native form');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ta_") and not(@required)]')->length===2 && $tx->query('//input[starts-with(@name,"nwd_ta_") and not(@required)]')->length===3,'Tubular arrester optional details');
tehotchetRenderCheck($tx->query('//select[starts-with(@name,"nwd_ta_")]/option')->length===11,'Tubular arrester exact options');
tehotchetRenderCheck($tx->query('//*[@role="tabpanel"]')->length===2 && $tx->query('//*[@role="tab"]')->length===2 && $tx->query('//*[@data-part]')->length===10,'Two annotated technical drawings');
tehotchetRenderCheck($tx->query('//*[@id="faq"]//details')->length===10 && $tx->query('//table')->length===2,'Two tables and full FAQ');
tehotchetRenderCheck($tx->query('//dialog[@class="diagram-modal"]')->length===1 && $tx->query('//img[starts-with(@src,"/custom/energo/images/tubular-arrester/")]')->length===2,'Tubular arrester modal and approved images');
tehotchetRenderCheck($tx->query('//a[@data-ta-related]')->length===1 && $tx->query('//a[@data-fn-price and @href="#tehnicheskoe-zadanie"]')->length===3,'Native technical request and related link');
tehotchetRenderCheck($tx->query('//*[@class="overview-grid"]/article')->length===2 && $tx->query('//*[@class="series-text"]/strong')->length===2 && $tx->query('//*[@id="sostav-proverki"]')->length===1,'Approved editorial layout and anchor');
$taSchema=json_decode($tx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
$types=array_column($taSchema['@graph'],'@type');
tehotchetRenderCheck(in_array('WebPage',$types,true) && in_array('FAQPage',$types,true) && in_array('ImageObject',$types,true) && !array_intersect($types,array('Service','Offer','Product')),'Technical assessment without commercial structured data');

tehotchetRenderCheck(
    $tx->query('//*[@class="revision-date"]')->length===0 &&
    strpos($taHtml,'Материал актуализирован:')===false,
    'Tubular arrester public revision label removed'
);
$taWebPages=array_values(array_filter($taSchema['@graph'],function($node){return ($node['@type']??'')==='WebPage';}));
$taCopy=require ABSOLUTE_PATH.'custom/energo/themes/tubular_arrester_content.php';
tehotchetRenderCheck(count($taWebPages)===1 && ($taWebPages[0]['dateModified']??'')===$taCopy['updated'],'Tubular arrester structured revision date preserved');


// Exercise the shared callback through DIAFAN's actual PHP fragment evaluator,
// not by including the template as a single native PHP file.
$callbackTemplate=file_get_contents(ABSOLUTE_PATH.Custom::path('themes/blocks/callback.php'));
foreach (array('services/ispytanie-trubchatykh-razryadnikov'=>true,'services/ispytanie-kondensatorov'=>false,'contacts'=>false) as $callbackRoute=>$technicalRequest) {
    $taContext->_site->rewrite=$callbackRoute;
    $callbackHtml=$taParser->get_function_in_theme($callbackTemplate,true);
    tehotchetRenderCheck(
        substr_count($callbackHtml,'<a ')===1 &&
        (strpos($callbackHtml,'href="#tehnicheskoe-zadanie"')!==false)===$technicalRequest &&
        (strpos($callbackHtml,'href="#modal"')!==false)===!$technicalRequest &&
        strpos($callbackHtml,'service-callback.css')!==false,
        'DIAFAN shared callback route '.$callbackRoute
    );
}


$pqContext=new NwdRenderContext;$pqContext->_tpl=new NwdRenderTemplate;$pqContext->_site=(object)array('id'=>999,'rewrite'=>'services/izmerenie-pokazateley-kachestva-elektroenergii-pke');
$pqParser=new Parser_theme($pqContext);
$pqHtml=$pqParser->get_function_in_theme('<insert name="show_power_quality_content" />');
$dt=new DOMDocument;$prev=libxml_use_internal_errors(true);
$dt->loadHTML('<?xml encoding="UTF-8">'.$pqHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$px=new DOMXPath($dt);
tehotchetRenderCheck($px->query('//h1')->length===1 && $px->query('//h2')->length===10 && $px->query('//div[@class="power-quality-content"]//section')->length===10,'Power quality full 11-block heading inventory');
tehotchetRenderCheck($px->query('//form[@data-fn-form]/input[@name="nwd_service" and @value="power-quality"]')->length===1,'Power quality native form');
tehotchetRenderCheck($px->query('//select[starts-with(@name,"nwd_pq_") and not(@required)]')->length===3 && $px->query('//select[starts-with(@name,"nwd_pq_")]/option')->length===25,'Power quality optional fields and options');
tehotchetRenderCheck($px->query('//*[@data-phase-line]')->length===3 && $px->query('//*[@data-event]')->length===3 && $px->query('//dialog[@class="chart-modal"]')->length===1,'Interactive three-phase chart and zoom');
tehotchetRenderCheck($px->query('//*[@id="faq"]//details')->length===14 && $px->query('//table')->length===4,'Prescribed tables and full FAQ');
tehotchetRenderCheck($px->query('//img[starts-with(@src,"/custom/energo/images/power-quality/")]')->length===2,'Approved illustrations');
tehotchetRenderCheck(strpos($pqHtml,'Иллюстрация измерительного оборудования')===false && $px->query('//figure[@class="monitor-photo"]/figcaption')->length===0 && $px->query('//figure[@class="hero-media"]/figcaption[contains(.,"Москва и Московская область")]')->length===1 && $px->query('//figure[@class="hero-media" or @class="monitor-photo"]/img[string-length(@alt)>0]')->length===2,'No redundant photo captions; region and accessible descriptions preserved');
tehotchetRenderCheck($px->query('//a[@data-pq-related]')->length===2 && $px->query('//a[@href="/services/tekhnicheskiy-otchet-po-elektroizmereniyam/"]')->length===1 && $px->query('//a[@data-fn-price and @href="#raschet-stoimosti"]')->length===4,'Native quotes and three related links');
tehotchetRenderCheck($px->query('//*[@id="commercial"]//aside[@class="form-block"]')->length===1 && $px->query('//*[@id="commercial"]//*[@id="raschet-stoimosti"]')->length===1 && $px->query('//*[@id="commercial"]//*[@id="stoimost"]')->length===1,'Bounded sticky form, cost and form anchor');
tehotchetRenderCheck(strpos($pqHtml,'Материал актуализирован')===false,'No visible updated date');
$pqSchema=json_decode($px->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
$types=array_column($pqSchema['@graph'],'@type');
$pqServices=array_values(array_filter($pqSchema['@graph'],function($x){return $x['@type']==='Service';}));
tehotchetRenderCheck(in_array('WebPage',$types,true) && in_array('FAQPage',$types,true) && in_array('ImageObject',$types,true) && count($pqServices)===1 && $pqServices[0]['offers']['priceSpecification']['minPrice']===9900,'Power quality structured offer price');
$pqCallback=$pqParser->get_function_in_theme(file_get_contents(ABSOLUTE_PATH.Custom::path('themes/blocks/callback.php')),true);
tehotchetRenderCheck(substr_count($pqCallback,'<a ')===1 && strpos($pqCallback,'href="#modal"')!==false && strpos($pqCallback,'data-fancybox')!==false && strpos($pqCallback,'aria-label="Заказать звонок"')!==false && strpos($pqCallback,'href="#raschet-stoimosti"')===false,'Native power quality standard callback');

$cdContext=new NwdRenderContext;$cdContext->_tpl=new NwdRenderTemplate;$cdContext->_site=(object)array('id'=>999);
$cdParser=new Parser_theme($cdContext);
$cdHtml=$cdParser->get_function_in_theme('<insert name="show_current_distribution_content" />');
$cdDoc=new DOMDocument;$prev=libxml_use_internal_errors(true);$cdDoc->loadHTML('<?xml encoding="UTF-8">'.$cdHtml,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
$cdx=new DOMXPath($cdDoc);
$cdCopy=require ABSOLUTE_PATH.'custom/energo/themes/current_distribution_content.php';
tehotchetRenderCheck($cdx->query('//h1')->length===1 && nwdTehotchetHeadingText($cdx->query('//h1')->item(0))===$cdCopy['name'],'current distribution exact H1');
tehotchetRenderCheck($cdx->query('//section')->length===9 && $cdx->query('//details')->length===10 && $cdx->query('//form')->length===0,'technical content without independent form');
tehotchetRenderCheck($cdx->query('//a[@data-cd-cta and @href="'.$cdCopy['target'].'"]')->length===3 && $cdx->query('//a[@data-cd-standards and @href="#normy-raspredeleniya-toka"]')->length===1,'native cable form link and standards anchor');
tehotchetRenderCheck($cdx->query('//*[contains(concat(" ",@class," ")," sticky ")]')->length===1 && $cdx->query('//*[@id="rezultaty"]//figure[contains(@class,"chart-panel")]')->length===1,'only results chart sticky candidate');
$cdSchema=json_decode($cdx->query('//script[@type="application/ld+json"]')->item(0)->textContent,true);
$cdTypes=array_column($cdSchema['@graph'],'@type');
tehotchetRenderCheck(in_array('TechArticle',$cdTypes,true) && in_array('FAQPage',$cdTypes,true) && !array_intersect(array('Service','Offer','Product','AggregateOffer'),$cdTypes),'technical not commercial schema');
tehotchetRenderCheck(strpos($cdHtml,'Материал актуализирован')===false && $cdx->query('//table')->length===2,'no date caption, two readable tables');

if(in_array('--html',$argv,true)){echo $html;}else{echo 'TEHOTCHET_RENDER_OK='.$checks."\n";}
