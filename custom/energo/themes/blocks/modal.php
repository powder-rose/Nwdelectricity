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
if (NwdEditorialPages::specializedService($this->diafan) !== null) {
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

