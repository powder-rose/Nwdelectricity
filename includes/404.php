<?php
/**
 * Ошибка 404. Страница не найдена
 *
 * @package    DIAFAN.CMS
 * @author     diafan.ru
 * @version    6.0
 * @license    http://www.diafan.ru/license.html
 * @copyright  Copyright (c) 2003-2018 OOO «Диафан» (http://www.diafan.ru/)
 */

// The administration bootstrap does not initialize public-theme constants.
// Do not invoke the public page renderer for an invalid admin route.
if(defined('DIAFAN') && defined('IS_ADMIN') && IS_ADMIN)
{
	http_response_code(404);
	header('Content-Type: text/plain; charset=utf-8');
	header('Cache-Control: no-store');
	echo '404 Not Found';
	exit;
}

if(! defined('DIAFAN'))
{
	$_GET["rewrite"] = '404';
	include_once dirname(dirname(__FILE__)).'/index.php';
}
else
{
	global $diafan;

	Custom::inc('includes/controller.php');
	$diafan->_site->theme = '404.php';
	$diafan->_site->nocache = true;
	$diafan->_site->timeedit = time();

	header('HTTP/1.0 404 Not Found');
	header('Content-Type: text/html; charset=utf-8');

	$mod = new Controller($diafan);
	$diafan->_parser_theme->show_theme($mod);

	if(! empty($diafan->_site->js_code["Visitors_inc_counter"]))
	{
		echo $diafan->_site->js_code["Visitors_inc_counter"];
		unset($diafan->_site->js_code["Visitors_inc_counter"]);
		if(! empty($diafan->_admin->js_code["Visitors_inc_counter"]))
			unset($diafan->_admin->js_code["Visitors_inc_counter"]);
	}
}

exit;
