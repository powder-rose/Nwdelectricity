<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/diagnostic-test-fixture.php';
// Run only the real worker's entrypoint in a disposable tree. Its database
// adapter fails before any work and its other dependencies are empty stubs.
// The worker intentionally exits 1; the caller checks code, marker and log.
$fixture=null;
register_shutdown_function(function() use (&$fixture) {
    if (!$fixture) { return; }
    $fixture->events(array(DiagnosticFixture::event('schedule','schedule.worker')));
    echo "DIAGNOSTIC_WORKER_FAILURE_OK\n";
});
$fixture=new DiagnosticFixture();
$fixture->copy('redaktsiya/schedule.php');
$fixture->copy('redaktsiya/lib/diagnostics.php');
$fixture->write('redaktsiya/lib/db.php','<?php require_once __DIR__."/diagnostics.php"; function panelDb(){throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER);}');
foreach (array('content','publication','scheduling','articles') as $file) {
    $fixture->write('redaktsiya/lib/'.$file.'.php','<?php // intentionally empty synthetic dependency');
}
require $fixture->root.'/redaktsiya/schedule.php';
