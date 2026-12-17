<?php
if (! defined('DIAFAN'))
{
	$path = __FILE__; $i = 0;
	while(! file_exists($path.'/includes/404.php'))
	{
		if($i == 10) exit; $i++;
		$path = dirname($path);
	}
	include $path.'/includes/404.php';
}
// Standalone service shells share this block; the older editorial shells already have a callback.
require_once ABSOLUTE_PATH . Custom::path('themes/editorial_pages.php');
$nwdCallbackPath = (string) $this->diafan->_site->rewrite;
if ($nwdCallbackPath === '') { $nwdCallbackPath = $this->diafan->_route->link((int) $this->diafan->_site->id); }
$nwdCallbackPath = trim((string) parse_url($nwdCallbackPath, PHP_URL_PATH), '/');
if (NwdEditorialPages::isEditorial($this->diafan) && in_array($nwdCallbackPath, array(
    'services/izmerenie-petli-faza-nul',
    'services/proverka-uzo',
    'services/ispytanie-elektroinstrumenta',
    'services/elektroizmeritelnaya-laboratoriya',
    'services/zamer-soprotivleniya-izolyatsii',
    'services/proverka-soprotivleniya-zazemliteley',
    'services/proverka-avtomaticheskikh-vyklyuchateley',
    'services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem',
    'services/ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya',
    'services/tekhnicheskiy-otchet-po-elektroizmereniyam',
    'services/zamer-metallosvyazi',
    'services/proverka-sistem-molniezaschity',
    'services/poisk-mesta-povrezhdeniya-kabelya',
    'services/ispytanie-ustroystv-avr',
    'services/proverka-releynoy-apparatury',
    'services/proverka-fazirovki',
    'services/teplovizionnoe-obsledovanie-elektrooborudovaniya'
), true)) {
    echo '<insert name="show_include" file="callback" />';
}
?> 


<div class="modal-overlay" data-nosnippet>

	<insert name="show_form" module="feedback" site_id="27" template="popup" />

	<div id="gratitude" class="modal gratitude nwd-feedback-confirmation" role="group" aria-labelledby="nwd-feedback-confirmation-title" aria-describedby="nwd-feedback-confirmation-description">
		<span class="nwd-feedback-confirmation__mark" aria-hidden="true"></span>
		<h2 class="nwd-feedback-confirmation__title" id="nwd-feedback-confirmation-title">Заявка отправлена</h2>
		<p class="nwd-feedback-confirmation__description" id="nwd-feedback-confirmation-description">Спасибо! Мы свяжемся с вами в ближайшее время.</p>
		<button type="button" class="nwd-feedback-confirmation__close" data-fancybox-close>Закрыть</button>
	</div>

</div>

