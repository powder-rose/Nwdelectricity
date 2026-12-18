<?php
if (!defined('NWD_PANEL')) {
	http_response_code(404);
	exit;
}

// The diagnostic schema contains only fixed categories and bounded integers.
// Never serialize a Throwable, its message, trace, custom class name,
// request metadata or application data.
function nwdPanelDiagnosticEvent($operation, $status, Throwable $error) {
	if (!is_int($status) || $status < 500 || $status > 599) {
		return null;
	}
	$operations = array(
		'api.bootstrap', 'api.auth', 'api.input', 'api.dispatch', 'api.response',
		'page.session', 'page.reports', 'image.read',
	);
	if (!in_array($operation, $operations, true)) {
		$operation = 'panel.unknown';
	}

	$dbCode = null;
	if ($error instanceof PanelError) {
		$kind = 'service';
	} elseif ($error instanceof mysqli_sql_exception) {
		$kind = 'database';
		$code = $error->getCode();
		if (is_int($code) && $code >= 0 && $code <= 65535) {
			$dbCode = $code;
		}
	} elseif ($error instanceof JsonException) {
		$kind = 'json';
	} elseif ($error instanceof TypeError) {
		$kind = 'type';
	} elseif ($error instanceof ErrorException) {
		$kind = 'php_warning';
	} elseif ($error instanceof Error) {
		$kind = 'php_error';
	} elseif ($error instanceof LogicException) {
		$kind = 'logic';
	} elseif ($error instanceof RuntimeException) {
		$kind = 'runtime';
	} else {
		$kind = 'other';
	}

	return array(
		'v' => 1,
		'event' => 'http.failure',
		'component' => 'panel',
		'operation' => $operation,
		'status' => $status,
		'kind' => $kind,
		'dbCode' => $dbCode,
	);
}

// Report to the existing PHP error-log destination. Logging cannot replace
// the original HTTP response. The optional writer is for isolated tests;
// normal callers always use PHP's configured destination.
function nwdPanelDiagnosticReport($operation, $status, Throwable $error, ?callable $writer = null) {
	try {
		$event = nwdPanelDiagnosticEvent($operation, $status, $error);
		if ($event === null) {
			return false;
		}
		$line = 'NWD_DIAGNOSTIC '.json_encode($event, JSON_THROW_ON_ERROR);
		return $writer === null ? @error_log($line) : $writer($line) === true;
	} catch (Throwable $loggingError) {
		// Best effort only: no recursion, raw error fallback or response output.
		return false;
	}
}
