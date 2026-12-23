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
	foreach (array('Git contents and secrets','PHP 8.4 syntax','Quality gate tooling and release syntax','PHP 8.4 offline regression suite','Editor and public JavaScript','MySQL 5.7 isolated integration','Installer MySQL 5.7 isolated integration') as $id=>$name) {
		$runs['check_runs'][] = array('id'=>$id+1,'name'=>$name,'head_sha'=>$sha,'app'=>array('slug'=>'github-actions'),'status'=>'completed','conclusion'=>'success');
	}
	releaseGithub($sha,$main,$runs,$commit);
	// Tool-only update checks CI without pretending to be a site release.
	$toolCommit=array('sha'=>$sha,'files'=>array(array('filename'=>'tools/file-release/release.php','status'=>'modified')));
	releaseGithubChecks($sha,$main,$runs,$toolCommit);
	releaseCheck(releaseRejected(function () use ($sha,$main,$runs,$toolCommit) { releaseGithub($sha,$main,$runs,$toolCommit); },'must update the release manifest'),'tool check does not bypass manifest requirement');
	// Every one of the seven required jobs must be present, completed and green.
	foreach ($runs['check_runs'] as $index=>$run) {
		$missing=$runs;
		unset($missing['check_runs'][$index]);
		releaseCheck(releaseRejected(function () use ($sha,$main,$missing,$commit) { releaseGithub($sha,$main,$missing,$commit); },'not green'),'missing check '.$run['name']);
		$failed=$runs;
		$failed['check_runs'][$index]['conclusion']='failure';
		releaseCheck(releaseRejected(function () use ($sha,$main,$failed,$commit) { releaseGithub($sha,$main,$failed,$commit); },'not green'),'failed check '.$run['name']);
	}
	$legacy=$runs;
	foreach ($legacy['check_runs'] as &$run) { $run['name']=str_replace('PHP 8.4','PHP 7.3',$run['name']); }
	unset($run);
	releaseCheck(releaseRejected(function () use ($sha,$main,$legacy,$commit) { releaseGithub($sha,$main,$legacy,$commit); },'PHP 8.4 syntax'),'old 7.3 names cannot stand in for 8.4');
	$wrongMain=array('object'=>array('sha'=>str_repeat('c',40)));
	releaseCheck(releaseRejected(function () use ($sha,$wrongMain,$runs,$toolCommit) { releaseGithubChecks($sha,$wrongMain,$runs,$toolCommit); },'not current main'),'tool cannot use a stale main');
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
	// One sealed candidate: checks can inspect the staged files, activation must
	// use precisely that set, and late changes are detected before any live write.
	$preparedSite = $root.'/prepared-site';
	$preparedBackup = $root.'/prepared-backup';
	fixtureWrite($preparedSite.'/'.$first,'old');
	fixtureWrite($preparedBackup.'/base/'.$first,'old');
	fixtureWrite($preparedBackup.'/source/'.$first,'new');
	fixtureWrite($preparedBackup.'/source/'.$second,'added');
	$manifestPath = $preparedBackup.'/release.json';
	releaseSaveJson($manifestPath,$manifest);
	$preparedCommit = $commit;
	$preparedCommit['files'][0]['sha'] = releaseBlobHash($manifestPath);
	releasePreflight($preparedSite,$preparedBackup,$plan);
	releaseCheck(releaseSeal($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison)===2,'prepared pending count');
	releaseCheck(releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison)===2,'same sealed candidate verified');
	releaseCheck(file_get_contents($preparedSite.'/'.$first)==='old' && !file_exists($preparedSite.'/'.$second),'verification is read-only');
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison) {
		releaseSeal($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison);
	},'already been prepared'),'cannot re-seal an existing candidate');
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$preparedCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$preparedBackup,str_repeat('e',40),$preparedCommit,$comparison);
	},'receipt mismatch'),'cannot reuse receipt with another SHA');
	$brokenCommit=$preparedCommit;
	$brokenCommit['files'][0]['sha']=str_repeat('c',40);
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha,$brokenCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$brokenCommit,$comparison);
	},'Manifest Git blob mismatch'),'manifest pinned to GitHub blob');

	// Candidate, journal, rollback bytes, baseline and live file are independent
	// checks. Restore each fixture before the next mutation.
	$mutations = array(
		array($manifestPath,'{}','receipt mismatch'),
		array($preparedBackup.'/journal.json','{}','receipt mismatch'),
		array($preparedBackup.'/source/'.$second,'changed','Prepared source changed'),
		array($preparedBackup.'/files/'.$first,'changed','Prepared backup changed'),
		array($preparedBackup.'/base/'.$first,'changed','Prepared baseline mismatch'),
		array($preparedSite.'/'.$first,'changed','Live file changed after preflight'),
		array($preparedSite.'/'.$second,'independent edit','Live file changed after preflight'),
	);
	foreach ($mutations as $mutation) {
		list($path,$bytes,$message)=$mutation;
		$original=is_file($path)?file_get_contents($path):null;
		fixtureWrite($path,$bytes);
		releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison) {
			releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison);
		},$message),'prepared mutation: '.$message);
		if ($original===null) { unlink($path); } else { fixtureWrite($path,$original); }
	}
	$originalMode=fileperms($preparedSite.'/'.$first)&0777;
	chmod($preparedSite.'/'.$first,$originalMode^0100);
	clearstatcache(true,$preparedSite.'/'.$first);
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison);
	},'mode changed'),'prepared mode change rejected');
	chmod($preparedSite.'/'.$first,$originalMode);
	releaseCheck(file_get_contents($preparedSite.'/'.$first)==='old' && !file_exists($preparedSite.'/'.$second),'all rejected prepared mutations leave site unchanged');
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha) {
		releaseComplete($preparedSite,$preparedBackup,$sha);
	},'Installed hash mismatch'),'cannot complete uninstalled candidate');
	releaseCheck(releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison)===2,'restored candidate verified');
	releaseActivate($preparedSite,$preparedBackup);
	releaseComplete($preparedSite,$preparedBackup,$sha);
	releaseCheck(releaseJson($preparedBackup.'/complete.json')===array('commit'=>$sha),'successful completion recorded');
	releaseCheck(releaseRejected(function () use ($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$preparedBackup,$sha,$preparedCommit,$comparison);
	},'already activated'),'cannot resume activated backup');
	// A repeated release with already-current files remains a read-only smoke run.
	$currentBackup=$root.'/current-backup';
	fixtureWrite($currentBackup.'/base/'.$first,'old');
	fixtureWrite($currentBackup.'/source/'.$first,'new');
	fixtureWrite($currentBackup.'/source/'.$second,'added');
	releaseSaveJson($currentBackup.'/release.json',$manifest);
	releasePreflight($preparedSite,$currentBackup,$plan);
	releaseCheck(releaseSeal($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison)===0,'already current candidate pending zero');
	fixtureWrite($currentBackup.'/base/'.$first,'changed');
	releaseCheck(releaseRejected(function () use ($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison);
	},'Prepared baseline mismatch'),'baseline pinned even for already current files');
	fixtureWrite($currentBackup.'/base/'.$first,'old');
	releaseCheck(releaseVerifyPrepared($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison)===0,'already current candidate still verified');
	releaseActivate($preparedSite,$currentBackup);
	releaseComplete($preparedSite,$currentBackup,$sha);
	releaseCheck(releaseJson($currentBackup.'/activated.json')===array(),'already current files were not written');
	releaseCheck(releaseRejected(function () use ($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison) {
		releaseVerifyPrepared($preparedSite,$currentBackup,$sha,$preparedCommit,$comparison);
	},'already completed'),'cannot resume completed no-op backup');
	releaseRollback($preparedSite,$preparedBackup);
	releaseCheck(file_get_contents($preparedSite.'/'.$first)==='old' && !file_exists($preparedSite.'/'.$second),'completed candidate has original rollback bytes');

	$http=$manifest;
	$http['check']=array('type'=>'http','path'=>'/articles/','status'=>200,'contains'=>'data-article');
	releaseCheck(releaseHttpPlan($http)===array(array('device'=>'default','path'=>'/articles/','status'=>200,'contains'=>'data-article')),'legacy HTTP smoke retained');
	$http['check']=array('type'=>'http-suite','checks'=>array(
		array('device'=>'desktop','path'=>'/articles/','status'=>200,'contains'=>'data-article'),
		array('device'=>'mobile','path'=>'/articles/','status'=>200,'contains'=>'data-article'),
		array('device'=>'desktop','path'=>'/biblioteka/?page=2','status'=>200,'contains'=>'data-library')
	));
	releaseCheck(releaseHttpPlan($http)===$http['check']['checks'],'HTTP suite order and devices preserved');
	$invalidChecks=array(
		array_replace($http['check']['checks'][0],array('device'=>'curl -X POST')),
		array_replace($http['check']['checks'][0],array('path'=>'//other.example/')),
		array_replace($http['check']['checks'][0],array('contains'=>"a\nb")),
		array_replace($http['check']['checks'][0],array('status'=>302)),
		array_replace($http['check']['checks'][0],array('method'=>'POST')),
	);
	foreach ($invalidChecks as $probe) {
		releaseCheck(releaseRejected(function () use ($http,$probe) {
			$http['check']['checks'][0]=$probe; releaseManifest($http);
		},'Invalid HTTP'),'unsafe HTTP suite probe rejected');
	}
	releaseCheck(releaseRejected(function () use ($http) {
		$http['check']['checks'][]=$http['check']['checks'][0]; releaseManifest($http);
	},'Duplicate HTTP'),'duplicate suite probe rejected');
	releaseCheck(releaseRejected(function () use ($http) {
		$http['check']['checks']=array(); releaseManifest($http);
	},'Invalid HTTP smoke suite'),'empty HTTP suite rejected');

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
	// Stage 16.2b: exact two-file core migration, never a general core allowlist.
$cmsManifest = array('base'=>NWD_CMS_SESSION_BASE,'files'=>NWD_CMS_SESSION_FILES,'check'=>$http['check']);
$cmsComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_CMS_SESSION_BASE),
	'merge_base_commit'=>array('sha'=>NWD_CMS_SESSION_BASE),'files'=>array());
$cmsSite = $root.'/cms-session-site';
$cmsBackup = $root.'/cms-session-backup';
foreach (NWD_CMS_SESSION_FILES as $path) {
	fixtureWrite($cmsSite.'/'.$path,'old');
	fixtureWrite($cmsBackup.'/base/'.$path,'old');
	fixtureWrite($cmsBackup.'/source/'.$path,'new');
	$cmsComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1("blob 3\0new"));
}
foreach (NWD_CMS_SESSION_REVIEW_FILES as $path) {
	$cmsComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>str_repeat('c',40));
}
$cmsPlan=releasePlan($cmsManifest,$cmsComparison);
releaseCheck(array_column($cmsPlan,'path')===NWD_CMS_SESSION_FILES,'Exact CMS session migration');
foreach (array(
	array_replace($cmsManifest,array('base'=>str_repeat('e',40))),
	array_replace($cmsManifest,array('files'=>array_reverse(NWD_CMS_SESSION_FILES))),
	array_replace($cmsManifest,array('files'=>array('includes/session.php'))),
	array_replace($cmsManifest,array('files'=>array('includes/session.php','config.php'))),
	array_replace($cmsManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),
		'Reject out-of-scope core migration');
}
$extraCms = $cmsComparison;
$extraCms['files'][]=array('filename'=>'includes/core.php','status'=>'modified','sha'=>str_repeat('c',40));
releaseCheck(releaseRejected(function () use ($cmsManifest,$extraCms) {
	releasePlan($cmsManifest,$extraCms);
},'unrelated'),'Reject unrelated core change');
$addedCms = $cmsComparison;
$addedCms['files'][0]['status']='added';
releaseCheck(releaseRejected(function () use ($cmsManifest,$addedCms) {
	releasePlan($cmsManifest,$addedCms);
},'Not an added or modified file'),'Migration modifies existing files only');
releasePreflight($cmsSite,$cmsBackup,$cmsPlan);
releaseCheck(file_get_contents($cmsSite.'/includes/session.php')==='old','CMS preflight read-only');
ob_start();
try { releaseActivate($cmsSite,$cmsBackup); } finally { ob_end_clean(); }
releaseCheck(file_get_contents($cmsSite.'/includes/session.php')==='new' &&
	file_get_contents($cmsSite.'/modules/users/users.inc.php')==='new','CMS session activation');
releaseRollback($cmsSite,$cmsBackup);
releaseCheck(file_get_contents($cmsSite.'/includes/session.php')==='old' &&
	file_get_contents($cmsSite.'/modules/users/users.inc.php')==='old','CMS session rollback');
// Follow-up: same exact live path, different baseline and restricted review set.
$loginManifest = array('base'=>NWD_CMS_LOGIN_BASE,'files'=>NWD_CMS_LOGIN_FILES,'check'=>$http['check']);
$loginComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_CMS_LOGIN_BASE),
	'merge_base_commit'=>array('sha'=>NWD_CMS_LOGIN_BASE),'files'=>array());
$loginSite = $root.'/cms-login-site';
$loginBackup = $root.'/cms-login-backup';
$loginPath = NWD_CMS_LOGIN_FILES[0];
fixtureWrite($loginSite.'/'.$loginPath,'old');
fixtureWrite($loginBackup.'/base/'.$loginPath,'old');
fixtureWrite($loginBackup.'/source/'.$loginPath,'new');
foreach (array_merge(NWD_CMS_LOGIN_FILES,NWD_CMS_LOGIN_REVIEW_FILES) as $path) {
	$loginComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1("blob 3\0new"));
}
$loginPlan = releasePlan($loginManifest,$loginComparison);
releaseCheck(array_column($loginPlan,'path')===NWD_CMS_LOGIN_FILES,'Exact CMS login scope');
foreach (array(
	array_replace($loginManifest,array('base'=>str_repeat('e',40))),
	array_replace($loginManifest,array('files'=>array('includes/session.php'))),
	array_replace($loginManifest,array('files'=>array($loginPath,'config.php'))),
	array_replace($loginManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),
		'Reject out-of-scope login repair');
}
foreach (array('extra','missing','added','review-removed') as $mutation) {
	$invalid = $loginComparison;
	$message = 'unrelated';
	if ($mutation === 'extra') {
		$invalid['files'][] = array('filename'=>'includes/core.php','status'=>'modified','sha'=>str_repeat('c',40));
	} elseif ($mutation === 'missing') {
		array_pop($invalid['files']);
	} elseif ($mutation === 'added') {
		$invalid['files'][0]['status'] = 'added';
		$message = 'Not an added or modified file';
	} else {
		$invalid['files'][1]['status'] = 'removed';
		$message = 'Invalid CMS login review file';
	}
	releaseCheck(releaseRejected(function () use ($loginManifest,$invalid) { releasePlan($loginManifest,$invalid); },$message),
		'Reject altered login comparison: '.$mutation);
}
releasePreflight($loginSite,$loginBackup,$loginPlan);
releaseCheck(file_get_contents($loginSite.'/'.$loginPath)==='old','Login preflight read-only');
ob_start();
try { releaseActivate($loginSite,$loginBackup); } finally { ob_end_clean(); }
releaseCheck(file_get_contents($loginSite.'/'.$loginPath)==='new','Login repair activation');
releaseRollback($loginSite,$loginBackup);
releaseCheck(file_get_contents($loginSite.'/'.$loginPath)==='old','Login repair rollback');
// Update-lookup failure is a separate, exact one-file migration.
$updateManifest = array('base'=>NWD_CMS_UPDATE_BASE,'files'=>NWD_CMS_UPDATE_FILES,'check'=>$http['check']);
$updateComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_CMS_UPDATE_BASE),
	'merge_base_commit'=>array('sha'=>NWD_CMS_UPDATE_BASE),'files'=>array());
$updateSite = $root.'/cms-update-site';
$updateBackup = $root.'/cms-update-backup';
$updatePath = NWD_CMS_UPDATE_FILES[0];
fixtureWrite($updateSite.'/'.$updatePath,'old');
fixtureWrite($updateBackup.'/base/'.$updatePath,'old');
fixtureWrite($updateBackup.'/source/'.$updatePath,'new');
foreach (array_merge(NWD_CMS_UPDATE_FILES,NWD_CMS_UPDATE_REVIEW_FILES) as $path) {
	$updateComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1("blob 3\0new"));
}
$updatePlan = releasePlan($updateManifest,$updateComparison);
releaseCheck(array_column($updatePlan,'path')===NWD_CMS_UPDATE_FILES,'Exact CMS update scope');
foreach (array(
	array_replace($updateManifest,array('base'=>str_repeat('e',40))),
	array_replace($updateManifest,array('files'=>array('includes/session.php'))),
	array_replace($updateManifest,array('files'=>array($updatePath,'config.php'))),
	array_replace($updateManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),
		'Reject out-of-scope update repair');
}
foreach (array('extra','missing','added','review-removed') as $mutation) {
	$invalid = $updateComparison;
	$message = 'unrelated';
	if ($mutation === 'extra') {
		$invalid['files'][] = array('filename'=>'includes/core.php','status'=>'modified','sha'=>str_repeat('c',40));
	} elseif ($mutation === 'missing') {
		array_pop($invalid['files']);
	} elseif ($mutation === 'added') {
		$invalid['files'][0]['status'] = 'added';
		$message = 'Not an added or modified file';
	} else {
		$invalid['files'][1]['status'] = 'removed';
		$message = 'Invalid CMS update review file';
	}
	releaseCheck(releaseRejected(function () use ($updateManifest,$invalid) { releasePlan($updateManifest,$invalid); },$message),
		'Reject altered update comparison: '.$mutation);
}
releasePreflight($updateSite,$updateBackup,$updatePlan);
releaseCheck(file_get_contents($updateSite.'/'.$updatePath)==='old','Update preflight read-only');
ob_start();
try { releaseActivate($updateSite,$updateBackup); } finally { ob_end_clean(); }
releaseCheck(file_get_contents($updateSite.'/'.$updatePath)==='new','Update repair activation');
releaseRollback($updateSite,$updateBackup);
releaseCheck(file_get_contents($updateSite.'/'.$updatePath)==='old','Update repair rollback');
// Exact minifier repair; no ordinary plugins/core/config allowlist expansion.
$minifyManifest = array('base'=>NWD_CMS_MINIFY_BASE,'files'=>NWD_CMS_MINIFY_FILES,'check'=>$http['check']);
$minifyComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_CMS_MINIFY_BASE),
	'merge_base_commit'=>array('sha'=>NWD_CMS_MINIFY_BASE),'files'=>array());
$minifySite = $root.'/cms-minify-site';
$minifyBackup = $root.'/cms-minify-backup';
foreach (NWD_CMS_MINIFY_FILES as $path) {
	fixtureWrite($minifySite.'/'.$path,'old');
	fixtureWrite($minifyBackup.'/base/'.$path,'old');
	fixtureWrite($minifyBackup.'/source/'.$path,'new');
}
foreach (array_merge(NWD_CMS_MINIFY_FILES,NWD_CMS_MINIFY_REVIEW_FILES) as $path) {
	$minifyComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1("blob 3\0new"));
}
$minifyPlan = releasePlan($minifyManifest,$minifyComparison);
releaseCheck(array_column($minifyPlan,'path')===NWD_CMS_MINIFY_FILES,'Exact CMS minify scope');
foreach (array(
	array_replace($minifyManifest,array('base'=>str_repeat('e',40))),
	array_replace($minifyManifest,array('files'=>array(NWD_CMS_MINIFY_FILES[0]))),
	array_replace($minifyManifest,array('files'=>array_reverse(NWD_CMS_MINIFY_FILES))),
	array_replace($minifyManifest,array('files'=>array_merge(NWD_CMS_MINIFY_FILES,array('config.php')))),
	array_replace($minifyManifest,array('files'=>array_merge(NWD_CMS_MINIFY_FILES,array('plugins/minify/php5.4/minify.php')))),
	array_replace($minifyManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),
		'Reject out-of-scope minify repair');
}
foreach (array('extra','missing','added','review-removed') as $mutation) {
	$invalid = $minifyComparison;
	$message = 'unrelated';
	if ($mutation === 'extra') {
		$invalid['files'][] = array('filename'=>'includes/core.php','status'=>'modified','sha'=>str_repeat('c',40));
	} elseif ($mutation === 'missing') {
		array_pop($invalid['files']);
	} elseif ($mutation === 'added') {
		$invalid['files'][0]['status'] = 'added';
		$message = 'Not an added or modified file';
	} else {
		$invalid['files'][2]['status'] = 'removed';
		$message = 'Invalid CMS minify review file';
	}
	releaseCheck(releaseRejected(function () use ($minifyManifest,$invalid) { releasePlan($minifyManifest,$invalid); },$message),
		'Reject altered minify comparison: '.$mutation);
}
releasePreflight($minifySite,$minifyBackup,$minifyPlan);
foreach (NWD_CMS_MINIFY_FILES as $path) {
	releaseCheck(file_get_contents($minifySite.'/'.$path)==='old','Minify preflight read-only: '.$path);
}
ob_start();
try { releaseActivate($minifySite,$minifyBackup); } finally { ob_end_clean(); }
foreach (NWD_CMS_MINIFY_FILES as $path) {
	releaseCheck(file_get_contents($minifySite.'/'.$path)==='new','Minify repair activation: '.$path);
}
releaseRollback($minifySite,$minifyBackup);
foreach (NWD_CMS_MINIFY_FILES as $path) {
	releaseCheck(file_get_contents($minifySite.'/'.$path)==='old','Minify repair rollback: '.$path);
}
// Stage 16.4.2: exact single-file Apache migration and protected scope.
$accessManifest = array('base'=>NWD_WEB_ACCESS_BASE,'files'=>NWD_WEB_ACCESS_FILES,'check'=>$http['check']);
$accessComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_WEB_ACCESS_BASE),
	'merge_base_commit'=>array('sha'=>NWD_WEB_ACCESS_BASE),'files'=>array());
$accessSite = $root.'/web-access-site';
$accessBackup = $root.'/web-access-backup';
$accessPath = '.htaccess';
$accessBase = "RewriteEngine On\n";
// The 7.3 Compose runtime can overlay .htaccess. The gate transfers the exact
// checkout bytes with a checksum; native CI/isolated 8.4 use the checkout file.
$accessEncoded = getenv('NWD_QG_HTACCESS_B64');
$accessSha = getenv('NWD_QG_HTACCESS_SHA256');
if ($accessEncoded !== false || $accessSha !== false) {
	if (getenv('NWD_LOCAL') !== '1' || !is_string($accessEncoded) || !is_string($accessSha) ||
		strlen($accessEncoded) > 21848 || !preg_match('/^[a-f0-9]{64}$/D',$accessSha)) {
		throw new RuntimeException('Invalid repository web access source receipt');
	}
	$accessCandidate = base64_decode($accessEncoded,true);
	if (!is_string($accessCandidate) || $accessCandidate === '' || strlen($accessCandidate) > 16384 ||
		!hash_equals($accessSha,hash('sha256',$accessCandidate))) {
		throw new RuntimeException('Repository web access source mismatch');
	}
	echo 'WEB_ACCESS_SOURCE=repository-transfer'.PHP_EOL;
} else {
	$accessCandidate = file_get_contents(__DIR__.'/../.htaccess');
	if (!is_string($accessCandidate) || $accessCandidate === '') {
		throw new RuntimeException('Missing checkout web access source');
	}
	echo 'WEB_ACCESS_SOURCE=checkout'.PHP_EOL;
}
foreach (array_merge(NWD_WEB_ACCESS_FILES,NWD_WEB_ACCESS_REVIEW_FILES) as $path) {
	$value = $path === $accessPath ? $accessCandidate : 'review';
	$accessComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1('blob '.strlen($value)."\0".$value));
}
releaseCheck(!releasePathAllowed('.htaccess') && !releasePathAllowed('config.php'),'Ordinary releases still reject root configuration');
// The Beget frontend returns 405 for /.env before Apache processes the
// candidate. The exception must not change any other probe or release scope.
$begetEnvProbe = array('device'=>'desktop','path'=>'/.env','status'=>405,'contains'=>'405');
$begetEnvManifest = $accessManifest;
$begetEnvManifest['check']['checks'][] = $begetEnvProbe;
$begetEnvPlan = releaseHttpPlan($begetEnvManifest);
releaseCheck(end($begetEnvPlan)===$begetEnvProbe,'Scoped Beget env denial is accepted');
foreach (array(
	array('path'=>'/docs/ARCHITECTURE.md'),
	array('path'=>'/.env.local'),
	array('device'=>'mobile'),
	array('contains'=>'403'),
	array('status'=>301)
) as $mutation) {
	$invalid = $accessManifest;
	$invalid['check']['checks'][] = array_replace($begetEnvProbe,$mutation);
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'Invalid HTTP smoke check'),'Reject unrelated Beget denial exception');
}
$invalid = $http;
$invalid['check']['checks'][] = $begetEnvProbe;
releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'Invalid HTTP smoke check'),'Ordinary release cannot expect 405');
$invalid = $http;
$invalid['check'] = array('type'=>'http','path'=>'/.env','status'=>405,'contains'=>'405');
releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'Invalid HTTP smoke check'),'Single HTTP check cannot expect 405');
$accessPlan = releasePlan($accessManifest,$accessComparison);
releaseCheck(array_column($accessPlan,'path')===array('.htaccess'),'Exact root web access scope');
foreach (array(
	array_replace($accessManifest,array('base'=>str_repeat('e',40))),
	array_replace($accessManifest,array('files'=>array('.htaccess','config.php'))),
	array_replace($accessManifest,array('files'=>array('tools/.htaccess'))),
	array_replace($accessManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),'Reject out-of-scope web access manifest');
}
foreach (array('extra','missing','added','review-removed') as $mutation) {
	$invalid = $accessComparison;
	$message = 'unrelated';
	if ($mutation === 'extra') {
		$invalid['files'][] = array('filename'=>'config.php','status'=>'modified','sha'=>str_repeat('c',40));
	} elseif ($mutation === 'missing') {
		array_pop($invalid['files']);
	} elseif ($mutation === 'added') {
		$invalid['files'][0]['status'] = 'added'; $message = 'Invalid web access file';
	} else {
		$invalid['files'][1]['status'] = 'removed'; $message = 'Invalid web access file';
	}
	releaseCheck(releaseRejected(function () use ($accessManifest,$invalid) { releasePlan($accessManifest,$invalid); },$message),'Reject altered web access comparison: '.$mutation);
}
// The actual Apache execution is exercised separately in an isolated container.
$accessDeny = strpos($accessCandidate,'# NWD 16.4.2:');
$accessRedirects = strpos($accessCandidate,'# NWD editorial /articles/');
releaseCheck($accessDeny !== false && $accessRedirects !== false && $accessDeny < $accessRedirects,'Deny rules precede public redirects');
preg_match_all('~^RewriteRule (\S+) - \[F,NC\]\r?$~m',$accessCandidate,$accessRules);
releaseCheck(count($accessRules[1])===3,'Three narrow denial patterns');
foreach (array(
	'docs','docs/ARCHITECTURE.md','scripts/quality-gate-tests.json','tools/file-release/release.json',
	'config.php','config.php.bak','config.example.php','CONFIG.PHP/extra','config.php~',
	'.env','.env.local','.git/config','.github/workflows/test.yml','.local/site/config.php',
	'backups/export.sql','tmp/logs/errors.log'
) as $path) {
	$blocked=false;
	foreach ($accessRules[1] as $rule) { if (preg_match('~'.str_replace('~','\\~',$rule).'~i',$path)) { $blocked=true; break; } }
	releaseCheck($blocked,'Block internal path: '.$path);
}
foreach (array(
	'','articles/','services/','biblioteka/','redaktsiya/index.php','redaktsiya/assets/app.js',
	'custom/energo/js/site.js','userfls/ufiles/file.pdf','cache/css/site.css','robots.txt','sitemap.xml',
	'.well-known/acme-challenge/file','toolshed/','docs-public/','configurator/','tmp/public.pdf'
) as $path) {
	$blocked=false;
	foreach ($accessRules[1] as $rule) { if (preg_match('~'.str_replace('~','\\~',$rule).'~i',$path)) { $blocked=true; break; } }
	releaseCheck(!$blocked,'Keep public path: '.$path);
}
fixtureWrite($accessSite.'/'.$accessPath,$accessBase);
fixtureWrite($accessBackup.'/base/'.$accessPath,$accessBase);
fixtureWrite($accessBackup.'/source/'.$accessPath,$accessCandidate);
releasePreflight($accessSite,$accessBackup,$accessPlan);
releaseCheck(file_get_contents($accessSite.'/'.$accessPath)===$accessBase,'Web access preflight read-only');
ob_start();
try { releaseActivate($accessSite,$accessBackup); } finally { ob_end_clean(); }
releaseCheck(file_get_contents($accessSite.'/'.$accessPath)===$accessCandidate,'Web access activation');
releaseRollback($accessSite,$accessBackup);
releaseCheck(file_get_contents($accessSite.'/'.$accessPath)===$accessBase,'Web access rollback');
// Stage 16.4.3: independent exact root header release, preserving earlier access rules.
$headersManifest = array('base'=>NWD_SECURITY_HEADERS_BASE,'files'=>NWD_SECURITY_HEADERS_FILES,'check'=>$begetEnvManifest['check']);
$headersComparison = array('status'=>'ahead','base_commit'=>array('sha'=>NWD_SECURITY_HEADERS_BASE),
	'merge_base_commit'=>array('sha'=>NWD_SECURITY_HEADERS_BASE),'files'=>array());
foreach (array_merge(NWD_SECURITY_HEADERS_FILES,NWD_SECURITY_HEADERS_REVIEW_FILES) as $path) {
	$value = $path === '.htaccess' ? $accessCandidate : 'review';
	$headersComparison['files'][] = array('filename'=>$path,'status'=>'modified','sha'=>sha1('blob '.strlen($value)."\0".$value));
}
$headersPlan=releasePlan($headersManifest,$headersComparison);
releaseCheck(array_column($headersPlan,'path')===array('.htaccess'),'Exact security headers scope');
$headersProbes=releaseHttpPlan($headersManifest);
releaseCheck(end($headersProbes)===$begetEnvProbe,'Security headers retains exact Beget env exception');
foreach (array(
	array_replace($headersManifest,array('base'=>str_repeat('e',40))),
	array_replace($headersManifest,array('files'=>array('.htaccess','config.php'))),
	array_replace($headersManifest,array('check'=>array('type'=>'article-list')))
) as $invalid) {
	releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'allowlist'),'Reject out-of-scope security headers manifest');
}
$invalid=$headersManifest;
$invalid['check']['checks'][count($invalid['check']['checks'])-1]['path']='/docs/ARCHITECTURE.md';
releaseCheck(releaseRejected(function () use ($invalid) { releaseManifest($invalid); },'Invalid HTTP smoke check'),'Security headers cannot accept unrelated 405');
foreach (array('extra','missing','added','review-removed') as $mutation) {
	$invalid=$headersComparison;$message='unrelated';
	if ($mutation==='extra') $invalid['files'][]=array('filename'=>'config.php','status'=>'modified','sha'=>str_repeat('c',40));
	elseif ($mutation==='missing') array_pop($invalid['files']);
	elseif ($mutation==='added') { $invalid['files'][0]['status']='added';$message='Invalid security headers file'; }
	else { $invalid['files'][1]['status']='removed';$message='Invalid security headers file'; }
	releaseCheck(releaseRejected(function () use ($headersManifest,$invalid) { releasePlan($headersManifest,$invalid); },$message),'Reject altered security headers comparison: '.$mutation);
}
$headersStart=strpos($accessCandidate,'# NWD 16.4.3:');
$headersEnd=strpos($accessCandidate,'# End NWD 16.4.3');
releaseCheck($headersStart!==false && $headersEnd!==false && $headersStart<$headersEnd &&
	strpos($accessCandidate,'<IfModule mod_headers.c>')<$headersStart,'Security headers inside mod_headers block');
$headersBlock=substr($accessCandidate,$headersStart,$headersEnd-$headersStart);
foreach (array('X-Content-Type-Options'=>'nosniff','X-Frame-Options'=>'SAMEORIGIN','Referrer-Policy'=>'strict-origin-when-cross-origin') as $header=>$value) {
	releaseCheck(substr_count($headersBlock,'Header onsuccess unset '.$header.' "')===1 &&
		substr_count($headersBlock,'Header always set '.$header.' "'.$value.'"')===1,'Normalize public header: '.$header);
}
releaseCheck(substr_count($headersBlock,'(?:redaktsiya|adm|admin)')===12 &&
	substr_count($headersBlock,'%{THE_REQUEST}')===6,'Exclude editor and legacy admin on both header tables');
releaseCheck(substr_count($headersBlock,'Header always set Strict-Transport-Security "max-age=300"')===1 &&
	substr_count($headersBlock,"req_novary('X-Forwarded-Proto')")===2 &&
	substr_count($headersBlock,'nwdelectricity[.]ru')===2,'Short HSTS on canonical HTTPS only');
releaseCheck(stripos($headersBlock,'includeSubDomains')===false && stripos($headersBlock,'Permissions-Policy')===false &&
	stripos($headersBlock,'Content-Security-Policy')===false,'Do not deploy broader policies');
echo 'FILE_RELEASE_BEHAVIOR_OK='.$checks.PHP_EOL;
} finally {
	if (is_dir($root)) {
		$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($items as $item) { if ($item->isDir()) { rmdir($item->getPathname()); } else { unlink($item->getPathname()); } }
		rmdir($root);
	}
}
