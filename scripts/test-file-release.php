<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../tools/file-release/release.php';

// Disposable file tree; no network, CMS, or application database.
$root = sys_get_temp_dir().'/nwd-file-release-'.bin2hex(random_bytes(12));
$site = $root.'/site';
$backup = $root.'/backup';
$checks = 0;
$first = 'redaktsiya/lib/example.php';
$second = 'redaktsiya/lib/extra.php';
$base = str_repeat('a',40);
function fixtureWrite($path, $bytes) {
	if (!is_dir(dirname($path))) { mkdir(dirname($path),0700,true); }
	file_put_contents($path,$bytes);
}
function releaseCheck($condition,$name) {
	global $checks;
	if (!$condition) { throw new RuntimeException($name); }
	$checks++;
}
function releaseRejected(callable $work,$message) {
	try { $work(); }
	catch (RuntimeException $error) { return strpos($error->getMessage(),$message)!==false; }
	return false;
}
try {
	fixtureWrite($site.'/'.$first,'old');
	fixtureWrite($backup.'/base/'.$first,'old');
	fixtureWrite($backup.'/source/'.$first,'new');
	fixtureWrite($backup.'/source/'.$second,'added');
	$manifest = array('base'=>$base,'files'=>array($first,$second),'check'=>array('type'=>'article-list'));
	$comparison = array('status'=>'ahead','base_commit'=>array('sha'=>$base),'merge_base_commit'=>array('sha'=>$base),'files'=>array(
		array('filename'=>$first,'status'=>'modified','sha'=>sha1("blob 3\0new")),
		array('filename'=>$second,'status'=>'added','sha'=>sha1("blob 5\0added"))
	));
	$sha = str_repeat('b',40);
	$main = array('object'=>array('sha'=>$sha));
	$commit = array('sha'=>$sha,'files'=>array(array('filename'=>NWD_FILE_RELEASE_MANIFEST,'status'=>'added')));
	$runs = array('check_runs'=>array());
	foreach (array('Git contents and secrets','PHP 7.3 syntax','Quality gate tooling and release syntax','PHP 7.3 offline regression suite','Editor and public JavaScript','MySQL 5.7 isolated integration') as $id=>$name) {
		$runs['check_runs'][] = array('id'=>$id+1,'name'=>$name,'head_sha'=>$sha,'app'=>array('slug'=>'github-actions'),'status'=>'completed','conclusion'=>'success');
	}
	releaseGithub($sha,$main,$runs,$commit);
	$runs['check_runs'][] = array_replace($runs['check_runs'][0],array('id'=>99,'status'=>'in_progress','conclusion'=>null));
	releaseCheck(releaseRejected(function () use ($sha,$main,$runs,$commit) { releaseGithub($sha,$main,$runs,$commit); },'not green'),'latest check must be green');
	$plan = releasePlan($manifest,$comparison);
	releaseCheck(array_column($plan,'path')===$manifest['files'],'manifest order preserved');
	releaseCheck(releaseRejected(function () use ($manifest) {
		$manifest['files']=array('redaktsiya/../config.php'); releaseManifest($manifest);
	},'allowlist'),'reject unsafe path');
	releasePreflight($site,$backup,$plan);
	releaseCheck(file_get_contents($site.'/'.$first)==='old' && !file_exists($site.'/'.$second),'preflight leaves site untouched');
	releaseActivate($site,$backup);
	releaseCheck(file_get_contents($site.'/'.$first)==='new' && file_get_contents($site.'/'.$second)==='added','install existing and new files');
	releaseRollback($site,$backup);
	releaseCheck(file_get_contents($site.'/'.$first)==='old' && !file_exists($site.'/'.$second),'restore existing and remove added file');

	// A partial activation must restore only files it has actually changed.
	releasePreflight($site,$backup,$plan);
	fixtureWrite($site.'/'.$second,'independent edit');
	releaseCheck(releaseRejected(function () use ($site,$backup) { releaseActivate($site,$backup); },'changed after preflight'),'late conflict blocks activation');
	releaseRollback($site,$backup);
	releaseCheck(file_get_contents($site.'/'.$first)==='old' && file_get_contents($site.'/'.$second)==='independent edit','rollback preserves unrelated edit');
	releaseCheck(releaseRejected(function () use ($site,$backup,$plan) { releasePreflight($site,$backup,$plan); },'SOURCE_CONFLICT'),'preflight refuses independent edits');
	// The PHP 8.4 release is a single, exact, reviewed migration, not a general core-file allowlist.
	$migration = array('base'=>NWD_PHP84_BASE,'files'=>NWD_PHP84_FILES,'check'=>array('type'=>'php-compatibility'));
	$migrationSite = $root.'/migration-site';
	$migrationBackup = $root.'/migration-backup';
	$migrationComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_PHP84_BASE),'merge_base_commit'=>array('sha'=>NWD_PHP84_BASE),'files'=>array());
	foreach (NWD_PHP84_FILES as $path) {
		fixtureWrite($migrationSite.'/'.$path,'old');
		fixtureWrite($migrationBackup.'/base/'.$path,'old');
		fixtureWrite($migrationBackup.'/source/'.$path,'new');
		$migrationComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1("blob 3\0new"));
	}
	foreach (NWD_PHP84_REVIEW_FILES as $path) {
		$migrationComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>str_repeat('c',40));
	}
	releaseCheck(count(NWD_PHP84_FILES)===94,'explicit runtime file count');
	releaseCheck(releaseRejected(function () use ($manifest) {
		$manifest['files']=array('includes/core.php'); releaseManifest($manifest);
	},'allowlist'),'ordinary releases still reject CMS core');
	releaseCheck(releaseRejected(function () use ($migration) {
		$migration['base']=str_repeat('d',40); releaseManifest($migration);
	},'scope'),'migration pins baseline');
	releaseCheck(releaseRejected(function () use ($migration) {
		array_pop($migration['files']); releaseManifest($migration);
	},'scope'),'migration rejects a partial file set');
	releaseCheck(releaseRejected(function () use ($migration) {
		$migration['files'][0]='config.php'; releaseManifest($migration);
	},'allowlist'),'migration rejects configuration');
	releaseCheck(releaseRejected(function () use ($migration,$migrationComparison) {
		$migrationComparison['files'][]=array('filename'=>'custom/energo/themes/extra.php','status'=>'modified','sha'=>str_repeat('c',40));
		releasePlan($migration,$migrationComparison);
	},'unrelated'),'migration rejects extra changes');
	releaseCheck(releaseRejected(function () use ($migration,$migrationComparison) {
		array_pop($migrationComparison['files']); releasePlan($migration,$migrationComparison);
	},'missing'),'migration rejects missing changes');
	releaseCheck(releaseRejected(function () use ($migration,$migrationComparison) {
		$migrationComparison['files'][0]['status']='added'; releasePlan($migration,$migrationComparison);
	},'Not an added or modified file'),'migration cannot add core files');
	$migrationPlan=releasePlan($migration,$migrationComparison);
	releaseCheck(array_column($migrationPlan,'path')===NWD_PHP84_FILES,'exact migration plan');
	releasePreflight($migrationSite,$migrationBackup,$migrationPlan);
	foreach (NWD_PHP84_FILES as $path) {
		if (file_get_contents($migrationSite.'/'.$path)!=='old') { throw new RuntimeException('Migration preflight changed a file'); }
	}
	ob_start();
	try { releaseActivate($migrationSite,$migrationBackup); } finally { ob_end_clean(); }
	foreach (NWD_PHP84_FILES as $path) {
		if (file_get_contents($migrationSite.'/'.$path)!=='new') { throw new RuntimeException('Migration activation failed'); }
	}
	releaseRollback($migrationSite,$migrationBackup);
	foreach (NWD_PHP84_FILES as $path) {
		if (file_get_contents($migrationSite.'/'.$path)!=='old') { throw new RuntimeException('Migration rollback failed'); }
	}
	releaseCheck(true,'full migration backup activation and rollback');
	echo 'FILE_RELEASE_BEHAVIOR_OK='.$checks.PHP_EOL;
} finally {
	if (is_dir($root)) {
		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($items as $item) { if ($item->isDir()) { rmdir($item->getPathname()); } else { unlink($item->getPathname()); } }
		rmdir($root);
	}
}
