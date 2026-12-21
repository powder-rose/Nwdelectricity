<?php
/** Theme-only hosting of the same bundled jQuery versions for public Google-CDN pages. */
if (!defined('DIAFAN')) { http_response_code(404); exit; }

// Keep explicit non-Google providers and the frontend admin mode on the CMS path.
$original = ABSOLUTE_PATH.'themes/functions/show_js.php';
if (!empty($this->diafan->_users->useradmin) || (defined('SOURCE_JS') && (int) SOURCE_JS !== 1)) {
	include $original;
	return;
}

$localScripts = array(
	'//ajax.googleapis.com/ajax/libs/jquery/1.10.2/jquery.min.js' => 'js/jquery-1.10.2.min.js',
	'//ajax.googleapis.com/ajax/libs/jquery/2.0.3/jquery.min.js' => 'js/jquery-2.0.3.min.js',
	'//ajax.googleapis.com/ajax/libs/jqueryui/1.10.3/jquery-ui.min.js' => 'js/jquery-ui.min.js'
);
$replacements = array();
foreach ($localScripts as $remote => $local) {
	// All-or-nothing fallback. Do not select a different theme's library override.
	if (!is_file(ABSOLUTE_PATH.$local) || !is_readable(ABSOLUTE_PATH.$local)) {
		include $original;
		return;
	}
	$replacements['src="'.$remote.'"'] = 'src="'.htmlspecialchars(BASE_PATH.$local, ENT_QUOTES, 'UTF-8').'"';
}

// The stock tag still decides order, language, module CSS/JS and visitor counters.
// Replace only the exact Google-CDN script source attributes; no changes to its logic.
ob_start();
try {
	include $original;
	$html = ob_get_contents();
} finally {
	ob_end_clean();
}
echo strtr($html, $replacements);
