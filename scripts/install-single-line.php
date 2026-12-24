<?php
/** Local-only native route and price catalogue update; both records in one transaction. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','bootstrap-local'));
require_once __DIR__.'/installer-runtime.php';
$root=nwdInstallerBootstrap($options['root'] ?? dirname(__DIR__),'SINGLE_LINE');
require_once __DIR__.'/installer-backup.php';
require_once __DIR__.'/phase-neutral-schema.php';
require_once __DIR__.'/tehotchet-page.php';
require_once __DIR__.'/single-line-price.php';
$copy=require dirname(__DIR__).'/custom/energo/themes/single_line_content.php';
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
    // Require transactional tables before touching any native row. The DB
    // transaction must cover both the new service and the public price page.
    $route=nwdTrpRoute($copy['path'],false);
    $tables=array('site','map_index');
    if ($route) { $tables[]=$route['table']; }
    else { array_push($tables,'rewrite','site_parents'); }
    foreach (array_unique($tables) as $table) {
        $engine=panelRow('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',array(DB_PREFIX.$table));
        if (!$engine || strcasecmp((string)$engine['ENGINE'],'InnoDB')!==0) {
            throw new RuntimeException('Installer requires InnoDB: '.$table);
        }
    }
    if (!preg_match('/^[1-9][0-9]*$/D',(string)$lang)) { throw new RuntimeException('Invalid native language'); }
    $transaction->begin($db);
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
        nwdTrpRollback($copy,$saved);
        if (!empty($p['changed'])) {
            panelQuery('UPDATE '.panelTable('site').' SET `'.$field.'`=?,timeedit=? WHERE id=?',array($p['before'],$p['timeedit'],$priceId));
        }
        $transaction->commit();nwdInstallerClearCache($root);echo "SINGLE_LINE_ROLLBACK_OK\n";exit;
    }
    $newPrice=nwdSingleLinePriceCatalog($oldPrice);
    $stage='native-form';
    if (nwdFeedbackSchemaMissing($db,DB_PREFIX)) { throw new RuntimeException('Native feedback schema is incomplete'); }
    $form=panelRow('SELECT id FROM '.panelTable('site')." WHERE id=27 AND module_name='feedback' AND trash='0'");
    $types=panelRows('SELECT type FROM '.panelTable('feedback_param')." WHERE site_id=27 AND trash='0'");
    if (!$form) { throw new RuntimeException('Native feedback form 27 not found'); }
    foreach (array('text','phone','email','textarea') as $type) {
        if (!in_array($type,array_column($types,'type'),true)) { throw new RuntimeException('Native form requires '.$type); }
    }
    $stage='service-route';
    $record=nwdTrpInstall($copy,$lang,isset($options['bootstrap-local']),isset($options['check']));
    if (isset($options['check'])) {
        $transaction->rollback();echo 'SINGLE_LINE_PRICE_PLAN='.($oldPrice===$newPrice?'ALREADY_CURRENT':'REPLACE_2_WITH_1')."\nSINGLE_LINE_PREFLIGHT_OK\n";exit;
    }
    if (empty($options['backup'])) { throw new RuntimeException('Private --backup file is required'); }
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
    echo 'SINGLE_LINE_PAGE_ID='.$record['id']."\nSINGLE_LINE_PRICE_OK\nSINGLE_LINE_DATABASE_OK\n";
} catch (Throwable $error) {
    nwdInstallerFail('SINGLE_LINE',$stage,$error,$transaction);
}
