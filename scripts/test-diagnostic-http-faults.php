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
// Execute the real endpoint in an isolated CLI fixture. Only the already-defined
// guard, input stream and random sampling are substituted; the HTTP boundaries
// and diagnostic logic remain the production code.
$endpoint=file_get_contents(dirname(__DIR__).'/redaktsiya/traffic.php');
foreach (array(
    "define('NWD_PANEL', true);" => '// NWD_PANEL is already defined by this fixture.',
    "'php://input'" => "__DIR__.'/traffic-body.json'",
    'random_int(1,64)' => '1'
) as $from=>$to) {
    $endpoint=str_replace($from,$to,$endpoint,$count);
    $fixture->check($count===1,'traffic fixture substitution');
}
$fixture->write('traffic.php',$endpoint);
$fixture->write('traffic-body.json','{"event":"'.str_repeat('a',32).'","session":"'.str_repeat('b',32).'","page":"/","source":"direct"}');
$fixture->write('lib/db.php','<?php // existing test db helpers, no database access');
$fixture->write('lib/traffic.php','<?php // isolated traffic doubles declared below');
$trafficMode=''; $trafficAccepted=0; $trafficCleanups=0;
function panelTrafficInput($data) {
    global $trafficMode;
    if ($trafficMode==='invalid') { throw new PanelError('Synthetic invalid event',400); }
    return $data;
}
function panelTrafficRecord($event,$now) {
    global $trafficMode,$trafficAccepted;
    if ($trafficMode==='record') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
    $trafficAccepted++;
}
function panelTrafficCleanup($now) {
    global $trafficMode,$trafficCleanups;
    $trafficCleanups++;
    if ($trafficMode==='cleanup') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
}
$_SERVER=array('REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json','HTTP_SEC_FETCH_SITE'=>'same-origin');
foreach (array('invalid'=>400,'record'=>503,'cleanup'=>204,'success'=>204) as $trafficMode=>$status) {
    $fixture->resetLog();
    $beforeAccepted=$trafficAccepted; $beforeCleanups=$trafficCleanups;
    ob_start();
    require $fixture->root.'/traffic.php';
    $output=ob_get_clean();
    $accepted=$status===204 ? 1 : 0;
    $fixture->check(http_response_code()===$status && $output==='','traffic response '.$trafficMode);
    $fixture->check($trafficAccepted===$beforeAccepted+$accepted && $trafficCleanups===$beforeCleanups+$accepted,'traffic record/maintenance order '.$trafficMode);
    $events=$trafficMode==='record' ? array(DiagnosticFixture::event('traffic','traffic.record','runtime',503))
        : ($trafficMode==='cleanup' ? array(DiagnosticFixture::event('traffic','traffic.after_record')) : array());
    $fixture->events($events);
}
$fixture->close();
echo 'DIAGNOSTIC_HTTP_FAULTS_OK='.$fixture->count().PHP_EOL;
