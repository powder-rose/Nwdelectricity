<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

const NWD_FILE_RELEASE_MANIFEST = 'tools/file-release/release.json';

function releaseRequire($condition, $message) {
	if (!$condition) { throw new RuntimeException($message); }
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

function releaseManifest($value) {
	releaseRequire(is_array($value) && count($value) === 3 && releaseSha($value['base'] ?? null), 'Invalid release manifest/base');
	$files = $value['files'] ?? null;
	releaseRequire(is_array($files) && count($files) >= 1 && count($files) <= 40 && array_keys($files) === range(0,count($files)-1), 'Invalid ordered file list');
	$seen = array();
	foreach ($files as $path) {
		releaseRequire(releasePathAllowed($path), 'Path outside file-release allowlist');
		releaseRequire(!isset($seen[$path]), 'Duplicate release path');
		$seen[$path] = true;
	}
	$check = $value['check'] ?? null;
	releaseRequire(is_array($check), 'Missing read-only smoke check');
	$type = $check['type'] ?? '';
	if ($type === 'article-list') {
		releaseRequire(count($check) === 1, 'Invalid article-list check');
	} elseif ($type === 'http') {
		$path = $check['path'] ?? null;
		$marker = $check['contains'] ?? null;
		releaseRequire(count($check) === 4 && is_string($path) && preg_match('~^/(?!/)[A-Za-z0-9/_?&=.%+\-]*$~D', $path) && strpos($path,'..') === false
			&& in_array($check['status'] ?? null, array(200,401,403,404), true) && is_string($marker) && $marker !== '' && strlen($marker) <= 240 && !preg_match('/[\x00-\x1f\x7f]/', $marker), 'Invalid HTTP smoke check');
	} else {
		throw new RuntimeException('Unknown smoke check');
	}
	return $value;
}

function releaseGithub($sha, array $main, array $checks, array $commit) {
	releaseRequire(releaseSha($sha) && ($main['object']['sha'] ?? null) === $sha && ($commit['sha'] ?? null) === $sha, 'Commit is not current main');
	$latest = array();
	foreach ($checks['check_runs'] ?? array() as $run) {
		if (($run['head_sha'] ?? null) !== $sha || ($run['app']['slug'] ?? null) !== 'github-actions' || !isset($run['name'],$run['id'])) { continue; }
		$name = $run['name'];
		if (!isset($latest[$name]) || $run['id'] > $latest[$name]['id']) { $latest[$name] = $run; }
	}
	foreach (array('Git contents and secrets','PHP 7.3 syntax','Quality gate tooling and release syntax','PHP 7.3 offline regression suite','Editor and public JavaScript','MySQL 5.7 isolated integration') as $name) {
		releaseRequire(($latest[$name]['status'] ?? null) === 'completed' && ($latest[$name]['conclusion'] ?? null) === 'success', 'GitHub check not green: '.$name);
	}
	foreach ($commit['files'] ?? array() as $file) {
		if (($file['filename'] ?? null) === NWD_FILE_RELEASE_MANIFEST && in_array($file['status'] ?? null,array('added','modified'),true)) { return; }
	}
	throw new RuntimeException('Current commit must update the release manifest');
}

function releasePlan(array $manifest, array $comparison) {
	$manifest = releaseManifest($manifest);
	$base = $manifest['base'];
	releaseRequire(($comparison['status'] ?? null) === 'ahead' && ($comparison['base_commit']['sha'] ?? null) === $base && ($comparison['merge_base_commit']['sha'] ?? null) === $base, 'Release base is not an ancestor');
	$changed = array_column($comparison['files'] ?? array(), null, 'filename');
	$plan = array();
	foreach ($manifest['files'] as $path) {
		$file = $changed[$path] ?? array();
		$status = $file['status'] ?? '';
		$sha = $file['sha'] ?? null;
		releaseRequire(in_array($status,array('added','modified'),true) && releaseSha($sha), 'Not an added or modified file: '.$path);
		$plan[] = array('path'=>$path,'status'=>$status,'blob'=>$sha);
	}
	return $plan;
}

function releaseLivePath($root, $path) {
	releaseRequire(releasePathAllowed($path), 'Unsafe live path');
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
		} elseif ($mode === 'preflight') {
			releasePreflight($argv[2],$argv[3],releasePlan(releaseJson($argv[3].'/release.json'),releaseJson($argv[3].'/comparison.json')));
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
