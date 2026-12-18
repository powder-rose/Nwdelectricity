<?php
/** CLI-only update of the existing native continuity record; no production page creation. */
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','clear-cache','prepare-local-forms','bootstrap-local'));
require_once __DIR__.'/installer-runtime.php';
$root=nwdInstallerBootstrap($options['root'] ?? dirname(__DIR__),'CONTINUITY');
$copy=require dirname(__DIR__).'/custom/energo/themes/continuity_content.php';
require_once __DIR__.'/phase-neutral-schema.php';require_once __DIR__.'/continuity-page.php';
$stage='initialization';
require_once __DIR__.'/installer-backup.php';
$transaction=new NwdInstallerTransaction();
try {
    if(isset($options['clear-cache'])){nwdInstallerClearCache($root);echo "CONTINUITY_CACHE_OK\n";exit;}
    $db=panelDb();$lang=panelLanguage();
    if(isset($options['prepare-local-forms'])){nwdPrepareLocalFeedbackSchema($db,DB_PREFIX,getenv('NWD_LOCAL')==='1');exit;}
    if(defined('CACHE_MEMCACHED') && CACHE_MEMCACHED){throw new RuntimeException('Use the native cache reset before installing with Memcached');}
    $transaction->begin($db);
    if(isset($options['rollback'])){
        $saved=nwdInstallerReadBackup($options['rollback'],$root,'path',$copy['path']);
        nwdCtnRollback($copy,$saved);$transaction->commit();nwdInstallerClearCache($root);echo "CONTINUITY_ROLLBACK_OK\n";exit;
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
    if(isset($options['check'])){$transaction->rollback();echo "CONTINUITY_PREFLIGHT_OK\n";exit;}
    if(empty($options['backup'])){throw new RuntimeException('Private --backup file is required');}
    nwdInstallerWriteBackup($options['backup'],$root,$record,'path',$copy['path']);
    $transaction->commit();$stage='cache';nwdInstallerClearCache($root);echo 'CONTINUITY_PAGE_ID='.$record['id']."\nCONTINUITY_DATABASE_OK\n";
} catch(Throwable $error){
    nwdInstallerFail('CONTINUITY',$stage,$error,$transaction);
}
