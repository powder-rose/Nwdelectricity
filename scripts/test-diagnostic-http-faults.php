<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/diagnostic-test-fixture.php';
define('NWD_PANEL',true);
require dirname(__DIR__).'/redaktsiya/lib/db.php';
$fixture=new DiagnosticFixture();
$private=DiagnosticFixture::PRIVATE_MARKER;
$generic='Панель временно недоступна. Проверьте подключение к базе и установку панели.';
$fixture->check(panelErrorResponse(new PanelError('Ожидаемый отказ',409),'api.dispatch')==='Ожидаемый отказ' && http_response_code()===409,'4xx response unchanged');
$fixture->events(array());
$error=new class($private,731) extends RuntimeException {};
$fixture->check(panelErrorResponse($error,'api.dispatch')===$generic && http_response_code()===503,'unexpected failure response');
$fixture->events(array(DiagnosticFixture::event('panel','api.dispatch','runtime',503)));
$fixture->resetLog();
// Construct a driver exception; no attempt to connect to any database.
if (class_exists('mysqli_sql_exception',false)) {
    $error=new mysqli_sql_exception($private,2006);
    $fixture->check(panelErrorResponse($error,'api.bootstrap')===$generic && http_response_code()===503,'driver failure response');
    $fixture->events(array(DiagnosticFixture::event('panel','api.bootstrap','database',503,2006)));
} else {
    $fixture->check(panelErrorResponse(new RuntimeException($private),'api.bootstrap')===$generic && http_response_code()===503,'driver unavailable fallback classification');
    $fixture->events(array(DiagnosticFixture::event('panel','api.bootstrap','runtime',503)));
}
$fixture->resetLog();
foreach (array(function($line){return false;},function($line){throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER);}) as $writer) {
    ob_start();
    $ok=nwdPanelDiagnosticReport('api.dispatch',503,$error,$writer);
    $output=ob_get_clean();
    $fixture->check($ok===false && $output==='' && http_response_code()===503,'sink failure cannot alter response or emit body');
}
$fixture->events(array());
$fixture->close();
echo 'DIAGNOSTIC_HTTP_FAULTS_OK='.$fixture->count().PHP_EOL;
