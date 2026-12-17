<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// Dispatch only authenticated requests prepared by api.php.
// Keep HTTP method, response shape and error status compatible with the editor.
function panelApiDispatch($method, array $query, array $input) {
	$resource = $query['resource'] ?? '';
	$id = $query['id'] ?? '';
	if ($resource === 'photo-bank') {
		return panelPhotoBank($method,$id,$input);
	}
	if ($resource === 'article-save-status' && $method === 'GET') {
		return array('article'=>panelArticleByRequest($id));
	}
	if ($resource === 'article-images' && $method === 'POST') {
		return panelUpload();
	}
	if ($resource === 'article-schedules' && $method === 'GET' && $id === '') {
		return panelScheduleList();
	}
	if ($resource === 'article-schedules' && $method === 'POST' && panelArticleIdentifierValid($id)) {
		return panelScheduleAction($id,$input);
	}
	if ($resource !== 'articles') {
		panelFail('Адрес не найден.',404);
	}
	if ($id === 'preview' && $method === 'POST') {
		$images = array();
		$form = panelForm($input,$images,true);
		return array('html'=>panelArticleHtml($form,time(),true));
	}
	if ($id === '' && $method === 'GET') {
		return panelArticleList($query);
	}
	if ($id === '' && $method === 'POST') {
		return array('ok'=>true,'article'=>panelSave($input));
	}
	if (!panelArticleIdentifierValid($id)) {
		panelFail('Статья не найдена.',404);
	}
	if ($method === 'GET') {
		return array('article'=>panelRecord(panelLoad($id)));
	}
	if ($method === 'PUT') {
		return array('ok'=>true,'article'=>panelSave($input,$id));
	}
	if ($method === 'DELETE') {
		panelSave(array('revision'=>$query['revision'] ?? 0),$id,true);
		return array('ok'=>true);
	}
	panelFail('Метод недоступен.',405);
}
