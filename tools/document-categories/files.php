<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$operation=$argv[1]??'';$source=realpath($argv[2]??'');$site=realpath($argv[3]??'');$backup=realpath($argv[4]??'');
if(!$source||!$site||!$backup){throw new RuntimeException('Invalid release directories');}
$manifest=json_decode(file_get_contents($source.'/tools/document-categories/release.json'),true,512,JSON_THROW_ON_ERROR);
function libraryHash($path){return is_file($path)?hash('sha256',str_replace("\r\n","\n",file_get_contents($path))):null;}
function libraryPath($root,$relative){
    if(!preg_match('~^[a-zA-Z0-9_./-]+$~D',$relative)||strpos($relative,'..')!==false||$relative[0]==='/'){throw new RuntimeException('Invalid release path');}
    $path=$root;foreach(explode('/',$relative)as$part){$path.='/'.$part;if(is_link($path)){throw new RuntimeException('Symlink in release path');}}
    return $path;
}
function libraryWrite($from,$to){
    if(!is_dir(dirname($to))&&!mkdir(dirname($to),0755,true)){throw new RuntimeException('Cannot create target directory');}
    $tmp=tempnam(dirname($to),'.nwd-document-categories-');
    if(!$tmp||dirname($tmp)!==dirname($to)){throw new RuntimeException('Cannot stage file');}
    try{if(!copy($from,$tmp)||!chmod($tmp,0644)||!rename($tmp,$to)){throw new RuntimeException('Atomic replacement failed');}}
    finally{if(is_file($tmp)){unlink($tmp);}}
}
function libraryRecord($backup,$activated){
    $json=json_encode($activated,JSON_THROW_ON_ERROR);
    $tmp=tempnam($backup,'.activation-');
    if(!$tmp||file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$backup.'/activated.json')){throw new RuntimeException('Cannot record activation');}
}
$live=array_values(array_filter($manifest['files'],function($f){return !empty($f['live']);}));
if($operation==='preflight'){
    foreach($manifest['files'] as $f){if(libraryHash(libraryPath($source,$f['path']))!==$f['sha256']){throw new RuntimeException('Source hash mismatch: '.$f['path']);}}
    $before=array();
    foreach($live as $f){
        $file=libraryPath($site,$f['path']);$hash=libraryHash($file);
        if(!in_array($hash,array_merge(array($f['base'],$f['sha256']),$f['previous']??array()),true)||(file_exists($file)&&!is_file($file))){throw new RuntimeException('SOURCE_CONFLICT_NO_SITE_FILES_CHANGED='.$f['path']);}
        $before[$f['path']]=$hash;
        if($hash!==null){
            $saved=libraryPath($backup,'files/'.$f['path']);
            if(!is_dir(dirname($saved))&&!mkdir(dirname($saved),0700,true)){throw new RuntimeException('Cannot create backup folder');}
            if(!copy($file,$saved)){throw new RuntimeException('Cannot back up file');}
        }
    }
    file_put_contents($backup.'/before.json',json_encode($before,JSON_THROW_ON_ERROR));
    libraryRecord($backup,array());echo "SOURCE_PREFLIGHT_OK\n";
}elseif($operation==='install'||$operation==='restore'){
    $before=json_decode(file_get_contents($backup.'/before.json'),true,512,JSON_THROW_ON_ERROR);
    $activated=json_decode(file_get_contents($backup.'/activated.json'),true,512,JSON_THROW_ON_ERROR);
    if($operation==='install'){
        // New dependencies before common templates.
        usort($live,function($a,$b){return (($a['base']===null?0:1)<=>($b['base']===null?0:1));});
        foreach($live as $f){
            $path=$f['path'];$target=libraryPath($site,$path);$hash=libraryHash($target);
            if($hash===$f['sha256']){continue;}
            if($hash!==$before[$path]){throw new RuntimeException('Live file changed after preflight: '.$path);}
            $activated[]=$path;libraryRecord($backup,$activated);
            libraryWrite(libraryPath($source,$path),$target);
        }
        echo "DOCUMENT_CATEGORIES_FILES_OK\n";
    }else{
        $byPath=array_column($live,null,'path');
        foreach(array_reverse($activated)as$path){
            $target=libraryPath($site,$path);$hash=libraryHash($target);
            if($hash===$before[$path]){continue;}
            if($hash!==$byPath[$path]['sha256']){throw new RuntimeException('File changed independently; rollback stopped: '.$path);}
            if($before[$path]===null){if(!unlink($target)){throw new RuntimeException('Cannot remove added file');}}
            else{libraryWrite(libraryPath($backup,'files/'.$path),$target);}
        }
        echo "DOCUMENT_CATEGORIES_FILES_RESTORED\n";
    }
}elseif($operation==='verify'){
    foreach($live as $f){if(libraryHash(libraryPath($site,$f['path']))!==$f['sha256']){throw new RuntimeException('Installed file hash failed: '.$f['path']);}}
    echo "DOCUMENT_CATEGORIES_FILES_VERIFIED\n";
}else{throw new RuntimeException('Unknown release operation');}
