<?php
/** Seed a disposable, empty MySQL database for the CI integration checks. */
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
$root = dirname(__DIR__);
$url = parse_url((string) getenv('NWD_DB_URL'));
$config = $root.'/config.php';
$example = $root.'/config.example.php';

// No application database is allowed. A fixture is never an updater or cleanup tool.
if (getenv('NWD_QUALITY_DB') !== '1' || getenv('NWD_LOCAL') !== '1'
    || !is_array($url) || ($url['scheme'] ?? '') !== 'mysqli'
    || ($url['host'] ?? '') !== '127.0.0.1' || ($url['user'] ?? '') !== 'nwd_quality'
    || ($url['path'] ?? '') !== '/nwd_quality_gate' || empty($url['port'])
    || empty($url['pass']) || isset($url['query']) || isset($url['fragment'])
    || !is_file($config) || is_link($config)
    || hash_file('sha256', $config) !== hash_file('sha256', $example)) {
	fwrite(STDERR, "QUALITY_DB_REFUSED: use the disposable quality-gate service and unmodified example config.\n");
	exit(2);
}

define('DIAFAN', true);
define('NWD_PANEL', true);
define('ABSOLUTE_PATH', $root.'/');
require_once ABSOLUTE_PATH.'redaktsiya/lib/db.php';
require_once ABSOLUTE_PATH.'redaktsiya/lib/article_repository.php';
require_once ABSOLUTE_PATH.'redaktsiya/lib/document_views.php';
require_once ABSOLUTE_PATH.'custom/energo/themes/document_library.php';

try {
	$db = panelDb();
	if (panelRow('SELECT DATABASE() AS name')['name'] !== 'nwd_quality_gate'
	    || DB_PREFIX !== 'diafan_' || panelRows('SHOW TABLES')) {
		throw new RuntimeException('Fixture must start in an empty nwd_quality_gate database.');
	}
	// Deliberately minimal native-schema fixture, not a copy of the site database.
	$db->query('CREATE TABLE '.panelTable('languages').' (id INT PRIMARY KEY, base_site TINYINT NOT NULL) ENGINE=InnoDB');
	$db->query('CREATE TABLE '.panelTable('site').' (
	    id INT PRIMARY KEY, act1 TINYINT NOT NULL, trash TINYINT NOT NULL,
	    access INT NOT NULL, date_start INT NOT NULL, date_finish INT NOT NULL
	) ENGINE=InnoDB');
	$db->query('CREATE TABLE '.panelTable('rewrite').' (
	    element_id INT NOT NULL, module_name VARCHAR(32) NOT NULL,
	    element_type VARCHAR(32) NOT NULL, rewrite VARCHAR(255) NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
	$db->query('CREATE TABLE '.panelTable('panel_article').' (
	    id CHAR(36) PRIMARY KEY, site_id INT NULL UNIQUE, slug VARCHAR(75) NOT NULL UNIQUE,
	    title VARCHAR(240) NOT NULL, status VARCHAR(12) NOT NULL,
	    deleted TINYINT NOT NULL, revision INT NOT NULL, updated_at INT NOT NULL,
	    published_at INT NULL, payload MEDIUMTEXT NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
	panelQuery('INSERT INTO '.panelTable('languages').' VALUES (1,1)');
	$now = time();
	// Two public articles; the others must stay outside the document catalog and view API.
	$rows = array(
		array('iot', 'Инструкция по охране труда для электромонтёра', 'published', 1, 0, 0, 0, 0, true),
		array('job', 'Должностная инструкция электромонтёра', 'published', 1, 0, 0, 0, 0, true),
		array('restricted', 'Инструкция по охране труда закрытая', 'published', 1, 0, 1, 0, 0, true),
		array('draft', 'Инструкция по охране труда черновик', 'draft', 1, 0, 0, 0, 0, true),
		array('hidden', 'Инструкция по охране труда скрытая', 'published', 0, 0, 0, 0, 0, true),
		array('expired', 'Инструкция по охране труда просроченная', 'published', 1, 0, 0, 0, $now-60, true),
		array('route-missing', 'Инструкция по охране труда без адреса', 'published', 1, 0, 0, 0, 0, false),
		array('future', 'Инструкция по охране труда будущая', 'published', 1, 0, 0, $now+3600, 0, true),
		array('trashed', 'Инструкция по охране труда в корзине CMS', 'published', 1, 1, 0, 0, 0, true),
		array('deleted', 'Инструкция по охране труда удалённая из редакции', 'published', 1, 0, 0, 0, 0, true),
		array('future-published', 'Инструкция по охране труда с будущей датой публикации', 'published', 1, 0, 0, 0, 0, true),
		array('wrong-route', 'Инструкция по охране труда с неверным адресом', 'published', 1, 0, 0, 0, 0, true),
	);
	foreach ($rows as $i => $row) {
		list($slug, $title, $status, $active, $trash, $access, $start, $finish, $route) = $row;
		$id = $i + 1;
		$article = sprintf('00000000-0000-4000-8000-%012d', $id);
		$document = sprintf('%032x', $id);
		$content = '<section data-nwd-document="1" data-nwd-id="'.$document.'" data-title="'.panelHtml($title).'"><p>Синтетический образец.</p></section>';
		panelQuery('INSERT INTO '.panelTable('site').' VALUES (?,?,?,?,?,?)',
		    array($id, $active, $trash, $access, $start, $finish));
		panelQuery('INSERT INTO '.panelTable('panel_article').' VALUES (?,?,?,?,?,?,?,?,?,?)',
		    array($article, $id, $slug, $title, $status, $slug==='deleted'?1:0, 1, $now-60, $slug==='future-published'?$now+3600:$now-60+$i, panelJson(array('content'=>$content))));
		if ($route) {
			panelQuery('INSERT INTO '.panelTable('rewrite').' VALUES (?, ?, ?, ?)',
			    array($id, 'site', 'element', $slug==='wrong-route'?'legacy/'.$slug:'articles/'.$slug));
		}
	}
	// Both repository reads must enforce the same public scope. Metadata must
	// not transfer the article body, even when requested IDs include hidden rows.
	$repository = new NwdDocumentLibraryRepository($now);
	$metadata = $repository->metadata();
	if (array_column($metadata, 'slug') !== array('job', 'iot')) {
		throw new RuntimeException('Unexpected public catalog metadata order or visibility.');
	}
	$metadataById = array_column($metadata, null, 'id');
	foreach ($metadata as $row) {
		if (array_key_exists('payload', $row)) {
			throw new RuntimeException('Catalog metadata transferred an article payload.');
		}
	}
	$requestedIds = array();
	foreach ($rows as $i => $unused) {
		$requestedIds[] = sprintf('00000000-0000-4000-8000-%012d', $i + 1);
	}
	$payloads = $repository->payloads($requestedIds);
	$payloadIds = array_column($payloads, 'id');
	$expectedIds = array_keys($metadataById);
	sort($payloadIds);
	sort($expectedIds);
	if ($payloadIds !== $expectedIds || $repository->payloads(array()) !== array()) {
		throw new RuntimeException('Catalog payload selection differs from public metadata.');
	}
	foreach ($payloads as $row) {
		if (!isset($row['payload']) || !is_string($row['payload'])) {
			throw new RuntimeException('Catalog payload was not loaded.');
		}
		unset($row['payload']);
		if ($row !== $metadataById[$row['id']]) {
			throw new RuntimeException('Catalog metadata and loaded revision differ.');
		}
	}
	// Change access only in this disposable fixture after the metadata read.
	// A stale list of requested IDs may never bypass the second visibility check.
	panelQuery('UPDATE '.panelTable('site').' SET access=1 WHERE id=?', array(2));
	try {
		if (array_column($repository->payloads($expectedIds), 'slug') !== array('iot')) {
			throw new RuntimeException('Catalog payload selection ignored a visibility change.');
		}
	} finally {
		panelQuery('UPDATE '.panelTable('site').' SET access=0 WHERE id=?', array(2));
	}
	echo "LIBRARY_REPOSITORY_FIXTURE_OK\n";

	$documents = NwdDocumentLibrary::all();
	$types = array_column($documents, 'type');
	sort($types);
	if ($types !== array('iot', 'job')) {
		throw new RuntimeException('Expected exactly two public fixture documents.');
	}
	foreach ($rows as $i => $row) {
		$id = $i + 1;
		$pair = array('article'=>sprintf('00000000-0000-4000-8000-%012d', $id), 'document'=>sprintf('%032x', $id));
		$expected = in_array($row[0], array('iot', 'job'), true);
		if (panelDocumentViewsIsPublic($pair, $now) !== $expected) {
			throw new RuntimeException('Unexpected document visibility in the view API.');
		}
	}
	// Verify the claim against real InnoDB uniqueness and row locks.
	$articleTable = panelTable('panel_article');
	$slugTable = panelTable('panel_slug');
	$stateTable = panelTable('panel_state');
	$db->query("CREATE TABLE $slugTable (slug VARCHAR(75) PRIMARY KEY, article_id CHAR(36) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	$db->query("CREATE TABLE $stateTable (id TINYINT PRIMARY KEY, journal_id INT NULL) ENGINE=InnoDB");
	panelQuery("INSERT INTO $stateTable VALUES (1,1)");
	$deletedId = '00000000-0000-4000-8000-000000000101';
	$newId = '00000000-0000-4000-8000-000000000102';
	$draftSlug = 'fixture-deleted-draft';
	$archiveSlug = '~deleted-'.$deletedId;
	$oldPayload = panelJson(array('slug'=>$draftSlug,'content'=>'Fixture'));
	panelQuery("INSERT INTO $articleTable VALUES (?,?,?,?,?,?,?,?,?,?)",
	    array($deletedId,null,$draftSlug,'Deleted fixture','draft',1,2,$now,null,$oldPayload));
	panelQuery("INSERT INTO $slugTable VALUES (?,?)",array($draftSlug,$deletedId));
	$claim = function () use ($draftSlug,$newId) {
		if (!panelArticleLockState() || !panelArticleClaimSlug($draftSlug,$newId)) {
			throw new RuntimeException('Expected to claim a deleted draft in MySQL.');
		}
	};
	$checkOld = function ($slug) use ($articleTable,$deletedId,$oldPayload) {
		$row = panelRow("SELECT * FROM $articleTable WHERE id=?",array($deletedId));
		if (!$row || $row['slug'] !== $slug || (int)$row['deleted'] !== 1 || (int)$row['revision'] !== 2 ||
		    $row['published_at'] !== null || $row['site_id'] !== null || $row['payload'] !== $oldPayload) {
			throw new RuntimeException('Deleted fixture changed unexpectedly.');
		}
	};
	$rollbackSentinel = new RuntimeException('fixture rollback');
	try {
		panelTransaction(function () use ($claim,$checkOld,$archiveSlug,$rollbackSentinel) {
			$claim();
			$checkOld($archiveSlug);
			throw $rollbackSentinel;
		});
		throw new RuntimeException('Rollback sentinel was lost.');
	} catch (RuntimeException $error) {
		if ($error !== $rollbackSentinel) { throw $error; }
	}
	$checkOld($draftSlug);
	if ((panelRow("SELECT article_id FROM $slugTable WHERE slug=?",array($draftSlug))['article_id'] ?? null) !== $deletedId) {
		throw new RuntimeException('Alias was not restored by rollback.');
	}
	panelTransaction(function () use ($claim,$articleTable,$draftSlug,$newId,$now) {
		$claim();
		panelQuery("INSERT INTO $articleTable VALUES (?,?,?,?,?,?,?,?,?,?)",
		    array($newId,null,$draftSlug,'New fixture','draft',0,1,$now,null,'{}'));
		panelArticleRememberSlug($draftSlug,$newId);
	});
	$checkOld($archiveSlug);
	if ((panelRow("SELECT article_id FROM $slugTable WHERE slug=?",array($draftSlug))['article_id'] ?? null) !== $newId) {
		throw new RuntimeException('Alias was not assigned to the new draft.');
	}
	panelTransaction(function () use ($draftSlug,$deletedId) {
		panelArticleLockState();
		if (panelArticleClaimSlug($draftSlug,$deletedId) || panelArticleClaimSlug('job',$deletedId) ||
		    panelArticleClaimSlug('deleted',$deletedId)) {
			throw new RuntimeException('MySQL claim failed to protect active or previously published articles.');
		}
	});
	echo "ARTICLE_DRAFT_SLUG_MYSQL_OK\n";
	echo "QUALITY_DB_FIXTURE_OK=2\n";
} catch (Throwable $e) {
	// No config, database connection string or SQL payload in CI logs.
	fwrite(STDERR, 'QUALITY_DB_FIXTURE_FAILED: '.get_class($e).' code='.(int)$e->getCode()."\n");
	exit(1);
}
