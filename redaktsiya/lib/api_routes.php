<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// HTTP boundary: authenticate and verify CSRF in api.php before reading input.
function panelApiMethod($method) {
    if (!in_array($method,array('GET','POST','PUT','DELETE'),true)) {
        panelFail('Метод недоступен.',405);
    }
    return $method;
}

function panelApiInput($method, array $query, $contentType, callable $readBody) {
    foreach ($query as $value) {
        if (!is_string($value)) { panelFail('Некорректные параметры запроса.'); }
    }
    if ($method === 'GET' || $method === 'DELETE' ||
        ($method === 'POST' && ($query['resource'] ?? '') === 'article-images')) {
        return array();
    }
    if (!is_string($contentType) || strtolower(trim(explode(';',$contentType,2)[0])) !== 'application/json') {
        panelFail('Ожидается JSON.',415);
    }
    $body = $readBody();
    if (!is_string($body)) { panelFail('Не удалось прочитать поля статьи.'); }
    if (strlen($body)>1800000) { panelFail('Текст слишком большой.',413); }
    $input = json_decode($body,true);
    if (!is_array($input) || substr(ltrim($body," \t\r\n"),0,1) !== '{') {
        panelFail('Не удалось прочитать поля статьи.');
    }
    return $input;
}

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
