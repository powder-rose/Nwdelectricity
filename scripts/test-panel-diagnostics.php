<?php
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
define('NWD_PANEL', true);
require dirname(__DIR__).'/redaktsiya/lib/db.php';

$checks = 0;
function diagnosticCheck($condition, $description) {
	global $checks;
	if (!$condition) {
		throw new RuntimeException('Diagnostic check failed: '.$description);
	}
	$checks++;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	if (!(error_reporting() & $severity)) {
		return false;
	}
	throw new ErrorException($message, 0, $severity, $file, $line);
});

$secret = "fixture-secret-only\r\nAuthorization: Bearer synthetic-value\nSELECT private_field";
$unexpected = new class($secret, 731) extends RuntimeException {};
$expected = array(
	'v' => 1,
	'event' => 'http.failure',
	'component' => 'panel',
	'operation' => 'api.dispatch',
	'status' => 503,
	'kind' => 'runtime',
	'dbCode' => null,
);
$previousLog = ini_get('error_log');
$log = tempnam(sys_get_temp_dir(), 'nwd-diag-');
if ($log === false) {
	throw new RuntimeException('Cannot create disposable diagnostic log');
}
try {
	foreach (array(200, 400, 401, 403, 404, 405, 409, 413, 415, 429, 600, '503') as $status) {
		diagnosticCheck(nwdPanelDiagnosticEvent('api.dispatch', $status, $unexpected) === null, 'non-5xx or non-integer is quiet');
	}
	diagnosticCheck(nwdPanelDiagnosticEvent('api.dispatch', 503, $unexpected) === $expected, 'fixed schema without custom class and raw message');

	$unknown = $expected;
	$unknown['operation'] = 'panel.unknown';
	foreach (array($secret, "api.dispatch\n", array('page.reports'), null) as $operation) {
		diagnosticCheck(nwdPanelDiagnosticEvent($operation, 503, $unexpected) === $unknown, 'unknown operation is replaced');
	}
	foreach (array('api.bootstrap','api.auth','api.input','api.dispatch','api.response','page.session','page.reports','image.read') as $operation) {
		$event = nwdPanelDiagnosticEvent($operation, 503, $unexpected);
		diagnosticCheck($event['operation'] === $operation, 'reviewed operation retained');
	}

	foreach (array(
		array(new PanelError($secret, 502), 'service'),
		array(new JsonException($secret), 'json'),
		array(new TypeError($secret), 'type'),
		array(new ErrorException($secret), 'php_warning'),
		array(new Error($secret), 'php_error'),
		array(new LogicException($secret), 'logic'),
		array(new Exception($secret), 'other'),
	) as $case) {
		$event = nwdPanelDiagnosticEvent('api.dispatch', 503, $case[0]);
		diagnosticCheck($event['kind'] === $case[1] && $event['dbCode'] === null, 'bounded failure classification');
	}
	if (class_exists('mysqli_sql_exception', false)) {
		foreach (array(1045, 0, -1, 65536) as $code) {
			$event = nwdPanelDiagnosticEvent('api.bootstrap', 503, new mysqli_sql_exception($secret, $code));
			diagnosticCheck($event['kind'] === 'database'
				&& $event['dbCode'] === ($code >= 0 && $code <= 65535 ? $code : null), 'bounded driver code');
		}
	}

	$lines = array();
	$writer = function ($line) use (&$lines) {
		$lines[] = $line;
		return true;
	};
	diagnosticCheck(!nwdPanelDiagnosticReport('api.auth', 401, $unexpected, $writer) && !$lines, 'no event for expected denial');
	diagnosticCheck(nwdPanelDiagnosticReport('api.dispatch', 503, $unexpected, $writer) && count($lines) === 1, 'exactly one event');
	$prefix = 'NWD_DIAGNOSTIC ';
	diagnosticCheck(strpos($lines[0], $prefix) === 0 && !preg_match('/[\r\n\x00]/', $lines[0]), 'one line format');
	diagnosticCheck(json_decode(substr($lines[0], strlen($prefix)), true, 512, JSON_THROW_ON_ERROR) === $expected, 'JSON event contract');
	foreach (array('fixture-secret-only', 'Authorization:', 'synthetic-value', 'private_field', '@anonymous') as $forbidden) {
		diagnosticCheck(strpos($lines[0], $forbidden) === false, 'no private values in log');
	}
	diagnosticCheck(!nwdPanelDiagnosticReport('api.dispatch', 503, $unexpected, function ($line) {
		throw new RuntimeException('Synthetic logger failure');
	}), 'writer exception cannot escape');
	diagnosticCheck(!nwdPanelDiagnosticReport('api.dispatch', 503, $unexpected, function ($line) {
		return false;
	}), 'writer false is not reported as success');

	// Exercise the real HTTP error adapter, redirecting only the test process
	// to an empty temporary file. No DB, config, network or real log is used.
	diagnosticCheck(ini_set('error_log', $log) !== false, 'temporary log destination');
	foreach (array(401, 403, 404, 409, 415, 429) as $status) {
		$message = 'Ожидаемый отказ';
		diagnosticCheck(panelErrorResponse(new PanelError($message, $status), 'api.auth') === $message
			&& http_response_code() === $status, 'expected HTTP error unchanged');
	}
	clearstatcache(true, $log);
	diagnosticCheck(filesize($log) === 0, 'expected client errors did not write the log');

	$message = 'Фотобанк временно недоступен.';
	diagnosticCheck(panelErrorResponse(new PanelError($message, 502), 'api.dispatch') === $message
		&& http_response_code() === 502, 'managed service error unchanged');
	$message = 'Панель ещё не установлена.';
	diagnosticCheck(panelErrorResponse(new PanelError($message, 503), 'api.bootstrap') === $message
		&& http_response_code() === 503, 'managed unavailable error unchanged');
	$generic = 'Панель временно недоступна. Проверьте подключение к базе и установку панели.';
	diagnosticCheck(panelErrorResponse($unexpected, 'image.read') === $generic
		&& http_response_code() === 503, 'unexpected error remains generic');
	diagnosticCheck(panelErrorResponse($unexpected) === $generic
		&& http_response_code() === 503, 'old caller remains compatible');

	$contents = file_get_contents($log);
	preg_match_all('/NWD_DIAGNOSTIC (\{[^\r\n]+\})/', $contents, $matches);
	diagnosticCheck(count($matches[1]) === 4, 'one native log record per server response');
	$events = array_map(function ($line) {
		return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
	}, $matches[1]);
	diagnosticCheck(array_column($events, 'operation') === array('api.dispatch','api.bootstrap','image.read','panel.unknown'), 'native operation markers');
	diagnosticCheck(array_column($events, 'status') === array(502,503,503,503), 'native HTTP status markers');
	diagnosticCheck(array_column($events, 'kind') === array('service','service','runtime','runtime'), 'native classification markers');
	diagnosticCheck(strpos($contents, 'fixture-secret-only') === false && strpos($contents, 'Фотобанк') === false
		&& strpos($contents, '@anonymous') === false && strpos($contents, 'Authorization:') === false
		&& strpos($contents, 'private_field') === false, 'no raw errors or secret-shaped values in actual log');
} finally {
	ini_set('error_log', $previousLog === false ? '' : $previousLog);
	unlink($log);
	restore_error_handler();
}
echo 'PANEL_DIAGNOSTICS_OK='.$checks.PHP_EOL;
