<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$operation=$argv[1] ?? '';
$source=realpath($argv[2] ?? '');$site=realpath($argv[3] ?? '');$backup=realpath($argv[4] ?? '');
if (!$source || !$site || !$backup) { throw new RuntimeException('Invalid release directories'); }
$manifest=json_decode(file_get_contents($source.'/tools/article-sort/release.json'),true,512,JSON_THROW_ON_ERROR);
function releaseHash($path) { return hash('sha256',str_replace("\r\n","\n",file_get_contents($path))); }
function releasePath($root,$relative) {
    if (!preg_match('~^[a-zA-Z0-9_./-]+$~D',$relative) || strpos($relative,'..')!==false || $relative[0]==='/') { throw new RuntimeException('Invalid release path'); }
    $path=$root;
    foreach (explode('/',$relative) as $part) { $path.='/'.$part;if (is_link($path)) { throw new RuntimeException('Symlink in release path'); } }
    return $path;
}
function releaseWrite($from,$to) {
    $temporary=tempnam(dirname($to),'.nwd-article-sort-');
    if (!$temporary || dirname($temporary)!==dirname($to)) { throw new RuntimeException('Cannot stage release file'); }
    try {
        if (!copy($from,$temporary) || !chmod($temporary,0644) || !rename($temporary,$to)) { throw new RuntimeException('Atomic file replacement failed'); }
    } finally {
        if (is_file($temporary)) { unlink($temporary); }
    }
}
$live=array_filter($manifest['files'],function($file) { return !empty($file['live']); });
if ($operation==='preflight') {
    foreach ($manifest['files'] as $file) {
        $from=releasePath($source,$file['path']);
        if (!is_file($from) || releaseHash($from)!==$file['sha256']) { throw new RuntimeException('Release source hash failed: '.$file['path']); }
    }
    foreach ($live as $file) {
        $target=releasePath($site,$file['path']);
        if (!is_file($target) || !in_array(releaseHash($target),array($file['base'],$file['sha256']),true)) { throw new RuntimeException('SOURCE_CONFLICT_NO_SITE_FILES_CHANGED='.$file['path']); }
    }
    foreach ($live as $file) {
        $saved=releasePath($backup,'files/'.$file['path']);
        if (!is_dir(dirname($saved)) && !mkdir(dirname($saved),0700,true)) { throw new RuntimeException('Cannot create backup directory'); }
        if (!copy(releasePath($site,$file['path']),$saved)) { throw new RuntimeException('Cannot back up release file'); }
    }
    file_put_contents($backup.'/activated.json','[]');
    echo "SOURCE_PREFLIGHT_OK\n";
} elseif ($operation==='install') {
    $activated=json_decode(file_get_contents($backup.'/activated.json'),true,512,JSON_THROW_ON_ERROR);
    foreach ($live as $file) {
        $target=releasePath($site,$file['path']);
        if (releaseHash($target)===$file['sha256']) { continue; }
        $saved=releasePath($backup,'files/'.$file['path']);
        if (releaseHash($target)!==releaseHash($saved)) { throw new RuntimeException('Live file changed after preflight'); }
        $activated[]=$file['path'];
        if (file_put_contents($backup.'/activated.json',json_encode($activated))===false) { throw new RuntimeException('Cannot record activation'); }
        releaseWrite(releasePath($source,$file['path']),$target);
    }
    echo "ARTICLE_SORT_FILES_OK\n";
} elseif ($operation==='verify') {
    foreach ($live as $file) { if (releaseHash(releasePath($site,$file['path']))!==$file['sha256']) { throw new RuntimeException('Installed file hash failed'); } }
    echo "ARTICLE_SORT_FILES_VERIFIED\n";
} elseif ($operation==='restore') {
    $activated=json_decode(file_get_contents($backup.'/activated.json'),true,512,JSON_THROW_ON_ERROR);
    foreach (array_reverse($activated) as $path) { releaseWrite(releasePath($backup,'files/'.$path),releasePath($site,$path)); }
    echo "ARTICLE_SORT_FILES_RESTORED\n";
} else { throw new RuntimeException('Unknown release operation'); }
