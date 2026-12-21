<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// One isolated contract scenario. No CMS, config.php, network or real database.
define('NWD_PANEL', true);
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE panel_state (id INTEGER PRIMARY KEY, journal_id INTEGER);
	INSERT INTO panel_state VALUES (1,10);
	CREATE TABLE panel_article (id TEXT PRIMARY KEY, request_id TEXT UNIQUE, request_hash TEXT, payload TEXT, title TEXT, category TEXT, slug TEXT UNIQUE, status TEXT, revision INTEGER, site_id INTEGER UNIQUE, created_at INTEGER, updated_at INTEGER, published_at INTEGER, deleted INTEGER DEFAULT 0);
	CREATE TABLE panel_slug (slug TEXT PRIMARY KEY, article_id TEXT);
	CREATE TABLE panel_image (id TEXT PRIMARY KEY);
	CREATE TABLE panel_image_ref (image_id TEXT, article_id TEXT, PRIMARY KEY(image_id,article_id));
	INSERT INTO panel_image VALUES ("image-fixture");');

class PanelError extends RuntimeException {}
function panelFail($message, $code = 400) { throw new PanelError($message,$code); }
function panelTable($name) { return '`'.$name.'`'; }
function panelJson($value) { return json_encode($value,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
function panelQuery($sql, array $values = array()) {
	global $db;
	// SQLite cannot implement MySQL row locks. Test mutation/rollback semantics
	// with equivalent SQL, not concurrent locking or a real CMS publication.
	$sql = preg_replace('/ FOR UPDATE$/D','',$sql);
	if (preg_match('/^INSERT INTO (`\w+`) SET (.+)$/D',$sql,$match)) {
		$columns = $expressions = array();
		foreach (explode(',',$match[2]) as $assignment) {
			list($column,$expression) = explode('=',$assignment,2);
			if (!preg_match('/^\w+$/D',$column) || !in_array($expression,array('?','1'),true)) {
				throw new RuntimeException('Unexpected INSERT SET expression');
			}
			$columns[] = $column;
			$expressions[] = $expression;
		}
		$sql = 'INSERT INTO '.$match[1].' ('.implode(',',$columns).') VALUES ('.implode(',',$expressions).')';
	}
	$stmt = $db->prepare($sql);
	$stmt->execute($values);
	return $stmt;
}
function panelRow($sql, array $values = array()) { return panelQuery($sql,$values)->fetch(PDO::FETCH_ASSOC) ?: null; }
function panelRows($sql, array $values = array()) { return panelQuery($sql,$values)->fetchAll(PDO::FETCH_ASSOC); }
function panelTransaction(callable $work) {
	global $db;
	$db->beginTransaction();
	try {
		$result = $work();
		$db->commit();
		return $result;
	} catch (Throwable $e) {
		$db->rollBack();
		throw $e;
	}
}

// Stub only the existing content, scheduling and CMS adapters.
function panelForm(array $input, array &$images, $preview = false) {
	$images = array_fill_keys($input['fixtureImages'] ?? array(),true);
	unset($input['fixtureImages']);
	return $input;
}
function panelDocumentEditorHtml($content, $editing) { return $content; }
function panelSlug($title) { return strtolower(str_replace(' ','-',$title)); }
function panelRouteTaken($route, $siteId) {
	global $fixtureBlockedRoutes;
	return $route === 'articles/native-page' || in_array($route,$fixtureBlockedRoutes ?? array(),true);
}
function panelScheduleRow($id) { return null; }
function panelScheduleRecord($schedule) { return null; }
function panelScheduleNext(array $form, $old, $delete, array $input) { return null; }
function panelScheduleStore($id, $schedule) {}
function panelScheduleFinish($id) {
	global $db;
	if ($db->inTransaction()) { throw new RuntimeException('Schedule completion inside transaction'); }
}
function panelPublish(array $form, $siteId, $publishedAt, $state) {
	global $db;
	if (!$db->inTransaction()) { throw new RuntimeException('CMS publication outside transaction'); }
	return $siteId ?: ($form['status'] === 'published' ? 100 : null);
}
function panelRefreshJournal($id) {
	global $db,$failJournal;
	if (!$db->inTransaction()) { throw new RuntimeException('Journal update outside transaction'); }
	if ($failJournal) { throw new RuntimeException('journal fixture failure'); }
}
function panelScheduleCache() {
	global $db,$failCache,$cacheCalls;
	if ($db->inTransaction()) { throw new RuntimeException('Cache invalidation inside transaction'); }
	$cacheCalls++;
	if ($failCache) { throw new RuntimeException('cache fixture failure'); }
}

require __DIR__.'/../redaktsiya/lib/articles.php';
require __DIR__.'/../redaktsiya/lib/api_routes.php';

$checks = 0;
$cacheCalls = 0;
$failJournal = false;
$failCache = false;
function serviceCheck($condition, $name) {
	global $checks;
	if (!$condition) { throw new RuntimeException($name); }
	$checks++;
}
function serviceFailure(callable $work, $code, $message) {
	try {
		$work();
		throw new LogicException('Expected failure was not raised');
	} catch (RuntimeException $error) {
		serviceCheck($error->getCode() === $code && $error->getMessage() === $message, 'Unexpected failure: '.$error->getMessage());
	}
}
function fixtureRequestId($n) { return '00000000-0000-4000-8000-'.str_pad((string)$n,12,'0',STR_PAD_LEFT); }
function route($method, $id = '', array $input = array(), $resource = 'articles', array $query = array()) {
	return panelApiDispatch($method,array('resource'=>$resource,'id'=>$id)+$query,$input);
}

// Route all diagnostic records to a disposable, process-local file.
$diagnosticLog = tempnam(sys_get_temp_dir(),'nwd-article-diag-');
if ($diagnosticLog === false || ini_set('error_log',$diagnosticLog) === false) { throw new RuntimeException('Cannot redirect diagnostic log'); }
register_shutdown_function(function() use ($diagnosticLog) { unlink($diagnosticLog); });

$form = array('title'=>'Example article','slug'=>'','content'=>'<p>Text</p>','category'=>'Test','status'=>'draft');
$request = array('form'=>$form,'requestId'=>fixtureRequestId(1));
$created = route('POST','',$request);
$id = $created['article']['id'];
serviceCheck($created['ok'] && $created['article']['slug'] === 'example-article' && $created['article']['revision'] === 1,'Create returns initial revision and generated slug');
serviceCheck(route('POST','',$request) === $created && count(panelRows('SELECT id FROM panel_article')) === 1,'Repeated creation returns same article');
serviceCheck(route('GET',fixtureRequestId(1),array(),'article-save-status')['article'] === $created['article'],'Recovery uses request identity');
$changedRequest = $request;
$changedRequest['form']['title'] = 'Different';
serviceFailure(function() use ($changedRequest) { route('POST','',$changedRequest); },409,'Данные повторного сохранения изменились.');

$second = route('POST','',array('form'=>$form,'requestId'=>fixtureRequestId(2)))['article'];
serviceCheck($second['slug'] === 'example-article-2' && $second['id'] !== $id,'Implicit slug collision gets suffix');
$update = array('form'=>array_replace($form,array('slug'=>'revised','fixtureImages'=>array('image-fixture'))),'revision'=>1);
$edited = route('PUT',$id,$update)['article'];
serviceCheck($edited['revision'] === 2 && $edited['slug'] === 'revised' &&
	count(panelRows('SELECT slug FROM panel_slug WHERE article_id=?',array($id))) === 2 &&
	count(panelRows('SELECT image_id FROM panel_image_ref WHERE article_id=?',array($id))) === 1,'Update preserves alias history and image references');
serviceFailure(function() use ($id,$update) { route('PUT',$id,$update); },409,'Статья уже изменена. Откройте актуальную версию в другой вкладке.');
$conflict = array('form'=>array_replace($form,array('slug'=>'native-page')),'revision'=>2);
serviceFailure(function() use ($id,$conflict) { route('PUT',$id,$conflict); },409,'Такой адрес уже занят. Выберите другой.');

$publish = array('form'=>array_replace($form,array('slug'=>'revised','status'=>'published')),'revision'=>2);
$failJournal = true;
serviceFailure(function() use ($id,$publish) { route('PUT',$id,$publish); },0,'journal fixture failure');
$failJournal = false;
serviceCheck(route('GET',$id)['article']['revision'] === 2 &&
	count(panelRows('SELECT image_id FROM panel_image_ref WHERE article_id=?',array($id))) === 1,'Failure in transaction rolls back article and references');

$failCache = true;
serviceFailure(function() use ($id,$publish) { route('PUT',$id,$publish); },0,'cache fixture failure');
$failCache = false;
$published = route('GET',$id)['article'];
serviceCheck($published['revision'] === 3 && $published['status'] === 'published' && $published['publishedAt'] !== null && $cacheCalls === 1,'Post-commit cache failure does not roll back saved article');

serviceCheck(route('DELETE',$id,array(),'articles',array('revision'=>3)) === array('ok'=>true) &&
	route('GET',fixtureRequestId(1),array(),'article-save-status')['article'] === null &&
	$cacheCalls === 2,'Soft-deleted published article is hidden and invalidates cache');
serviceFailure(function() use ($request) { route('POST','',$request); },409,'Данные повторного сохранения изменились.');
serviceFailure(function() use ($id) { route('GET',$id); },404,'Статья не найдена.');
serviceFailure(function() { route('GET','',array(),'unknown'); },404,'Адрес не найден.');
serviceFailure(function() use ($second) { route('PATCH',$second['id']); },405,'Метод недоступен.');

$logText = file_get_contents($diagnosticLog);
preg_match_all('/NWD_DIAGNOSTIC (\{[^\r\n]+\})/', $logText, $matches);
$events = array_map(function ($line) {
    return json_decode($line,true,512,JSON_THROW_ON_ERROR);
}, $matches[1]);
serviceCheck(array_column($events,'operation') === array('articles.transaction','articles.post_commit_cache'),
    'Only transaction and confirmed post-commit failures are logged, not expected 4xx');
foreach ($events as $event) {
    serviceCheck($event['event'] === 'operation.failure' && $event['component'] === 'articles' &&
        $event['status'] === null && $event['kind'] === 'runtime' && $event['dbCode'] === null,
        'Article failures do not imply an HTTP status or confirmed rollback');
}
serviceCheck(strpos($logText,'journal fixture failure') === false && strpos($logText,'cache fixture failure') === false,
    'Original exception messages are absent from actual log');
// A deleted never-published draft may give up its address, but the
// original request identity and payload must remain an immutable tombstone.
function slugRequest($n, $slug, array $fields = array()) {
	global $form;
	return array('form'=>array_replace($form,array('slug'=>$slug),$fields),'requestId'=>fixtureRequestId($n));
}
function slugOwner($slug) {
	return panelRow('SELECT article_id FROM panel_slug WHERE slug=?',array($slug))['article_id'] ?? null;
}
function slugRow($id) {
	return panelRow('SELECT * FROM panel_article WHERE id=?',array($id));
}
function slugDelete($article) {
	route('DELETE',$article['id'],array(),'articles',array('revision'=>$article['revision']));
}
function slugConflict(array $input) {
	serviceFailure(function() use ($input) { route('POST','',$input); },409,'Такой адрес уже занят. Выберите другой.');
}

$oldRequest = slugRequest(10,'reusable-draft');
$draft = route('POST','',$oldRequest)['article'];
slugConflict(slugRequest(11,'reusable-draft'));
slugDelete($draft);
$deletedRow = slugRow($draft['id']);
serviceCheck((int)$deletedRow['deleted'] === 1 && $deletedRow['site_id'] === null &&
	$deletedRow['published_at'] === null && slugOwner('reusable-draft') === $draft['id'],
	'Deletion preserves the unpublished draft until its address is requested');

// Reclamation must roll back if subsequent validation fails.
$replacementRequest = slugRequest(11,'reusable-draft');
$invalid = slugRequest(11,'reusable-draft',array('fixtureImages'=>array('missing')));
serviceFailure(function() use ($invalid) { route('POST','',$invalid); },400,'Загруженное изображение не найдено.');
serviceCheck(slugRow($draft['id']) === $deletedRow && slugOwner('reusable-draft') === $draft['id'],
	'Failed creation preserves both original reservations');

$replacement = route('POST','',$replacementRequest)['article'];
serviceCheck($replacement['id'] !== $draft['id'] && $replacement['slug'] === 'reusable-draft' &&
	slugOwner('reusable-draft') === $replacement['id'] &&
	slugRow($draft['id']) === array_replace($deletedRow,array('slug'=>'~deleted-'.$draft['id'])),
	'Reuse keeps old request, revision, payload and deletion history while moving the address');
serviceCheck(route('POST','',$replacementRequest)['article'] === $replacement &&
	route('GET',fixtureRequestId(10),array(),'article-save-status')['article'] === null,
	'New request is idempotent and deleted request remains hidden');
serviceFailure(function() use ($oldRequest) { route('POST','',$oldRequest); },409,'Данные повторного сохранения изменились.');
slugConflict(slugRequest(12,'reusable-draft'));
slugDelete($replacement);
$third = route('POST','',slugRequest(12,'reusable-draft'))['article'];
serviceCheck($third['slug'] === 'reusable-draft' && slugOwner('reusable-draft') === $third['id'] &&
	slugRow($replacement['id'])['slug'] === '~deleted-'.$replacement['id'],
	'Repeated delete and reuse preserves each archived record');

// An old alias and a current address may be reclaimed independently.
$renamed = route('POST','',slugRequest(13,'draft-old-alias'))['article'];
$renamed = route('PUT',$renamed['id'],array('form'=>slugRequest(13,'draft-last-slug')['form'],'revision'=>1))['article'];
slugConflict(slugRequest(14,'draft-old-alias'));
slugDelete($renamed);
$renamedDeleted = slugRow($renamed['id']);
$aliasReplacement = route('POST','',slugRequest(14,'draft-old-alias'))['article'];
serviceCheck(slugOwner('draft-old-alias') === $aliasReplacement['id'] &&
	slugOwner('draft-last-slug') === $renamed['id'] && slugRow($renamed['id']) === $renamedDeleted,
	'Claiming an old alias does not release the current deleted slug');
$third = route('PUT',$third['id'],array('form'=>slugRequest(12,'draft-last-slug')['form'],'revision'=>$third['revision']))['article'];
serviceCheck($third['slug'] === 'draft-last-slug' && slugOwner('draft-last-slug') === $third['id'] &&
	slugOwner('reusable-draft') === $third['id'], 'An existing article may claim a deleted draft address');

// Generated slugs prefer an eligible deleted draft over numeric suffixes.
$implicitRequest = slugRequest(15,'',array('title'=>'Implicit reusable draft'));
$implicit = route('POST','',$implicitRequest)['article'];
slugDelete($implicit);
$generated = route('POST','',slugRequest(16,'',array('title'=>'Implicit reusable draft')))['article'];
serviceCheck($generated['slug'] === 'implicit-reusable-draft','Generated slug reuses deleted address without suffix');

// Both aliases of an article published in the first scenario stay reserved.
slugConflict(slugRequest(17,'example-article'));
slugConflict(slugRequest(18,'revised'));
slugConflict(slugRequest(19,'example-article-2'));
$linked = route('POST','',slugRequest(20,'linked-draft'))['article'];
slugDelete($linked);
panelQuery('UPDATE panel_article SET site_id=? WHERE id=?',array(200,$linked['id']));
slugConflict(slugRequest(21,'linked-draft'));
$dated = route('POST','',slugRequest(22,'dated-draft'))['article'];
slugDelete($dated);
panelQuery('UPDATE panel_article SET published_at=? WHERE id=?',array(time(),$dated['id']));
slugConflict(slugRequest(23,'dated-draft'));

// A native route/redirect acquired after deletion wins over reclamation.
$blocked = route('POST','',slugRequest(24,'blocked-draft'))['article'];
slugDelete($blocked);
$blockedDeleted = slugRow($blocked['id']);
$fixtureBlockedRoutes = array('articles/blocked-draft');
slugConflict(slugRequest(25,'blocked-draft'));
serviceCheck(slugOwner('blocked-draft') === $blocked['id'] && slugRow($blocked['id']) === $blockedDeleted,
	'CMS conflict leaves the deleted reservation unchanged');
$fixtureBlockedRoutes = array();

// A missing or inconsistent alias should not give away another record.
panelQuery('INSERT INTO panel_slug VALUES (?,?)',array('orphan-alias',fixtureRequestId(999)));
slugConflict(slugRequest(26,'orphan-alias'));
panelQuery('UPDATE panel_slug SET article_id=? WHERE slug=?',array($draft['id'],'blocked-draft'));
slugConflict(slugRequest(27,'blocked-draft'));
serviceCheck(slugRow($blocked['id']) === $blockedDeleted,'Disagreeing owners are not modified');
panelQuery('DELETE FROM panel_slug WHERE slug=?',array('blocked-draft'));
$noAlias = route('POST','',slugRequest(28,'blocked-draft'))['article'];
serviceCheck(slugOwner('blocked-draft') === $noAlias['id'] &&
	slugRow($blocked['id'])['slug'] === '~deleted-'.$blocked['id'],'Legacy deleted canonical slug needs no alias');
panelQuery('DELETE FROM panel_slug WHERE slug=?',array('blocked-draft'));
slugConflict(slugRequest(29,'blocked-draft'));

echo 'ARTICLE_DRAFT_SLUG_REUSE_OK'.PHP_EOL;
echo 'ARTICLE_SERVICE_OK='.$checks.PHP_EOL;
