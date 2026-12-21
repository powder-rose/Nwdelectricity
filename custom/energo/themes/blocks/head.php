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
?> 


<head>

	<insert name="show_head">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<?php
	if (http_response_code() < 400 && $this->diafan->_site->id && !$this->diafan->_users->useradmin) {
		$page = '/'.trim((string)$this->diafan->_site->rewrite, '/');
		echo '<script defer src="/redaktsiya/assets/traffic.js" data-page="'.htmlspecialchars($page, ENT_QUOTES, 'UTF-8').'"></script>';
	}
	?>

	<link rel="shortcut icon" href="<insert name="path">favicon.ico" type="image/x-icon">
	<link rel="icon" type="image/svg+xml" sizes="any" href="<insert name="path">favicon.svg">
	<?php
	require_once ABSOLUTE_PATH . Custom::path('themes/editorial_pages.php');
	if ((int) $this->diafan->_site->id === 1 || NwdEditorialPages::isEditorial($this->diafan)) {
		echo '<link rel="preload" href="' . htmlspecialchars(BASE_PATH . Custom::path('fonts/inter-public-latin-cyrillic.woff2'), ENT_QUOTES, 'UTF-8') . '" as="font" type="font/woff2" crossorigin>';
	}
	$publicFonts = Custom::path('css/public-fonts.css');
	echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . $publicFonts, ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . $publicFonts) . '">';
	?>
	<insert name="show_css" files="style.css">
	<?php
	echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/site-photo-tone.css'), ENT_QUOTES, 'UTF-8') . '?nwd-tone=soft">';
	if ((int) $this->diafan->_site->id === 1) {
		echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/home-editorial.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/home-editorial.css')) . '">';
		echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/home-polish.css'), ENT_QUOTES, 'UTF-8') . '">';
		echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/home-hero.css'), ENT_QUOTES, 'UTF-8') . '?v=photo-refined">';
	} elseif (NwdEditorialPages::isEditorial($this->diafan)) {
		echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/editorial-pages.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/editorial-pages.css')) . '">';
		$editorialStyle = NwdEditorialPages::isAbout($this->diafan) ? 'about-editorial.css' : 'prices-editorial.css';
		if (NwdEditorialPages::isAuthorProfile($this->diafan)) { $editorialStyle = 'author-profile.css'; }
		if (NwdEditorialPages::isContacts($this->diafan)) { $editorialStyle = 'contacts-editorial.css'; }
		if (NwdEditorialPages::isResponsible($this->diafan)) { $editorialStyle = 'responsible-editorial.css'; }
		if (NwdEditorialPages::isBlog($this->diafan)) { $editorialStyle = 'author-blog.css'; }
		if (NwdEditorialPages::isMaintenance($this->diafan)) { $editorialStyle = 'maintenance-editorial.css'; }
		if (NwdEditorialPages::isPhaseNeutral($this->diafan) || NwdEditorialPages::isRcd($this->diafan) || NwdEditorialPages::isPowerTools($this->diafan) || NwdEditorialPages::isLaboratory($this->diafan) || NwdEditorialPages::isInsulation($this->diafan) || NwdEditorialPages::isGrounding($this->diafan) || NwdEditorialPages::isBreakers($this->diafan) || NwdEditorialPages::isCables($this->diafan) || NwdEditorialPages::isCommissioning($this->diafan) || NwdEditorialPages::isTehotchet($this->diafan) || NwdEditorialPages::isContinuity($this->diafan) || NwdEditorialPages::isLightning($this->diafan) || NwdEditorialPages::isCablefault($this->diafan) || NwdEditorialPages::isAvr($this->diafan) || NwdEditorialPages::isRelay($this->diafan) || NwdEditorialPages::isPhasing($this->diafan) || NwdEditorialPages::isThermal($this->diafan)) { $editorialStyle = 'phase-neutral.css'; }
		if (NwdEditorialPages::isServices($this->diafan)) { $editorialStyle = 'services-directory.css'; }
        if (NwdEditorialPages::isLibrary($this->diafan)) { $editorialStyle = 'document-library.css'; }
        if (NwdEditorialPages::isBlog($this->diafan)) { echo '<link rel="stylesheet" href="/custom/energo/css/document-library.css?v='.filemtime(ABSOLUTE_PATH.'custom/energo/css/document-library.css').'">'; }
		echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/' . $editorialStyle), ENT_QUOTES, 'UTF-8') . (in_array($editorialStyle,array('about-editorial.css','author-profile.css','author-blog.css','phase-neutral.css','document-library.css'),true) ? '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/' . $editorialStyle)) : '') . '">';
        if (NwdEditorialPages::isPowerTools($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/power-tools.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/power-tools.css')) . '">'; }
        if (NwdEditorialPages::isLaboratory($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/laboratory.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/laboratory.css')) . '">'; }
        if (NwdEditorialPages::isInsulation($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/insulation.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/insulation.css')) . '">'; }
        if (NwdEditorialPages::isGrounding($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/grounding.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/grounding.css')) . '">'; }
        if (NwdEditorialPages::isBreakers($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/breakers.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/breakers.css')) . '">'; }
        if (NwdEditorialPages::isCables($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/cables.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/cables.css')) . '">'; }
        if (NwdEditorialPages::isCommissioning($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/commissioning.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/commissioning.css')) . '">'; }
        if (NwdEditorialPages::isContinuity($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/continuity.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/continuity.css')) . '">'; }
        if (NwdEditorialPages::isLightning($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/lightning.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/lightning.css')) . '">'; }
        if (NwdEditorialPages::isCablefault($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/cablefault.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/cablefault.css')) . '">'; }
        if (NwdEditorialPages::isAvr($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/avr.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/avr.css')) . '">'; }
        if (NwdEditorialPages::isRelay($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/relay.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/relay.css')) . '">'; }
        if (NwdEditorialPages::isPhasing($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/phasing.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/phasing.css')) . '">'; }
        if (NwdEditorialPages::isThermal($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/thermal.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/thermal.css')) . '">'; }
        if ((NwdEditorialPages::isContinuity($this->diafan) || NwdEditorialPages::isLightning($this->diafan) || NwdEditorialPages::isCablefault($this->diafan) || NwdEditorialPages::isAvr($this->diafan) || NwdEditorialPages::isRelay($this->diafan) || NwdEditorialPages::isPhasing($this->diafan) || NwdEditorialPages::isThermal($this->diafan)) && ((defined('IS_MOBILE') && IS_MOBILE) || !($this->diafan->configmodules('use_animation') || $this->diafan->configmodules('use_animation','site') || !empty($this->diafan->_users->useradmin)))) {
            echo '<link rel="stylesheet" href="'.htmlspecialchars(BASE_PATH.Custom::path('css/jquery.fancybox.min.css'),ENT_QUOTES,'UTF-8').'">';
        }

        if (NwdEditorialPages::isTehotchet($this->diafan)) { echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/tehotchet.css'), ENT_QUOTES, 'UTF-8') . '?v=' . filemtime(ABSOLUTE_PATH . Custom::path('css/tehotchet.css')) . '">'; }
	}
	echo '<link rel="stylesheet" href="' . htmlspecialchars(BASE_PATH . Custom::path('css/service-navigation.css'), ENT_QUOTES, 'UTF-8') . '">';
	?>

<script type="text/javascript">!function(){var t=document.createElement("script");t.type="text/javascript",t.async=!0,t.src='https://vk.com/js/api/openapi.js?169',t.onload=function(){VK.Retargeting.Init("VK-RTRG-1857888-7AIPy"),VK.Retargeting.Hit()},document.head.appendChild(t)}();</script><noscript><img src="https://vk.com/rtrg?p=VK-RTRG-1857888-7AIPy" style="position:fixed; left:-999px;" alt=""/></noscript>
</head>

