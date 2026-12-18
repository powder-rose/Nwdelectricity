<?php
define('NWD_PANEL',true);
foreach (array('db','auth','content','publication','scheduling','articles','media','photo-bank','api_routes') as $file) { require __DIR__.'/lib/'.$file.'.php'; }
panelHeaders();
header('Content-Type: application/json; charset=UTF-8');
$diagnosticOperation = 'api.bootstrap';
try {
    panelDb();
    $diagnosticOperation = 'api.auth';
    if (!panelAuthorized()) { panelFail('Войдите в панель.',401); }
    $method=$_SERVER['REQUEST_METHOD'];
    if ($method!=='GET') { panelCsrf($_SERVER['HTTP_X_NWD_CSRF'] ?? ''); }
    session_write_close();
    $diagnosticOperation = 'api.input';
    $resource=$_GET['resource'] ?? '';
    $input=array();
    if ($method!=='GET' && $resource!=='article-images' && $method!=='DELETE') {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '','application/json')!==0) { panelFail('Ожидается JSON.',415); }
        $body=file_get_contents('php://input',false,null,0,1800001);
        if (strlen($body)>1800000) { panelFail('Текст слишком большой.',413); }
        $input=json_decode($body,true);
        if (!is_array($input)) { panelFail('Не удалось прочитать поля статьи.'); }
    }
    $diagnosticOperation = 'api.dispatch';
    $result=panelApiDispatch($method,$_GET,$input);
    $diagnosticOperation = 'api.response';
    echo panelJson($result);
} catch (Throwable $e) { echo panelJson(array('error'=>panelErrorResponse($e,$diagnosticOperation))); }
