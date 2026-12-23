<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

const NWD_FILE_RELEASE_MANIFEST = 'tools/file-release/release.json';

// One-time migration: only the reviewed, existing files and exact baseline are allowed.
const NWD_PHP84_BASE = '7576613aa930919b6c52b51d4f57498d653f740c';
const NWD_PHP84_FILES = array(
	'adm/htmleditor/tinymce/plugins/filemanager/uploader/jupload.php',
	'adm/includes/init.php',
	'includes/404.php',
	'includes/cache/cache.files.php',
	'includes/core.php',
	'includes/database/database.mysqli.php',
	'includes/developer.php',
	'includes/image.php',
	'includes/init.php',
	'includes/session.php',
	'modules/addons/admin/addons.admin.php',
	'modules/languages/languages.inc.php',
	'modules/menu/menu.model.php',
	'modules/site/site.inc.php',
	'plugins/PHPExcel.php',
	'plugins/PHPExcel/Calculation.php',
	'plugins/PHPExcel/Calculation/Engineering.php',
	'plugins/PHPExcel/Calculation/FormulaParser.php',
	'plugins/PHPExcel/Calculation/Functions.php',
	'plugins/PHPExcel/Calculation/LookupRef.php',
	'plugins/PHPExcel/Calculation/TextData.php',
	'plugins/PHPExcel/Cell.php',
	'plugins/PHPExcel/Cell/DefaultValueBinder.php',
	'plugins/PHPExcel/Chart.php',
	'plugins/PHPExcel/Chart/Legend.php',
	'plugins/PHPExcel/Chart/PlotArea.php',
	'plugins/PHPExcel/Chart/Title.php',
	'plugins/PHPExcel/HashTable.php',
	'plugins/PHPExcel/NamedRange.php',
	'plugins/PHPExcel/Reader/Excel2003XML.php',
	'plugins/PHPExcel/Reader/Excel5.php',
	'plugins/PHPExcel/Reader/Excel5/Escher.php',
	'plugins/PHPExcel/Reader/SYLK.php',
	'plugins/PHPExcel/ReferenceHelper.php',
	'plugins/PHPExcel/RichText.php',
	'plugins/PHPExcel/RichText/Run.php',
	'plugins/PHPExcel/Shared/Drawing.php',
	'plugins/PHPExcel/Shared/Font.php',
	'plugins/PHPExcel/Shared/OLE.php',
	'plugins/PHPExcel/Shared/OLE/PPS/Root.php',
	'plugins/PHPExcel/Shared/OLERead.php',
	'plugins/PHPExcel/Shared/String.php',
	'plugins/PHPExcel/Shared/ZipStreamWrapper.php',
	'plugins/PHPExcel/Shared/trend/trendClass.php',
	'plugins/PHPExcel/Style/Border.php',
	'plugins/PHPExcel/Style/Conditional.php',
	'plugins/PHPExcel/Style/Fill.php',
	'plugins/PHPExcel/Style/Font.php',
	'plugins/PHPExcel/Worksheet.php',
	'plugins/PHPExcel/Worksheet/AutoFilter.php',
	'plugins/PHPExcel/Worksheet/AutoFilter/Column.php',
	'plugins/PHPExcel/Worksheet/AutoFilter/Column/Rule.php',
	'plugins/PHPExcel/Worksheet/BaseDrawing.php',
	'plugins/PHPExcel/Worksheet/Column.php',
	'plugins/PHPExcel/Worksheet/ColumnCellIterator.php',
	'plugins/PHPExcel/Worksheet/ColumnIterator.php',
	'plugins/PHPExcel/Worksheet/Drawing/Shadow.php',
	'plugins/PHPExcel/Worksheet/HeaderFooter.php',
	'plugins/PHPExcel/Worksheet/Row.php',
	'plugins/PHPExcel/Worksheet/RowCellIterator.php',
	'plugins/PHPExcel/WorksheetIterator.php',
	'plugins/PHPExcel/Writer/Excel2007.php',
	'plugins/PHPExcel/Writer/Excel2007/Chart.php',
	'plugins/PHPExcel/Writer/Excel2007/Comments.php',
	'plugins/PHPExcel/Writer/Excel2007/ContentTypes.php',
	'plugins/PHPExcel/Writer/Excel2007/DocProps.php',
	'plugins/PHPExcel/Writer/Excel2007/Drawing.php',
	'plugins/PHPExcel/Writer/Excel2007/Rels.php',
	'plugins/PHPExcel/Writer/Excel2007/RelsRibbon.php',
	'plugins/PHPExcel/Writer/Excel2007/RelsVBA.php',
	'plugins/PHPExcel/Writer/Excel2007/StringTable.php',
	'plugins/PHPExcel/Writer/Excel2007/Style.php',
	'plugins/PHPExcel/Writer/Excel2007/Theme.php',
	'plugins/PHPExcel/Writer/Excel2007/Workbook.php',
	'plugins/PHPExcel/Writer/Excel2007/Worksheet.php',
	'plugins/PHPExcel/Writer/Excel2007/WriterPart.php',
	'plugins/PHPExcel/Writer/Excel5.php',
	'plugins/PHPExcel/Writer/Excel5/Font.php',
	'plugins/PHPExcel/Writer/Excel5/Parser.php',
	'plugins/PHPExcel/Writer/Excel5/Workbook.php',
	'plugins/PHPExcel/Writer/Excel5/Worksheet.php',
	'plugins/PHPExcel/Writer/Excel5/Xf.php',
	'plugins/PHPExcel/Writer/OpenDocument.php',
	'plugins/PHPExcel/Writer/OpenDocument/Content.php',
	'plugins/PHPExcel/Writer/OpenDocument/Meta.php',
	'plugins/PHPExcel/Writer/OpenDocument/MetaInf.php',
	'plugins/PHPExcel/Writer/OpenDocument/Mimetype.php',
	'plugins/PHPExcel/Writer/OpenDocument/Settings.php',
	'plugins/PHPExcel/Writer/OpenDocument/Styles.php',
	'plugins/PHPExcel/Writer/OpenDocument/Thumbnails.php',
	'plugins/httprequest/httprequest.php',
	'plugins/idna.php',
	'plugins/kcaptcha/kcaptcha.php',
	'plugins/mobile_detect.php',
);
const NWD_PHP84_REVIEW_FILES = array(
	'scripts/check-phpexcel-runtime.php',
	'scripts/quality-gate-tests.json',
	'scripts/test-cms-admin-error.php',
	'scripts/test-cms-runtime-compatibility.php',
	'scripts/test-cms-session-runtime.php',
	'scripts/test-developer-runtime-syntax.php',
	'scripts/test-file-release.php',
	'tools/file-release/deploy-beget.sh',
	'tools/file-release/release.json',
	'tools/file-release/release.php',
);

function releaseRequire($condition, $message) {
	if (!$condition) { throw new RuntimeException($message); }
}

// One-time session-hardening migration, separate from ordinary file releases.
const NWD_CMS_SESSION_BASE = 'fac10b7489abc22f7fec662c899f8424d9000e6c';
const NWD_CMS_SESSION_FILES = array('includes/session.php','modules/users/users.inc.php');
const NWD_CMS_SESSION_REVIEW_FILES = array(
	'docs/ARCHITECTURE.md',
	'scripts/quality-gate-tests.json',
	'scripts/test-cms-session-runtime.php',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseCmsSessionScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_CMS_SESSION_BASE &&
		($manifest['files'] ?? null) === NWD_CMS_SESSION_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

// One-time follow-up to 16.2b: allow only the reviewed login repair.
const NWD_CMS_LOGIN_BASE = 'f85cd56697bcdac6757d6ae36027acfc0bf23b48';
const NWD_CMS_LOGIN_FILES = array('modules/users/users.inc.php');
const NWD_CMS_LOGIN_REVIEW_FILES = array(
	'scripts/test-cms-session-runtime.php',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseCmsLoginScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_CMS_LOGIN_BASE &&
		($manifest['files'] ?? null) === NWD_CMS_LOGIN_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

// One-time follow-up: report unavailable legacy update lookup without
// changing CMS authentication, licensing, or the ordinary release allowlist.
const NWD_CMS_UPDATE_BASE = 'fd81611774a10033ff9f7ab0ff1bb2100682236e';
const NWD_CMS_UPDATE_FILES = array('modules/update/admin/update.admin.action.php');
const NWD_CMS_UPDATE_REVIEW_FILES = array(
	'scripts/test-cms-session-runtime.php',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseCmsUpdateScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_CMS_UPDATE_BASE &&
		($manifest['files'] ?? null) === NWD_CMS_UPDATE_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

// One-time follow-up: repair legacy compression activated outside developer mode.
const NWD_CMS_MINIFY_BASE = 'c8edd07cfd60c44201783094cda84346917b3ac8';
const NWD_CMS_MINIFY_FILES = array('plugins/minify/php5.4/css.php','plugins/minify/php5.4/js.php');
const NWD_CMS_MINIFY_REVIEW_FILES = array(
	'scripts/test-cms-runtime-compatibility.php',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseCmsMinifyScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_CMS_MINIFY_BASE &&
		($manifest['files'] ?? null) === NWD_CMS_MINIFY_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

// Stage 16.4.2: a single reviewed root Apache rule migration.
// Configuration itself, other dotfiles and ordinary releases remain forbidden.
const NWD_WEB_ACCESS_BASE = 'e9d48f955c69a194e9bf680c5e1c9e3324784930';
const NWD_WEB_ACCESS_FILES = array('.htaccess');
const NWD_WEB_ACCESS_REVIEW_FILES = array(
	'docs/ARCHITECTURE.md',
	'scripts/quality-gate.py',
	'scripts/test-quality-gate.py',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseWebAccessScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_WEB_ACCESS_BASE &&
		($manifest['files'] ?? null) === NWD_WEB_ACCESS_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

// Stage 16.4.3: a separate, exact, single root header migration.
const NWD_SECURITY_HEADERS_BASE = '729e80a3604dd020904d55f1421382a2c89b8a45';
const NWD_SECURITY_HEADERS_FILES = array('.htaccess');
const NWD_SECURITY_HEADERS_REVIEW_FILES = array(
	'docs/ARCHITECTURE.md',
	'scripts/test-file-release.php',
	'tools/file-release/release.php',
	NWD_FILE_RELEASE_MANIFEST
);

function releaseSecurityHeadersScope(array $manifest) {
	return ($manifest['base'] ?? null) === NWD_SECURITY_HEADERS_BASE &&
		($manifest['files'] ?? null) === NWD_SECURITY_HEADERS_FILES &&
		($manifest['check']['type'] ?? null) === 'http-suite';
}

function releaseJson($path) {
	return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function releaseSaveJson($path, $value) {
	$bytes = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
	$temp = $path.'.tmp';
	releaseRequire(file_put_contents($temp, $bytes) === strlen($bytes) && rename($temp, $path), 'Cannot save release journal');
}

function releaseSha($value) {
	return is_string($value) && preg_match('/^[a-f0-9]{40}$/D', $value);
}

function releasePathAllowed($path) {
	if (!is_string($path) || !preg_match('~^(?:redaktsiya/|custom/energo/(?:themes|modules|includes|css|js|images|documents|fonts)/)[A-Za-z0-9_./-]+\.(?:php|css|js|svg|webp|png|jpe?g|gif|pdf|woff2?|ttf|ico)$~D', $path)) {
		return false;
	}
	foreach (explode('/', $path) as $part) {
		if ($part === '' || $part[0] === '.') { return false; }
	}
	return !in_array(strtolower(basename($path)), array('config.php','install.php','schema.php'), true);
}

// A suite may use only fixed GET probes on the existing public origin.
function releaseHttpCheck(array $check, $suite = false, $begetEnvScope = false) {
	$path = $check['path'] ?? null;
	$marker = $check['contains'] ?? null;
	$status = $check['status'] ?? null;
	// Beget's nginx already denies the exact /.env probe with 405 before
	// Apache. Only the two exact reviewed root migrations may expect that response.
	$begetEnvDenied = $begetEnvScope && $suite && $path === '/.env' &&
		($check['device'] ?? null) === 'desktop' && $status === 405 && $marker === '405';
	releaseRequire(count($check) === 4 && is_string($path) && preg_match('~^/(?!/)[A-Za-z0-9/_?&=.%+\-]*$~D', $path) && strpos($path,'..') === false
		&& (in_array($status, array(200,401,403,404), true) || $begetEnvDenied) && is_string($marker) && $marker !== '' && strlen($marker) <= 240 && !preg_match('/[\x00-\x1f\x7f]/', $marker), 'Invalid HTTP smoke check');
	releaseRequire($suite ? in_array($check['device'] ?? null,array('desktop','mobile'),true) : ($check['type'] ?? null) === 'http', 'Invalid HTTP smoke device');
}

function releaseManifest($value) {
	releaseRequire(is_array($value) && count($value) === 3 && releaseSha($value['base'] ?? null), 'Invalid release manifest/base');
	$files = $value['files'] ?? null;
	$check = $value['check'] ?? null;
	releaseRequire(is_array($check), 'Missing read-only smoke check');
	$type = $check['type'] ?? '';
	$php84 = $type === 'php-compatibility';
	$cmsSession = releaseCmsSessionScope($value);
	$cmsLogin = releaseCmsLoginScope($value);
	$cmsUpdate = releaseCmsUpdateScope($value);
	$cmsMinify = releaseCmsMinifyScope($value);
	$webAccess = releaseWebAccessScope($value);
	$securityHeaders = releaseSecurityHeadersScope($value);
	$scopedFiles = $php84 ? NWD_PHP84_FILES : ($cmsSession ? NWD_CMS_SESSION_FILES : ($cmsLogin ? NWD_CMS_LOGIN_FILES : ($cmsUpdate ? NWD_CMS_UPDATE_FILES : ($cmsMinify ? NWD_CMS_MINIFY_FILES : null))));
	if ($webAccess) { $scopedFiles = NWD_WEB_ACCESS_FILES; }
	if ($securityHeaders) { $scopedFiles = NWD_SECURITY_HEADERS_FILES; }
	$limit = $php84 ? count(NWD_PHP84_FILES) : 40;
	releaseRequire(is_array($files) && count($files) >= 1 && count($files) <= $limit && array_keys($files) === range(0,count($files)-1), 'Invalid ordered file list');
	$seen = array();
	foreach ($files as $path) {
		releaseRequire($scopedFiles !== null ? in_array($path,$scopedFiles,true) : releasePathAllowed($path), 'Path outside file-release allowlist');
		releaseRequire(!isset($seen[$path]), 'Duplicate release path');
		$seen[$path] = true;
	}
	if ($php84) {
		releaseRequire(count($check) === 1 && $value['base'] === NWD_PHP84_BASE && $files === NWD_PHP84_FILES, 'Invalid PHP 8.4 release scope');
	} elseif ($type === 'article-list') {
		releaseRequire(count($check) === 1, 'Invalid article-list check');
	} elseif ($type === 'http') {
		releaseHttpCheck($check);
	} elseif ($type === 'http-suite') {
		$probes = $check['checks'] ?? null;
		releaseRequire(count($check) === 2 && is_array($probes) && count($probes) >= 1 && count($probes) <= 40 && array_keys($probes) === range(0,count($probes)-1), 'Invalid HTTP smoke suite');
		$seenProbes = array();
		foreach ($probes as $probe) {
			releaseRequire(is_array($probe), 'Invalid HTTP smoke probe');
			releaseHttpCheck($probe,true,$webAccess || $securityHeaders);
			$key = $probe['device'].":".$probe['path'];
			releaseRequire(!isset($seenProbes[$key]), 'Duplicate HTTP smoke probe');
			$seenProbes[$key] = true;
		}
	} else {
		throw new RuntimeException('Unknown smoke check');
	}
	return $value;
}

function releaseHttpPlan(array $manifest) {
	$check = releaseManifest($manifest)['check'];
	if ($check['type'] === 'http') {
		return array(array('device'=>'default','path'=>$check['path'],'status'=>$check['status'],'contains'=>$check['contains']));
	}
	releaseRequire($check['type'] === 'http-suite', 'Not an HTTP smoke check');
	return $check['checks'];
}

function releaseGithubChecks($sha, array $main, array $checks, array $commit) {
	releaseRequire(releaseSha($sha) && ($main['object']['sha'] ?? null) === $sha && ($commit['sha'] ?? null) === $sha, 'Commit is not current main');
	$latest = array();
	foreach ($checks['check_runs'] ?? array() as $run) {
		if (($run['head_sha'] ?? null) !== $sha || ($run['app']['slug'] ?? null) !== 'github-actions' || !isset($run['name'],$run['id'])) { continue; }
		$name = $run['name'];
		if (!isset($latest[$name]) || $run['id'] > $latest[$name]['id']) { $latest[$name] = $run; }
	}
	foreach (array('Git contents and secrets','PHP 8.4 syntax','Quality gate tooling and release syntax','PHP 8.4 offline regression suite','Editor and public JavaScript','MySQL 5.7 isolated integration','Installer MySQL 5.7 isolated integration') as $name) {
		releaseRequire(($latest[$name]['status'] ?? null) === 'completed' && ($latest[$name]['conclusion'] ?? null) === 'success', 'GitHub check not green: '.$name);
	}
}

// A tooling-only installation uses the same CI contract, without requiring
// a manifest change. Normal release preparation/activation still requires it.
function releaseGithub($sha, array $main, array $checks, array $commit) {
	releaseGithubChecks($sha,$main,$checks,$commit);
	foreach ($commit['files'] ?? array() as $file) {
		if (($file['filename'] ?? null) === NWD_FILE_RELEASE_MANIFEST && in_array($file['status'] ?? null,array('added','modified'),true)) { return; }
	}
	throw new RuntimeException('Current commit must update the release manifest');
}

// Pin the exact manifest bytes to the immutable commit, not just its URL.
function releaseManifestBlob($sha, array $commit, $manifestPath) {
	releaseRequire(releaseSha($sha) && ($commit['sha'] ?? null) === $sha, 'Manifest commit mismatch');
	foreach ($commit['files'] ?? array() as $file) {
		if (($file['filename'] ?? null) === NWD_FILE_RELEASE_MANIFEST && in_array($file['status'] ?? null,array('added','modified'),true)) {
			$blob = $file['sha'] ?? null;
			releaseRequire(releaseSha($blob) && releaseBlobHash($manifestPath) === $blob, 'Manifest Git blob mismatch');
			return;
		}
	}
	throw new RuntimeException('Current commit must update the release manifest');
}

function releasePlan(array $manifest, array $comparison) {
	$manifest = releaseManifest($manifest);
	$base = $manifest['base'];
	releaseRequire(($comparison['status'] ?? null) === 'ahead' && ($comparison['base_commit']['sha'] ?? null) === $base && ($comparison['merge_base_commit']['sha'] ?? null) === $base, 'Release base is not an ancestor');
	$changed = array_column($comparison['files'] ?? array(), null, 'filename');
	$php84 = $manifest['check']['type'] === 'php-compatibility';
	$cmsSession = releaseCmsSessionScope($manifest);
	$cmsLogin = releaseCmsLoginScope($manifest);
	$cmsUpdate = releaseCmsUpdateScope($manifest);
	$cmsMinify = releaseCmsMinifyScope($manifest);
	$webAccess = releaseWebAccessScope($manifest);
	$securityHeaders = releaseSecurityHeadersScope($manifest);
	if ($webAccess || $securityHeaders) {
		$actual = array_keys($changed);
		$expected = $securityHeaders ? array_merge(NWD_SECURITY_HEADERS_FILES,NWD_SECURITY_HEADERS_REVIEW_FILES) :
			array_merge(NWD_WEB_ACCESS_FILES,NWD_WEB_ACCESS_REVIEW_FILES);
		sort($actual,SORT_STRING);
		sort($expected,SORT_STRING);
		releaseRequire($actual === $expected, ($securityHeaders ? 'Security headers' : 'Web access').' comparison has missing or unrelated files');
		foreach ($expected as $path) {
			releaseRequire(($changed[$path]['status'] ?? '') === 'modified' && releaseSha($changed[$path]['sha'] ?? null), ($securityHeaders ? 'Invalid security headers file: ' : 'Invalid web access file: ').$path);
		}
	}
	if ($php84 || $cmsSession || $cmsLogin || $cmsUpdate || $cmsMinify) {
		$actual = array_keys($changed);
		$expected = $php84 ? array_merge(NWD_PHP84_FILES,NWD_PHP84_REVIEW_FILES) :
			($cmsSession ? array_merge(NWD_CMS_SESSION_FILES,NWD_CMS_SESSION_REVIEW_FILES) :
				($cmsLogin ? array_merge(NWD_CMS_LOGIN_FILES,NWD_CMS_LOGIN_REVIEW_FILES) :
					($cmsUpdate ? array_merge(NWD_CMS_UPDATE_FILES,NWD_CMS_UPDATE_REVIEW_FILES) :
					array_merge(NWD_CMS_MINIFY_FILES,NWD_CMS_MINIFY_REVIEW_FILES))));
		sort($actual,SORT_STRING);
		sort($expected,SORT_STRING);
		releaseRequire($actual === $expected, ($php84 ? 'PHP 8.4' : ($cmsSession ? 'CMS session' : ($cmsLogin ? 'CMS login' : ($cmsUpdate ? 'CMS update' : 'CMS minify')))).' comparison has missing or unrelated files');
		if ($cmsLogin || $cmsUpdate || $cmsMinify) {
			foreach (($cmsLogin ? NWD_CMS_LOGIN_REVIEW_FILES : ($cmsUpdate ? NWD_CMS_UPDATE_REVIEW_FILES : NWD_CMS_MINIFY_REVIEW_FILES)) as $path) {
				releaseRequire(($changed[$path]['status'] ?? '') === 'modified' && releaseSha($changed[$path]['sha'] ?? null), ($cmsLogin ? 'Invalid CMS login review file: ' : ($cmsUpdate ? 'Invalid CMS update review file: ' : 'Invalid CMS minify review file: ')).$path);
			}
		}
	}
	$plan = array();
	foreach ($manifest['files'] as $path) {
		$file = $changed[$path] ?? array();
		$status = $file['status'] ?? '';
		$sha = $file['sha'] ?? null;
		releaseRequire((($php84 || $cmsSession || $cmsLogin || $cmsUpdate || $cmsMinify || $webAccess || $securityHeaders) ? $status === 'modified' : in_array($status,array('added','modified'),true)) && releaseSha($sha), 'Not an added or modified file: '.$path);
		$plan[] = array('path'=>$path,'status'=>$status,'blob'=>$sha);
	}
	return $plan;
}

function releaseLivePath($root, $path) {
	// Validated migration journals need the same narrow allowlist during rollback.
	releaseRequire(releasePathAllowed($path) || in_array($path,NWD_PHP84_FILES,true) || in_array($path,NWD_CMS_SESSION_FILES,true) || in_array($path,NWD_CMS_UPDATE_FILES,true) || in_array($path,NWD_CMS_MINIFY_FILES,true) || in_array($path,NWD_WEB_ACCESS_FILES,true), 'Unsafe live path');
	$parts = explode('/',$path);
	foreach ($parts as $i=>$part) {
		$root .= '/'.$part;
		releaseRequire(!is_link($root), 'Symlink in live path: '.$path);
		if ($i < count($parts)-1) { releaseRequire(is_dir($root), 'Live parent directory missing: '.$path); }
	}
	return $root;
}

function releaseHash($file) {
	clearstatcache(true, $file);
	releaseRequire(!is_link($file), 'Symlink in release file');
	if (!file_exists($file)) { return null; }
	releaseRequire(is_file($file), 'Not a regular release file');
	$hash = hash_file('sha256',$file);
	releaseRequire($hash !== false, 'Cannot hash release file');
	return $hash;
}

function releaseBlobHash($file) {
	clearstatcache(true,$file);
	releaseRequire(is_file($file) && !is_link($file), 'Missing release source');
	$context = hash_init('sha1');
	hash_update($context,'blob '.filesize($file)."\0");
	releaseRequire(hash_update_file($context,$file), 'Cannot hash Git blob');
	return hash_final($context);
}

function releasePreflight($site, $backup, array $plan) {
	$entries = array();
	foreach ($plan as $file) {
		$path = $file['path'];
		$source = $backup.'/source/'.$path;
		$target = releaseLivePath($site,$path);
		releaseRequire(releaseBlobHash($source) === $file['blob'], 'Git blob mismatch: '.$path);
		$after = releaseHash($source);
		$before = releaseHash($target);
		$base = $file['status'] === 'added' ? null : releaseHash($backup.'/base/'.$path);
		if ($file['status'] === 'modified') { releaseRequire($base !== null, 'Missing baseline: '.$path); }
		releaseRequire($before === $after || $before === $base, 'SOURCE_CONFLICT='.$path);
		$mode = $before === null ? 0644 : (fileperms($target) & 0777);
		if ($before !== null) {
			$saved = $backup.'/files/'.$path;
			releaseRequire(is_dir(dirname($saved)) || mkdir(dirname($saved),0700,true), 'Cannot create backup directory');
			releaseRequire(copy($target,$saved) && releaseHash($saved) === $before, 'Backup mismatch: '.$path);
		}
		$entries[] = array('path'=>$path,'before'=>$before,'after'=>$after,'mode'=>$mode);
	}
	releaseSaveJson($backup.'/journal.json',array('site'=>$site,'entries'=>$entries));
	releaseSaveJson($backup.'/activated.json',array());
}

function releaseJournal($site, $backup) {
	$journal = releaseJson($backup.'/journal.json');
	releaseRequire(($journal['site'] ?? null) === $site && is_array($journal['entries'] ?? null), 'Backup belongs to another site');
	return array_column($journal['entries'],null,'path');
}

// Verify an entire prepared set before any activation, including files
// that were already current. No backup is recreated and no site file is written.
function releasePreparedContents($site, $backup, array $plan) {
	releaseRequire(releaseHash($backup.'/journal.json') !== null && releaseHash($backup.'/activated.json') !== null, 'Missing prepared journal');
	releaseRequire(releaseJson($backup.'/activated.json') === array(), 'Release already activated; use a new backup');
	releaseRequire(releaseHash($backup.'/complete.json') === null, 'Release already completed; use a new backup');
	$journal = releaseJson($backup.'/journal.json');
	$entries = $journal['entries'] ?? null;
	releaseRequire(($journal['site'] ?? null) === $site && is_array($entries) && count($entries) === count($plan) && array_keys($entries) === range(0,count($plan)-1) && array_column($entries,'path') === array_column($plan,'path'), 'Prepared journal differs from release plan');
	$pending = 0;
	foreach ($plan as $i=>$file) {
		$path = $file['path'];
		$entry = $entries[$i];
		releaseRequire(is_array($entry) && count($entry) === 4 && array_key_exists('before',$entry) && isset($entry['after'],$entry['mode'])
			&& ($entry['before'] === null || (is_string($entry['before']) && preg_match('/^[a-f0-9]{64}$/D',$entry['before'])))
			&& is_string($entry['after']) && preg_match('/^[a-f0-9]{64}$/D',$entry['after'])
			&& is_int($entry['mode']) && $entry['mode'] >= 0 && $entry['mode'] <= 0777, 'Invalid prepared journal entry: '.$path);
		releaseRequire(is_dir($backup.'/source') && !is_link($backup.'/source'), 'Unsafe staged source directory');
		$source = releaseLivePath($backup.'/source',$path);
		releaseRequire(releaseBlobHash($source) === $file['blob'] && releaseHash($source) === $entry['after'], 'Prepared source changed: '.$path);
		$base = null;
		if ($file['status'] === 'modified') {
			releaseRequire(is_dir($backup.'/base') && !is_link($backup.'/base'), 'Unsafe baseline directory');
			$base = releaseHash(releaseLivePath($backup.'/base',$path));
			releaseRequire($base !== null, 'Missing prepared baseline: '.$path);
		}
		releaseRequire($entry['before'] === $entry['after'] || $entry['before'] === $base, 'Prepared baseline mismatch: '.$path);
		$target = releaseLivePath($site,$path);
		releaseRequire(releaseHash($target) === $entry['before'], 'Live file changed after preflight: '.$path);
		if ($entry['before'] !== null) {
			releaseRequire((fileperms($target) & 0777) === $entry['mode'], 'Live file mode changed after preflight: '.$path);
			releaseRequire(is_dir($backup.'/files') && !is_link($backup.'/files'), 'Unsafe backup directory');
			releaseRequire(releaseHash(releaseLivePath($backup.'/files',$path)) === $entry['before'], 'Prepared backup changed: '.$path);
		} else {
			releaseRequire($entry['mode'] === 0644, 'Invalid new-file mode: '.$path);
		}
		if ($entry['before'] !== $entry['after']) { $pending++; }
	}
	return $pending;
}

function releasePreparedReceipt($site, $backup, $sha) {
	return array(
		'version'=>1,'site'=>$site,'commit'=>$sha,
		'manifest'=>releaseHash($backup.'/release.json'),
		'journal'=>releaseHash($backup.'/journal.json')
	);
}

// Also bind baseline bytes for already-current files: acceptance may compare
// them even when the baseline is not needed to undo a write.
function releasePreparedBaselines($backup, array $plan) {
	$baselines = array();
	foreach ($plan as $file) {
		if ($file['status'] !== 'modified') { continue; }
		releaseRequire(is_dir($backup.'/base') && !is_link($backup.'/base'), 'Unsafe baseline directory');
		$hash = releaseHash(releaseLivePath($backup.'/base',$file['path']));
		releaseRequire($hash !== null, 'Missing prepared baseline: '.$file['path']);
		$baselines[$file['path']] = $hash;
	}
	return $baselines;
}

function releaseReadPreparedReceipt($site, $backup, $sha) {
	releaseRequire(releaseHash($backup.'/prepared.json') !== null, 'Missing prepared receipt; run new preflight');
	$receipt = releaseJson($backup.'/prepared.json');
	releaseRequire(is_array($receipt) && is_array($receipt['baselines'] ?? null), 'Invalid prepared receipt');
	$baselines = $receipt['baselines'];
	unset($receipt['baselines']);
	releaseRequire($receipt === releasePreparedReceipt($site,$backup,$sha), 'Prepared receipt mismatch');
	return $baselines;
}

function releaseSeal($site, $backup, $sha, array $commit, array $comparison) {
	releaseRequire(releaseHash($backup.'/prepared.json') === null, 'Release has already been prepared');
	releaseManifestBlob($sha,$commit,$backup.'/release.json');
	$plan = releasePlan(releaseJson($backup.'/release.json'),$comparison);
	$pending = releasePreparedContents($site,$backup,$plan);
	$receipt = releasePreparedReceipt($site,$backup,$sha);
	$receipt['baselines'] = releasePreparedBaselines($backup,$plan);
	releaseSaveJson($backup.'/prepared.json',$receipt);
	return $pending;
}

function releaseVerifyPrepared($site, $backup, $sha, array $commit, array $comparison) {
	$baselines = releaseReadPreparedReceipt($site,$backup,$sha);
	releaseManifestBlob($sha,$commit,$backup.'/release.json');
	$plan = releasePlan(releaseJson($backup.'/release.json'),$comparison);
	releaseRequire($baselines === releasePreparedBaselines($backup,$plan), 'Prepared baseline mismatch');
	return releasePreparedContents($site,$backup,$plan);
}

function releaseComplete($site, $backup, $sha) {
	releaseReadPreparedReceipt($site,$backup,$sha);
	releaseRequire(releaseHash($backup.'/complete.json') === null, 'Release already completed');
	$entries = releaseJournal($site,$backup);
	foreach ($entries as $path=>$entry) {
		releaseRequire(releaseHash(releaseLivePath($site,$path)) === $entry['after'], 'Installed hash mismatch: '.$path);
	}
	releaseSaveJson($backup.'/complete.json',array('commit'=>$sha));
}

function releaseWrite($from, $to, $mode) {
	$temp = dirname($to).'/.nwd-release-'.bin2hex(random_bytes(12)).'.'.pathinfo($to,PATHINFO_EXTENSION);
	$handle = fopen($temp,'xb');
	releaseRequire($handle !== false, 'Cannot stage release file');
	fclose($handle);
	try {
		releaseRequire(copy($from,$temp) && chmod($temp,$mode) && rename($temp,$to), 'Cannot replace release file');
	} finally {
		if (is_file($temp)) { unlink($temp); }
	}
}

function releaseActivate($site, $backup) {
	$entries = releaseJournal($site,$backup);
	$activated = releaseJson($backup.'/activated.json');
	releaseRequire($activated === array(), 'Release already activated; use a new backup');
	foreach ($entries as $path=>$entry) {
		$target = releaseLivePath($site,$path);
		$current = releaseHash($target);
		if ($current === $entry['after']) { echo 'FILE_CURRENT='.$path.PHP_EOL; continue; }
		releaseRequire($current === $entry['before'], 'Live file changed after preflight: '.$path);
		$source = $backup.'/source/'.$path;
		releaseRequire(releaseHash($source) === $entry['after'], 'Staged source changed: '.$path);
		$activated[] = $path;
		releaseSaveJson($backup.'/activated.json',$activated);
		releaseWrite($source,$target,$entry['mode']);
		releaseRequire(releaseHash($target) === $entry['after'], 'Installed hash mismatch: '.$path);
		echo 'FILE_OK='.$path.PHP_EOL;
	}
}

function releaseRollback($site, $backup) {
	$entries = releaseJournal($site,$backup);
	$activated = array_reverse(releaseJson($backup.'/activated.json'));
	// Verify the entire restore set before writing; never overwrite a later edit.
	foreach ($activated as $path) {
		releaseRequire(isset($entries[$path]), 'Unknown activated path');
		$entry = $entries[$path];
		$current = releaseHash(releaseLivePath($site,$path));
		releaseRequire($current === $entry['before'] || $current === $entry['after'], 'ROLLBACK_CONFLICT='.$path);
		if ($entry['before'] !== null) {
			releaseRequire(releaseHash($backup.'/files/'.$path) === $entry['before'], 'Backup hash mismatch: '.$path);
		}
	}
	foreach ($activated as $path) {
		$entry = $entries[$path];
		$target = releaseLivePath($site,$path);
		$current = releaseHash($target);
		if ($current === $entry['before']) { continue; }
		releaseRequire($current === $entry['after'], 'ROLLBACK_CONFLICT='.$path);
		if ($entry['before'] === null) {
			releaseRequire(unlink($target), 'Cannot remove newly installed file');
		} else {
			releaseWrite($backup.'/files/'.$path,$target,$entry['mode']);
		}
		releaseRequire(releaseHash($target) === $entry['before'], 'Restore hash mismatch: '.$path);
	}
}

function releaseArticleListCheck($site) {
	define('NWD_PANEL',true);
	require $site.'/redaktsiya/lib/db.php';
	require $site.'/redaktsiya/lib/scheduling.php';
	require $site.'/redaktsiya/lib/articles.php';
	panelDb();
	$result = panelArticleList(array('status'=>'all'));
	releaseRequire(is_array($result['articles'] ?? null) && count($result['articles']) <= 25, 'Article list returned an invalid page');
	echo 'ARTICLE_LIST_DATABASE_OK'.PHP_EOL;
}

if (realpath($argv[0] ?? '') === __FILE__) {
	try {
		$mode = $argv[1] ?? '';
		if ($mode === 'github') {
			releaseGithub($argv[2],releaseJson($argv[3]),releaseJson($argv[4]),releaseJson($argv[5]));
		} elseif ($mode === 'github-checks') {
			releaseGithubChecks($argv[2],releaseJson($argv[3]),releaseJson($argv[4]),releaseJson($argv[5]));
		} elseif ($mode === 'manifest-blob') {
			releaseManifestBlob($argv[2],releaseJson($argv[3]),$argv[4]);
		} elseif ($mode === 'base') {
			echo releaseManifest(releaseJson($argv[2]))['base'].PHP_EOL;
		} elseif ($mode === 'plan') {
			foreach (releasePlan(releaseJson($argv[2]),releaseJson($argv[3])) as $file) {
				echo $file['status']."\t".$file['path'].PHP_EOL;
			}
		} elseif ($mode === 'check') {
			$check = releaseManifest(releaseJson($argv[2]))['check'];
			echo $check['type'];
			if ($check['type'] === 'http') { echo "\t".$check['path']."\t".$check['status']."\t".$check['contains']; }
			echo PHP_EOL;
		} elseif ($mode === 'http-plan') {
			foreach (releaseHttpPlan(releaseJson($argv[2])) as $probe) {
				echo $probe['device']."\t".$probe['path']."\t".$probe['status']."\t".$probe['contains'].PHP_EOL;
			}
		} elseif ($mode === 'preflight') {
			releasePreflight($argv[2],$argv[3],releasePlan(releaseJson($argv[3].'/release.json'),releaseJson($argv[3].'/comparison.json')));
		} elseif ($mode === 'seal' || $mode === 'verify-prepared') {
			$operation = $mode === 'seal' ? 'releaseSeal' : 'releaseVerifyPrepared';
			$pending = $operation($argv[2],$argv[3],$argv[4],releaseJson($argv[5]),releaseJson($argv[6]));
			echo 'FILE_RELEASE_PENDING='.$pending.PHP_EOL;
		} elseif ($mode === 'complete') {
			releaseComplete($argv[2],$argv[3],$argv[4]);
		} elseif ($mode === 'activate') {
			releaseActivate($argv[2],$argv[3]);
		} elseif ($mode === 'rollback') {
			releaseRollback($argv[2],$argv[3]);
		} elseif ($mode === 'article-list') {
			releaseArticleListCheck($argv[2]);
		} else {
			throw new RuntimeException('Unknown file-release operation');
		}
	} catch (Throwable $e) {
		// Never print application exceptions (which may contain SQL or connection details).
		$message = ($mode ?? '') === 'article-list' ? get_class($e) : $e->getMessage();
		fwrite(STDERR,'FILE_RELEASE_ERROR='.$message.PHP_EOL);
		exit(1);
	}
}
