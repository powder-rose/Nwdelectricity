<?php

/**
 * Шаблонный тег: формирует часть HTML-шапки сайта. Включает в себя в том числе теги: show_title, show_description, show_keywords.
 *
 * @package    DIAFAN.CMS
 * @author     diafan.ru
 * @version    6.0
 * @license    http://www.diafan.ru/license.html
 * @copyright  Copyright (c) 2003-2018 OOO «Диафан» (http://www.diafan.ru/)
 */

if (!defined('DIAFAN')) {
	$path = __FILE__;
	while (!file_exists($path . '/includes/404.php')) {
		$parent = dirname($path);
		if ($parent == $path) exit;
		$path = $parent;
	}
	include $path . '/includes/404.php';
}

if ($this->diafan->configmodules("redhelper_login", "consultant")) {
	echo "\n" . '<meta http-equiv="X-UA-Compatible" content="IE=8">'
		. "\n" . '<meta http-equiv="X-UA-Compatible" content="IE=EmulateIE8"> ';
}
$site = $this->diafan->_site;
$searchPages = require ABSOLUTE_PATH . Custom::path('themes/search_pages.php');
$rewrite = trim((string) $site->rewrite, '/');
$home = rtrim(MAIN_PATH_HREF, '/') . '/';
$pageUrl = $home . ($rewrite === '' ? '' : $rewrite . '/');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isLanding = $site->id && !$site->noindex && http_response_code() < 400 && isset($searchPages[$rewrite])
    && $requestPath === parse_url($pageUrl, PHP_URL_PATH)
    && ($rewrite !== '' || (int) $site->id === 1);
$canonical = $site->canonical;
if ($canonical && substr($canonical, 0, 4) !== 'http') {
    $canonical = MAIN_PATH . ltrim($canonical, '/');
}
if (!$canonical && $isLanding && !$this->diafan->_route->page && !$this->diafan->_route->sort) {
    $canonical = $pageUrl;
}
if ($rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah' || $rewrite === 'services/elektroizmeritelnaya-laboratoriya' || $rewrite === 'services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei' || $rewrite === 'services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena' || $rewrite === 'services/vysokovoltnaya-laboratoriya-10-kv' || $rewrite === 'services/vysokovoltnye-ispytaniya-6-10-kv' || $rewrite === 'services/ispytaniya-silovykh-transformatorov' || $rewrite === 'services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya' || $rewrite === 'services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv' || $rewrite === 'services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv' || $rewrite === 'services/ispytanie-kondensatorov' || $rewrite === 'services/ispytanie-trubchatykh-razryadnikov' || $rewrite === 'services/izmerenie-pokazateley-kachestva-elektroenergii-pke' || $rewrite === 'services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam' || $rewrite === 'services/testirovanie-sks') { $canonical = $pageUrl; }
$libraryFiltered=false;
if ($rewrite==='biblioteka') {
    $libraryFiltered=isset($_GET['q']) || isset($_GET['type']) || isset($_GET['sort']);
    $p=is_scalar($_GET['p'] ?? null)?max(1,(int)$_GET['p']):1;
    $canonical=$pageUrl.(!$libraryFiltered && $p>1?'?p='.$p:'');
}
if ($canonical) {
    echo "\n" . '<link href="' . htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') . '" rel="canonical">';
}
if ($isLanding && $rewrite === '') {
    $website = array('@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Спецэнергоразвитие', 'url' => $home);
    echo "\n" . '<script type="application/ld+json">' . json_encode($website, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
}
if (!IS_MOBILE && MOBILE_VERSION) {
	$path = getenv("REQUEST_URI");
	if (REVATIVE_PATH) {
		$path = preg_replace('/^\/' . preg_quote(REVATIVE_PATH, '/') . '/', '', $path);
	}
	$path = preg_replace('/^\//', '', $path);
	if ($path || defined('_LANG') && _LANG) {
		$rew = explode('/', $path, 2);
		foreach ($this->diafan->_languages->all as $language) {
			if (!defined('_LANG') && $rew[0] == $language["shortname"] || defined('_LANG') && $language["id"] == _LANG) {
				if (!$language["base_site"]) {
					$path = preg_replace('/^' . preg_quote($rew[0], '/') . '(\/)*/', '', $path);
				}
			}
		}
	}
	echo "\n" . '<link rel="alternate" media="only screen and (max-width: 640px)" href="' . MOBILE_PATH_HREF . $path . '">';
}

if (!IS_MOBILE && ($this->diafan->configmodules('use_animation') || $this->diafan->configmodules('use_animation', 'site') || $this->diafan->_users->useradmin == 1)) {
	echo "\n" . '<link rel="stylesheet" href="' . BASE_PATH . File::compress('css/jquery.fancybox.min.css', 'css') . '" type="text/css" media="screen" title="stylesheet" charset="utf-8">';
}

echo "\n" . '<meta name="robots" content="';
if ($libraryFiltered) {
    echo 'noindex, follow';
} elseif ($this->diafan->_site->noindex) {
	echo 'noindex';
} elseif ($rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah' || $rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-i-shaga' || $rewrite === 'services/kontur-zazemleniya' || $rewrite === 'services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei' || $rewrite === 'services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena' || $rewrite === 'services/vysokovoltnaya-laboratoriya-10-kv' || $rewrite === 'services/vysokovoltnye-ispytaniya-6-10-kv' || $rewrite === 'services/ispytaniya-silovykh-transformatorov' || $rewrite === 'services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya' || $rewrite === 'services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv' || $rewrite === 'services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv' || $rewrite === 'services/ispytanie-kondensatorov' || $rewrite === 'services/ispytanie-trubchatykh-razryadnikov' || $rewrite === 'services/izmerenie-pokazateley-kachestva-elektroenergii-pke' || $rewrite === 'services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam' || $rewrite === 'services/testirovanie-sks') {
    echo 'index, follow, max-image-preview:large';
} elseif ($rewrite === 'services/komplekt-dokumentov-po-pozharnoy-bezopasnosti') {
    echo 'index, follow, max-image-preview:large';
} elseif (in_array($rewrite, array('services/razrabotka-odnolineynoy-shemy','services/registratsiya-elektrolaboratorii','services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov','services/ispytaniya-promyshlennykh-obektov','services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft','services/sostavlenie-pasporta-zazemlyayuschego-ustroystva','services/izmerenie-udelnogo-soprotivleniya-grunta','services/proverka-srabatyvaniya-zaschity'), true)) {
    echo 'index, follow';
} else {
	echo 'all';
}
echo '">';

/*if (in_array('news', $this->diafan->installed_modules)) {
	echo "\n" . '<link rel="alternate" type="application/rss+xml" title="RSS" href="' . BASE_PATH . 'news/rss/">';
}
if (in_array('clauses', $this->diafan->installed_modules)) {
	echo "\n" . '<link rel="alternate" type="application/rss+xml" title="RSS" href="' . BASE_PATH . 'clauses/rss/">';
}*/

echo '<title>';
echo $this->functions('show_title', array());
echo '</title>
<meta charset="utf-8">
<meta content="' . $this->diafan->_('Russian', false) . '" name="language">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">

<meta name="description" content="';
echo $this->functions('show_description', array());
echo '">
<meta name="keywords" content="';
$this->functions('show_keywords', array());
echo '">';

if ($this->diafan->_site->edit_meta) {
	$useradmin_links = $this->diafan->_useradmin->get_meta($this->diafan->_site->edit_meta["id"], $this->diafan->_site->edit_meta["table"]);
} else {
	$useradmin_links = $this->diafan->_useradmin->get_meta($this->diafan->_site->id, 'site');
}
if (!empty($useradmin_links)) {
	echo '<meta name="useradmin_title" content="' . $useradmin_links["title_meta"] . '">';
	echo '<meta name="useradmin_description" content="' . $useradmin_links["descr"] . '">';
	echo '<meta name="useradmin_keywords" content="' . $useradmin_links["keywords"] . '">';
}

if (in_array('visitors', $this->diafan->installed_modules)) {
	if ($this->diafan->configmodules('yandex_js_inside_head', 'visitors')) {
		echo $this->diafan->configmodules('yandex_js_counter', 'visitors');
	}
	if ($this->diafan->configmodules('google_js_inside_head', 'visitors')) {
		echo $this->diafan->configmodules('google_js_counter', 'visitors');
	}
}

if ($rewrite === 'services/testirovanie-sks') {
    $sks = require ABSOLUTE_PATH . 'custom/energo/themes/sks_testing_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($sks['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($sks['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/sks-testing/testirovanie-sks-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image:width" content="1200" /><meta property="og:image:height" content="630" />';
} elseif ($rewrite === 'services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam') {
    $cd = require ABSOLUTE_PATH . 'custom/energo/themes/current_distribution_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($cd['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($cd['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/current-distribution/izmerenie-toka-po-odnozhilnym-kabelyam-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/izmerenie-pokazateley-kachestva-elektroenergii-pke') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/power_quality_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/power-quality/izmerenie-kachestva-elektroenergii-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytanie-trubchatykh-razryadnikov') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/tubular_arrester_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/tubular-arrester/proverka-trubchatyh-razryadnikov-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytanie-kondensatorov') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/capacitor_testing_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/capacitor-testing/ispytaniya-kondensatornyh-ustanovok-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/oil_breaker_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/oil-breaker/ispytaniya-maslyanyh-vyklyuchateley-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/hv_fuse_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/hv-fuse/ispytaniya-vysokovoltnyh-predohraniteley-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/instrument_transformer_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/instrument-transformer/ispytaniya-izmeritelnyh-transformatorov-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytaniya-silovykh-transformatorov') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/power_transformer_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/power-transformer/ispytaniya-silovyh-transformatorov-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/vysokovoltnye-ispytaniya-6-10-kv') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/hv_testing_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/hv-testing/vysokovoltnye-ispytaniya-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/vysokovoltnaya-laboratoriya-10-kv') {
    $hv = require ABSOLUTE_PATH . 'custom/energo/themes/mobile_hv_lab_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($hv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($hv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/mobile-hv-lab/peredvizhnaya-vysokovoltnaya-laboratoriya-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena') {
    $xlpe = require ABSOLUTE_PATH . 'custom/energo/themes/xlpe_cable_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($xlpe['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($xlpe['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/xlpe-cable/ispytaniya-kabelya-spe-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei') {
    $bpi = require ABSOLUTE_PATH . 'custom/energo/themes/paper_insulated_cable_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($bpi['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($bpi['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/paper-insulated-cable/ispytaniya-kabeley-s-bumazhnoy-izolyaciey-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah') {
    $etv = require ABSOLUTE_PATH . 'custom/energo/themes/emergency_touch_voltage_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($etv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($etv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/emergency-touch-voltage/emergency-touch-voltage-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-i-shaga') {
    $tsv = require ABSOLUTE_PATH . 'custom/energo/themes/touch_step_voltage_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($tsv['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($tsv['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/touch-step-voltage/izmerenie-napryazheniya-prikosnoveniya-i-shaga-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/komplekt-dokumentov-po-pozharnoy-bezopasnosti') {
    $fs = require ABSOLUTE_PATH . 'custom/energo/themes/fire_safety_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($fs['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($fs['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/fire-safety/razrabotka-dokumentov-po-pozharnoy-bezopasnosti-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/razrabotka-dokumentov-po-ohrane-truda') {
    $os = require ABSOLUTE_PATH . 'custom/energo/themes/occupational_safety_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($os['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($os['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/occupational-safety/razrabotka-dokumentatsii-po-okhrane-truda.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/proverka-fazirovki-ru-i-ikh-prisoedineniy') {
    $pru = require ABSOLUTE_PATH . 'custom/energo/themes/phasing_ru_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($pru['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($pru['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/phasing-ru/proverka-fazirovki-ru-og.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/proverka-srabatyvaniya-zaschity') {
    $po = require ABSOLUTE_PATH . 'custom/energo/themes/protection_operation_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($po['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($po['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/protection-operation/proverka-srabatyvaniya-zashchity.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/izmerenie-udelnogo-soprotivleniya-grunta') {
    $sr = require ABSOLUTE_PATH . 'custom/energo/themes/soil_resistivity_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($sr['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($sr['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/soil-resistivity/izmerenie-udelnogo-soprotivleniya-grunta.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/sostavlenie-pasporta-zazemlyayuschego-ustroystva') {
    $gp = require ABSOLUTE_PATH . 'custom/energo/themes/grounding_passport_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($gp['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($gp['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/grounding-passport/pasport-zazemlyayushchego-ustroystva.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft') {
    $cr = require ABSOLUTE_PATH . 'custom/energo/themes/cable_repair_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($cr['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($cr['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/cable-repair/remont-silovogo-kabelya-montazh-mufty.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/ispytaniya-promyshlennykh-obektov') {
    $ind = require ABSOLUTE_PATH . 'custom/energo/themes/industrial_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($ind['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($ind['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/industrial/elektroizmereniya-na-promyshlennom-predpriyatii.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov') {
    $ill = require ABSOLUTE_PATH . 'custom/energo/themes/illumination_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($ill['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($ill['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/illumination/zamer-osveshchennosti-rabochego-mesta.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/registratsiya-elektrolaboratorii') {
    $reg = require ABSOLUTE_PATH . 'custom/energo/themes/registration_etl_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($reg['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($reg['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/laboratory/elektroizmeritelnaya-laboratoriya-specenergorazvitie.webp', ENT_QUOTES, 'UTF-8') . '" />';
} elseif ($rewrite === 'services/razrabotka-odnolineynoy-shemy') {
    $sls = require ABSOLUTE_PATH . 'custom/energo/themes/single_line_content.php';
    echo '<meta property="og:title" content="' . htmlspecialchars($sls['ogTitle'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:description" content="' . htmlspecialchars($sls['ogDescription'], ENT_QUOTES, 'UTF-8') . '" />';
    echo '<meta property="og:image" content="' . htmlspecialchars(BASE_PATH_HREF . 'custom/energo/images/single-line/razrabotka-odnolineynoy-shemy.webp', ENT_QUOTES, 'UTF-8') . '" />';
} else {
if (!empty($this->diafan->_site->titlemodule_meta))
	echo '<meta property="og:title" content="' . $this->diafan->_site->titlemodule_meta . '" />';
elseif (!empty($this->diafan->module->diafan->_site->title_meta))
	echo '<meta property="og:title" content="' . $this->diafan->module->diafan->_site->title_meta . '" />';
else
	echo '<meta property="og:title" content="' . (isset($this->diafan->module->result['name']) ? $this->diafan->module->result['name'] : '') . '" />';


echo '<meta property="og:description" content="' . $this->diafan->_site->descr . '"/>';


if (!empty($this->diafan->module->result['img'][0]['src']))
{
	$img = $this->diafan->module->result['img'][0]['src'];
	$img = substr($img,0);
	// echo '<meta property="og:image" content="' . BASE_PATH_HREF . $this->diafan->module->result['img'][0]['src'] . '"  />';
	echo '<meta property="og:image" content="' . BASE_PATH_HREF . $img . '"  />';
}
else
{
	echo '<meta property="og:image" content="' . BASE_PATH_HREF . 'custom/energo/images/dist/logo.svg"  />';
}


}

echo '<meta property="og:type" content="'.($rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah' ? 'article' : 'website').'"/>';

$ogUrl = ($isLanding || $rewrite === 'services/testirovanie-sks' || $rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah' || $rewrite === 'services/izmerenie-napryazheniya-prikosnoveniya-i-shaga' || in_array($rewrite,array('services/razrabotka-odnolineynoy-shemy','services/registratsiya-elektrolaboratorii','services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov','services/ispytaniya-promyshlennykh-obektov','services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft','services/sostavlenie-pasporta-zazemlyayuschego-ustroystva','services/izmerenie-udelnogo-soprotivleniya-grunta','services/proverka-srabatyvaniya-zaschity'),true)) ? ($canonical ?: $pageUrl) : BASE_PATH_HREF . $site->rewrite;
echo '<meta property="og:url" content="' . htmlspecialchars($ogUrl, ENT_QUOTES, 'UTF-8') . '" />';

echo '<meta property="og:locale" content="ru_RU" />';

echo '<meta property="og:site_name" content="Спецэнергоразвитие" />';

