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
    $method=panelApiMethod($_SERVER['REQUEST_METHOD'] ?? '');
    if ($method!=='GET') { panelCsrf($_SERVER['HTTP_X_NWD_CSRF'] ?? ''); }
    if (!session_write_close()) { throw new RuntimeException('Cannot close editor session'); }
    $diagnosticOperation = 'api.input';
    $input=panelApiInput($method,$_GET,$_SERVER['CONTENT_TYPE'] ?? '',function () {
        return file_get_contents('php://input',false,null,0,1800001);
    });
    $diagnosticOperation = 'api.dispatch';
    $result=panelApiDispatch($method,$_GET,$input);
    $diagnosticOperation = 'api.response';
    echo panelJson($result);
} catch (Throwable $e) { echo panelJson(array('error'=>panelErrorResponse($e,$diagnosticOperation))); }
