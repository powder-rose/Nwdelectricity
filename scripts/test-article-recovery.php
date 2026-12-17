<?php
// Offline test of the read-only request-ID lookup; never connects to a DB.
define('NWD_PANEL', true);
require __DIR__.'/../redaktsiya/lib/articles.php';
function panelFail($message, $code = 400) { throw new RuntimeException($message, $code); }
function panelTable($name) { return $name; }
function panelDocumentEditorHtml($content, $editing) { return $content; }
function panelScheduleRow($id) { return null; }
function panelScheduleRecord($row) { return null; }
function panelRow($sql, array $values) {
	global $fixture, $queries;
	$queries++;
	if ($sql !== 'SELECT * FROM panel_article WHERE request_id=? AND deleted=0') {
		throw new RuntimeException('Unexpected query');
	}
	foreach ($fixture as $row) {
		if (!$row['deleted'] && $row['request_id'] === $values[0]) { return $row; }
	}
	return null;
}
function recoveryCheck($condition, $message) {
	global $passed;
	if (!$condition) { throw new RuntimeException($message); }
	$passed++;
}

$passed = 0;
$queries = 0;
$first = '00000000-0000-4000-8000-000000000001';
$deleted = '00000000-0000-4000-8000-000000000002';
$absent = '00000000-0000-4000-8000-000000000003';
$fixture = array(
	array('request_id'=>$first, 'id'=>$absent, 'revision'=>3, 'deleted'=>0,
		'created_at'=>1, 'updated_at'=>2, 'published_at'=>null,
		'payload'=>'{"title":"Test","content":"<p>Text</p>"}'),
	array('request_id'=>$deleted, 'deleted'=>1),
);
$result = panelArticleByRequest($first);
recoveryCheck($result['id'] === $absent && $result['revision'] === 3, 'same creation identity');
recoveryCheck($result['content'] === '<p>Text</p>', 'return authoritative editor content');
recoveryCheck(panelArticleByRequest($deleted) === null, 'deleted records not exposed');
recoveryCheck(panelArticleByRequest($absent) === null, 'missing request is not an article');
$before = $queries;
foreach (array('', 'not-a-uuid', array($first)) as $invalid) {
	try {
		panelArticleByRequest($invalid);
		throw new RuntimeException('invalid key accepted');
	} catch (RuntimeException $error) {
		recoveryCheck($error->getCode() === 400, 'reject invalid request key');
	}
}
recoveryCheck($queries === $before, 'invalid keys never query database');
echo 'ARTICLE_RECOVERY_OK='.$passed.PHP_EOL;
