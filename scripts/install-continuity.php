<?php
/** CLI-only update of the existing native continuity record; no production page creation. */
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','clear-cache','prepare-local-forms','bootstrap-local'));
$root=realpath($options['root'] ?? dirname(__DIR__));
if (!$root || !is_file($root.'/config.php')) { fwrite(STDERR,"CONTINUITY_FAILED=Site config not found\n");exit(1); }
define('DIAFAN',true);define('NWD_PANEL',true);define('ABSOLUTE_PATH',$root.'/');
require_once $root.'/redaktsiya/lib/db.php';
$copy=require dirname(__DIR__).'/custom/energo/themes/continuity_content.php';
require_once __DIR__.'/phase-neutral-schema.php';require_once __DIR__.'/continuity-page.php';
$stage='initialization';
require_once __DIR__.'/installer-filesystem.php';
try {
    if(isset($options['clear-cache'])){nwdInstallerClearCache($root);echo "CONTINUITY_CACHE_OK\n";exit;}
    $db=panelDb();$lang=panelLanguage();
    if(isset($options['prepare-local-forms'])){nwdPrepareLocalFeedbackSchema($db,DB_PREFIX,getenv('NWD_LOCAL')==='1');exit;}
    if(defined('CACHE_MEMCACHED') && CACHE_MEMCACHED){throw new RuntimeException('Use the native cache reset before installing with Memcached');}
    $db->begin_transaction();
    if(isset($options['rollback'])){
        $file=nwdInstallerPrivateBackupPath($options['rollback'],$root);$saved=json_decode(file_get_contents($file),true);
        if(!$saved){throw new RuntimeException('Invalid backup');}
        nwdCtnRollback($copy,$saved);$db->commit();nwdInstallerClearCache($root);echo "CONTINUITY_ROLLBACK_OK\n";exit;
    }
    $stage='callback-assets';foreach(array('js/jquery.fancybox.min.js','css/jquery.fancybox.min.css') as $asset){if(!is_file($root.'/'.$asset)){throw new RuntimeException('Native callback asset missing: '.$asset);}}
    $stage='native-form';$missing=nwdFeedbackSchemaMissing($db,DB_PREFIX);
    if($missing){throw new RuntimeException('Missing native form tables: '.implode(',',$missing));}
    $form=panelRow('SELECT id FROM '.panelTable('site')." WHERE id=27 AND module_name='feedback' AND trash='0'");
    $types=panelRows('SELECT type FROM '.panelTable('feedback_param')." WHERE site_id=27 AND trash='0'");
    if(!$form){throw new RuntimeException('Native feedback form 27 not found');}
    foreach(array('text','phone','email','textarea') as $type){if(!in_array($type,array_column($types,'type'),true)){throw new RuntimeException('Native form requires '.$type);}}
    $stage='related-links';nwdCtnRelated($lang,getenv('NWD_LOCAL')==='1');
    $stage='existing-route';$record=nwdCtnInstall($copy,$lang,isset($options['bootstrap-local']),isset($options['check']));
    if(isset($options['check'])){$db->rollback();echo "CONTINUITY_PREFLIGHT_OK\n";exit;}
    if(empty($options['backup'])){throw new RuntimeException('Private --backup file is required');}
    $backup=nwdInstallerPrivateBackupPath($options['backup'],$root);$handle=fopen($backup,'x');if(!$handle){throw new RuntimeException('Cannot create private backup');}chmod($backup,0600);
    $encoded=json_encode($record,JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);$written=fwrite($handle,$encoded);fclose($handle);
    if($written!==strlen($encoded)){throw new RuntimeException('Cannot write complete rollback record');}
    $db->commit();$stage='cache';nwdInstallerClearCache($root);echo 'CONTINUITY_PAGE_ID='.$record['id']."\nCONTINUITY_DATABASE_OK\n";
} catch(Throwable $error){
    if(isset($db)){try{$db->rollback();}catch(Throwable $ignored){}}
    $message=$error instanceof mysqli_sql_exception ? 'Database operation failed MYSQL_CODE='.(int)$error->getCode():$error->getMessage();
    fwrite(STDERR,'CONTINUITY_FAILED='.$message.' STAGE='.$stage."\n");exit(1);
}
