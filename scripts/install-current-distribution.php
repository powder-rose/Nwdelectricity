<?php
/** Local-only activation of the existing technical page, without a price or a new form. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','bootstrap-local'));
require_once __DIR__.'/installer-runtime.php';
$root=nwdInstallerBootstrap($options['root'] ?? dirname(__DIR__),'CURRENT_DISTRIBUTION');
require_once __DIR__.'/installer-backup.php';
require_once __DIR__.'/tehotchet-page.php';
$copy=require dirname(__DIR__).'/custom/energo/themes/current_distribution_content.php';
$transaction=new NwdInstallerTransaction();
$stage='local-guard';
try {
    if (getenv('NWD_LOCAL')!=='1') { throw new RuntimeException('NWD_LOCAL=1 is required'); }
    require_once $root.'/config.php';
    if (!defined('DB_URL') || parse_url(DB_URL,PHP_URL_HOST)!=='db') { throw new RuntimeException('Local Docker database only'); }
    if (defined('CACHE_MEMCACHED') && CACHE_MEMCACHED) { throw new RuntimeException('Use native cache reset before installation'); }
    $db=panelDb();$lang=panelLanguage();
    if (!preg_match('/^[1-9][0-9]*$/D',(string)$lang)) { throw new RuntimeException('Invalid native language'); }
    $transaction->begin($db);
    if (isset($options['rollback'])) {
        $saved=nwdInstallerReadBackup($options['rollback'],$root,'path',$copy['path']);
        nwdTrpRollback($copy,$saved);
        $transaction->commit();nwdInstallerClearCache($root);echo "CURRENT_DISTRIBUTION_ROLLBACK_OK\n";exit;
    }
    $stage='target-route';
    $target=nwdTrpRoute('services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem');
    $row=$target['row']??array();
    if (!$target || ($row['trash']??'1')!=='0' || ($row['act'.$lang]??'0')!=='1' || ($row['access']??'1')!=='0' || ($row['theme']??'')!=='cables.php') {
        throw new RuntimeException('Public cable testing route with native cables theme is required');
    }
    $view=file_get_contents($root.'/custom/energo/themes/functions/show_cables_content.php');
    if ($view===false || strpos($view,'id="raschet-stoimosti"')===false || strpos($view,'template="cables"')===false) {
        throw new RuntimeException('Target form anchor is missing');
    }
    $stage='service-route';
    $check=isset($options['check']);
    if (!$check && empty($options['backup'])) { throw new RuntimeException('Private --backup file is required'); }
    $record=nwdTrpInstall($copy,$lang,isset($options['bootstrap-local']),$check);
    if ($check) { $transaction->rollback();echo "CURRENT_DISTRIBUTION_TARGET_OK\nCURRENT_DISTRIBUTION_PRICE_PLAN=UNCHANGED\nCURRENT_DISTRIBUTION_PREFLIGHT_OK\n";exit; }
    nwdInstallerWriteBackup($options['backup'],$root,$record,'path',$copy['path']);
    $transaction->commit();$stage='cache';nwdInstallerClearCache($root);
    echo 'CURRENT_DISTRIBUTION_PAGE_ID='.$record['id']."\nCURRENT_DISTRIBUTION_TARGET_OK\nCURRENT_DISTRIBUTION_DATABASE_OK\n";
} catch (Throwable $error) {
    nwdInstallerFail('CURRENT_DISTRIBUTION',$stage,$error,$transaction);
}
