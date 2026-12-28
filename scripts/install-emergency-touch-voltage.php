<?php
/** Local-only native route and price catalogue update; both records in one transaction. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','bootstrap-local'));
require_once __DIR__.'/installer-runtime.php';
$root=nwdInstallerBootstrap($options['root'] ?? dirname(__DIR__),'EMERGENCY_TOUCH_VOLTAGE');
require_once __DIR__.'/installer-backup.php';
require_once __DIR__.'/tehotchet-page.php';
require_once __DIR__.'/emergency-touch-voltage-price.php';
$copy=require dirname(__DIR__).'/custom/energo/themes/emergency_touch_voltage_content.php';
$transaction=new NwdInstallerTransaction();
$stage='local-guard';
try {
    if (getenv('NWD_LOCAL')!=='1') { throw new RuntimeException('NWD_LOCAL=1 is required'); }
    require_once $root.'/config.php';
    if (!defined('DB_URL') || parse_url(DB_URL,PHP_URL_HOST)!=='db') {
        throw new RuntimeException('Local Docker database only (NWD_LOCAL=1, host db)');
    }
    if (defined('CACHE_MEMCACHED') && CACHE_MEMCACHED) { throw new RuntimeException('Use native cache reset before installation'); }
    $db=panelDb();$lang=panelLanguage();
    if (!preg_match('/^[1-9][0-9]*$/D',(string)$lang)) { throw new RuntimeException('Invalid native language'); }
    $transaction->begin($db);
    $stage='storage';
    // Check exactly the tables that may be written by this installation.
    $existing=nwdTrpRoute($copy['path']);
    $tables=array('site','map_index');
    if ($existing) { $tables[]=$existing['table']; }
    if (!$existing || isset($options['rollback'])) { $tables[]='rewrite';$tables[]='site_parents'; }
    foreach (array_unique($tables) as $table) {
        $engine=panelRow('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',array(DB_PREFIX.$table));
        if (!$engine || strcasecmp($engine['ENGINE'],'InnoDB')!==0) { throw new RuntimeException('Transactional table required: '.$table); }
    }
    $stage='prices';
    $price=nwdTrpRoute('ceny');
    $field='text'.$lang;
    if (!$price || $price['table']!=='site' || ($price['row']['trash']??'1')!=='0' || ($price['row']['act'.$lang]??'0')!=='1'
        || ($price['row']['access']??'1')!=='0' || !isset($price['row'][$field],$price['row']['timeedit'])) {
        throw new RuntimeException('Public native price record not found');
    }
    $oldPrice=$price['row'][$field];$priceId=(int)$price['element_id'];
    if (isset($options['rollback'])) {
        $saved=nwdInstallerReadBackup($options['rollback'],$root,'path',$copy['path']);
        $p=$saved['prices'] ?? array();
        if (($p['id']??null)!==$priceId || ($p['field']??null)!==$field || !hash_equals($p['after']??'',hash('sha256',$oldPrice))) {
            throw new RuntimeException('Price catalogue has changed after installation');
        }
        if (!empty($saved['expert_map'])) {
            $m=$saved['expert_map'];
            $current=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',array($saved['module'],$saved['type'],(int)$saved['id']));
            if ($current!==$m['after']) { throw new RuntimeException('Expert sitemap changed after installation'); }
            panelQuery('UPDATE '.panelTable('map_index').' SET timeedit=? WHERE module_name=? AND element_type=? AND element_id=?',array($m['before'][0]['timeedit'],$saved['module'],$saved['type'],(int)$saved['id']));
        }
        nwdTrpRollback($copy,$saved);
        if (!empty($p['changed'])) {
            panelQuery('UPDATE '.panelTable('site').' SET `'.$field.'`=?,timeedit=? WHERE id=?',array($p['before'],$p['timeedit'],$priceId));
        }
        $transaction->commit();nwdInstallerClearCache($root);echo "EMERGENCY_TOUCH_VOLTAGE_ROLLBACK_OK\n";exit;
    }
    $newPrice=nwdEmergencyTouchVoltagePriceCatalog($oldPrice);
    $stage='main-service';
    $main=nwdTrpRoute('services/izmerenie-napryazheniya-prikosnoveniya-i-shaga');
    $row=$main['row']??array();
    if (!$main || ($row['theme']??'')!=='touch_step_voltage.php' || ($row['trash']??'1')!=='0'
        || ($row['act'.$lang]??'0')!=='1' || ($row['access']??'1')!=='0' ||
        strpos(file_get_contents($root.'/custom/energo/themes/functions/show_touch_step_voltage_content.php'),'raschet-stoimosti')===false) {
        throw new RuntimeException('Install the approved main service and native form first');
    }
    $stage='service-route';
    $record=nwdTrpInstall($copy,$lang,isset($options['bootstrap-local']),isset($options['check']));
    if (isset($options['check'])) {
        $transaction->rollback();echo 'EMERGENCY_TOUCH_VOLTAGE_PRICE_PLAN='.($oldPrice===$newPrice?'ALREADY_CURRENT':'REMOVE_LEGACY_ONLY')."\nEMERGENCY_TOUCH_VOLTAGE_PREFLIGHT_OK\n";exit;
    }
    if (empty($options['backup'])) { throw new RuntimeException('Private --backup file is required'); }
    $stage='sitemap';
    if (!$record['map_created'] && array_key_exists('timeedit',$record['before'])) {
        $args=array($record['module'],$record['type'],(int)$record['id']);
        $maps=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',$args);
        if (count($maps)!==1 || !isset($maps[0]['timeedit'])) { throw new RuntimeException('Invalid expert sitemap entry'); }
        panelQuery('UPDATE '.panelTable('map_index').' SET timeedit=? WHERE module_name=? AND element_type=? AND element_id=?',array_merge(array(time()),$args));
        $record['expert_map']=array('before'=>$maps,'after'=>panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',$args));
    }
    $stage='price-write';
    $changed=$oldPrice!==$newPrice;
    if ($changed) {
        panelQuery('UPDATE '.panelTable('site').' SET `'.$field.'`=?,timeedit=? WHERE id=?',array($newPrice,time(),$priceId));
    }
    $actual=panelRow('SELECT * FROM '.panelTable('site').' WHERE id=? FOR UPDATE',array($priceId));
    if (!$actual || $actual[$field]!==$newPrice) { throw new RuntimeException('Price write verification failed'); }
    $record['prices']=array('id'=>$priceId,'field'=>$field,'before'=>$oldPrice,'after'=>hash('sha256',$newPrice),'timeedit'=>$price['row']['timeedit'],'changed'=>$changed);
    nwdInstallerWriteBackup($options['backup'],$root,$record,'path',$copy['path']);
    $transaction->commit();$stage='cache';nwdInstallerClearCache($root);
    echo 'EMERGENCY_TOUCH_VOLTAGE_PAGE_ID='.$record['id']."\nEMERGENCY_TOUCH_VOLTAGE_PRICE_OK\nEMERGENCY_TOUCH_VOLTAGE_DATABASE_OK\n";
} catch (Throwable $error) {
    nwdInstallerFail('EMERGENCY_TOUCH_VOLTAGE',$stage,$error,$transaction);
}
