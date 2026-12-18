<?php
if (!defined('NWD_PANEL') && !defined('DIAFAN')) {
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

	return nwdDiagnosticBuildEvent('http.failure', 'panel', $operation, $status, $error);
}

// Internal builder: callers must select their operation from a fixed allowlist.
function nwdDiagnosticBuildEvent($event, $component, $operation, $status, Throwable $error) {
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
		'event' => $event,
		'component' => $component,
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
		return nwdDiagnosticWrite(nwdPanelDiagnosticEvent($operation, $status, $error), $writer);
	} catch (Throwable $loggingError) {
		return false;
	}
}

function nwdDiagnosticWrite($event, ?callable $writer = null) {
	try {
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

// Additional NWD boundaries. Mode and component are fixed by the operation,
// never by a URL, a request field, a CRM response or exception details.
// A non-HTTP operation has status=null: it says nothing about the response.
function nwdComponentDiagnosticEvent($operation, $status, Throwable $error) {
	$http = array(
		'journal.article' => 'journal',
		'journal.list' => 'journal',
		'library.list' => 'library',
		'views.input' => 'views',
		'views.counts' => 'views',
		'views.visibility' => 'views',
		'views.increment' => 'views',
		'views.after_increment_response' => 'views',
		'traffic.input' => 'traffic',
		'traffic.record' => 'traffic',
		'traffic.after_record' => 'traffic',
	);
	$operations = array(
		'articles.transaction' => 'articles',
		'articles.post_commit_cache' => 'articles',
		'articles.post_commit_schedule' => 'articles',
		'articles.post_commit_read' => 'articles',
		'journal.profile_recent' => 'journal',
		'library.article_related' => 'library',
		'library.cache_write' => 'library',
		'views.after_increment' => 'views',
		'schedule.publish_transaction' => 'schedule',
		'schedule.post_commit' => 'schedule',
		'schedule.post_commit_cache' => 'schedule',
		'schedule.post_commit_settle' => 'schedule',
		'schedule.tick' => 'schedule',
		'schedule.worker' => 'schedule',
		'feedback.document_validation' => 'feedback',
		'feedback.service_validation' => 'feedback',
		'feedback.transaction' => 'feedback',
		'feedback.rollback' => 'feedback',
		'feedback.post_commit_mail' => 'feedback',
		'feedback.post_commit_crm_rejected' => 'feedback',
		'feedback.post_commit_crm' => 'feedback',
		'feedback.post_commit_sms' => 'feedback',
	);
	if (!is_string($operation)) {
		return null;
	}
	if ($status === null && isset($operations[$operation])) {
		return nwdDiagnosticBuildEvent('operation.failure', $operations[$operation], $operation, null, $error);
	}
	if (is_int($status) && $status >= 500 && $status <= 599 && isset($http[$operation])) {
		return nwdDiagnosticBuildEvent('http.failure', $http[$operation], $operation, $status, $error);
	}
	return null;
}

function nwdComponentDiagnosticReport($operation, $status, Throwable $error, ?callable $writer = null) {
	try {
		return nwdDiagnosticWrite(nwdComponentDiagnosticEvent($operation, $status, $error), $writer);
	} catch (Throwable $loggingError) {
		return false;
	}
}
