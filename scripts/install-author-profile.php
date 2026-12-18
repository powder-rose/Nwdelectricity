<?php
/** Create only the native profile route; CLI, transactional, private rollback record. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/installer-runtime.php';
require_once __DIR__.'/installer-backup.php';

const NWD_AUTHOR_PROFILE_ROUTE = 'author/nikolay-boykov';
const NWD_AUTHOR_PROFILE_NAME = 'Николай Бойков';
const NWD_AUTHOR_PROFILE_TITLE = 'Бойков Николай Александрович — биография, эксперт по электробезопасности';
const NWD_AUTHOR_PROFILE_DESCRIPTION = 'Николай Бойков — российский предприниматель, руководитель ООО «Спецэнергоразвитие». Биография, образование, профессиональный опыт, экспертная деятельность и публикации в отраслевых изданиях.';

function nwdAuthorProfileSnapshot($id) {
    return array(
        'site'=>panelRow('SELECT * FROM '.panelTable('site').' WHERE id=? FOR UPDATE',array($id)),
        'rewrite'=>panelRows('SELECT * FROM '.panelTable('rewrite')." WHERE module_name='site' AND element_type='element' AND element_id=? ORDER BY id FOR UPDATE",array($id)),
        'map'=>panelRows('SELECT * FROM '.panelTable('map_index')." WHERE module_name='site' AND element_type='element' AND element_id=? ORDER BY id FOR UPDATE",array($id))
    );
}

function nwdAuthorProfileRoute($lang) {
    $route=NWD_AUTHOR_PROFILE_ROUTE;
    $routes=panelRows('SELECT * FROM '.panelTable('rewrite').' WHERE rewrite IN (?,?) FOR UPDATE',array($route,$route.'/'));
    $redirects=panelRows('SELECT id FROM '.panelTable('redirect').' WHERE redirect IN (?,?) FOR UPDATE',array($route,$route.'/'));
    if ($redirects || count($routes)>1) {
        throw new RuntimeException('Author profile route is occupied or ambiguous');
    }
    if (!$routes) { return null; }
    $r=$routes[0];
    if ($r['rewrite']!==$route || (int)$r['trash']!==0 || $r['module_name']!=='site' || $r['element_type']!=='element') {
        throw new RuntimeException('Author profile route is owned by another record');
    }
    $snapshot=nwdAuthorProfileSnapshot((int)$r['element_id']);
    $page=$snapshot['site'];
    if (!$page || $page['theme']!=='site_and_order.php' || (int)$page['parent_id']!==0 ||
        (int)$page['trash']!==0 || (int)$page['act'.$lang]!==1 ||
        (int)$page['access']!==0 || (int)$page['noindex']!==0 || (int)$page['map_no_show']!==0 ||
        (int)$page['date_start']!==0 || (int)$page['date_finish']!==0 ||
        $page['name'.$lang]!==NWD_AUTHOR_PROFILE_NAME || $page['title_meta'.$lang]!==panelHtml(NWD_AUTHOR_PROFILE_TITLE) ||
        $page['descr'.$lang]!==panelHtml(NWD_AUTHOR_PROFILE_DESCRIPTION) || $page['text'.$lang]!=='' ||
        $page['canonical'.$lang]!==$route.'/' || count($snapshot['rewrite'])!==1 ||
        count($snapshot['map'])!==1 || $snapshot['map'][0]['url']!==$route.'ROUTE_END') {
        throw new RuntimeException('Existing author profile differs; refusing to overwrite the native record');
    }
    return $snapshot;
}

function nwdAuthorProfileCreate($db,$lang) {
    $now=time();
    $route=NWD_AUTHOR_PROFILE_ROUTE;
    panelQuery('INSERT INTO '.panelTable('site')." SET parent_id=0,theme='site_and_order.php',name$lang=?,title_meta$lang=?,descr$lang=?,text$lang='',act$lang='1',canonical$lang=?,noindex='0',map_no_show='0',timeedit=?,changefreq='monthly'",
        array(NWD_AUTHOR_PROFILE_NAME,panelHtml(NWD_AUTHOR_PROFILE_TITLE),panelHtml(NWD_AUTHOR_PROFILE_DESCRIPTION),$route.'/',$now));
    $id=(int)$db->insert_id;
    if ($id<=0) { throw new RuntimeException('Author profile record was not created'); }
    panelQuery('INSERT INTO '.panelTable('rewrite')." (rewrite,module_name,element_id,element_type) VALUES (?,'site',?,'element')",array($route,$id));
    panelQuery('INSERT INTO '.panelTable('map_index')." (url,module_name,element_id,element_type,timeedit,changefreq,priority,date_start,date_finish) VALUES (?,'site',?,'element',?,'monthly','0.7',0,0)",array($route.'ROUTE_END',$id,$now));
    $snapshot=nwdAuthorProfileRoute($lang);
    if (!$snapshot || (int)$snapshot['site']['id']!==$id) { throw new RuntimeException('Author profile route verification failed'); }
    return $snapshot;
}

function nwdAuthorProfileRollback(array $saved,$lang) {
    if ((int)($saved['language']??0)!==$lang) { throw new RuntimeException('Author profile backup language differs'); }
    if (!$saved['created']) { return; }
    $id=(int)$saved['id'];
    $current=nwdAuthorProfileSnapshot($id);
    if (!$current['site']) {
        if ($current['rewrite'] || $current['map']) { throw new RuntimeException('Orphan records found; manual rollback required'); }
        return;
    }
    if (!isset($saved['after']) || $current!==$saved['after'] || nwdAuthorProfileRoute($lang)!==$current) {
        throw new RuntimeException('Author profile changed since installation; manual rollback required');
    }
    if (panelRow('SELECT id FROM '.panelTable('site').' WHERE parent_id=? LIMIT 1',array($id)) ||
        panelRow('SELECT id FROM '.panelTable('panel_article').' WHERE site_id=? LIMIT 1',array($id))) {
        throw new RuntimeException('Author profile has dependent pages or articles; rollback stopped');
    }
    foreach (array('map_index','rewrite') as $table) {
        panelQuery('DELETE FROM '.panelTable($table)." WHERE module_name='site' AND element_type='element' AND element_id=?",array($id));
    }
    panelQuery('DELETE FROM '.panelTable('site').' WHERE id=?',array($id));
    $after=nwdAuthorProfileSnapshot($id);
    if ($after['site'] || $after['rewrite'] || $after['map']) { throw new RuntimeException('Author profile rollback verification failed'); }
}

function nwdAuthorProfileInstallMain(array $options) {
    $root=nwdInstallerBootstrap($options['root'] ?? dirname(__DIR__),'AUTHOR_PROFILE');
    $transaction=new NwdInstallerTransaction();
    $stage='initialization';
    try {
        $modeCount=(int)isset($options['check'])+(int)isset($options['backup'])+(int)isset($options['rollback'])+(int)isset($options['clear-cache']);
        if ($modeCount!==1) { throw new RuntimeException('Supply exactly one of --check, --backup, --rollback, --clear-cache'); }
        $db=panelDb();
        $lang=panelLanguage();
        if (defined('CACHE_MEMCACHED') && CACHE_MEMCACHED) { throw new RuntimeException('Native cache reset is required with Memcached'); }
        if (isset($options['clear-cache'])) {
            nwdInstallerClearCache($root);
            echo "AUTHOR_PROFILE_CACHE_OK\n";
            return;
        }
        $transaction->begin($db);
        if (isset($options['rollback'])) {
            $stage='rollback';
            $saved=nwdInstallerReadBackup($options['rollback'],$root,'feature','author-profile');
            nwdAuthorProfileRollback($saved,$lang);
            $transaction->commit();
            $stage='cache'; nwdInstallerClearCache($root);
            echo "AUTHOR_PROFILE_ROLLBACK_OK\n";
            return;
        }
        $stage='route-preflight';
        $existing=nwdAuthorProfileRoute($lang);
        echo 'AUTHOR_PROFILE_ROUTE='.($existing?'CURRENT':'AVAILABLE')."\n";
        if (isset($options['check'])) {
            $transaction->rollback();
            echo "AUTHOR_PROFILE_PREFLIGHT_OK\n";
            return;
        }
        $stage='backup-path';
        $backup=nwdInstallerBackupTarget($options['backup'],$root);
        if (file_exists($backup) || is_link($backup)) { throw new RuntimeException('Backup file already exists'); }
        $stage='create';
        $after=$existing ?: nwdAuthorProfileCreate($db,$lang);
        $id=(int)$after['site']['id'];
        $stage='backup';
        nwdInstallerWriteBackup($backup,$root,array('feature'=>'author-profile','created'=>!$existing,'id'=>$id,'language'=>$lang,'after'=>$after),'feature','author-profile');
        $transaction->commit();
        $stage='cache'; nwdInstallerClearCache($root);
        echo "AUTHOR_PROFILE_PAGE_ID=$id\nAUTHOR_PROFILE_DATABASE_OK\n";
    } catch (Throwable $e) {
        nwdInstallerFail('AUTHOR_PROFILE',$stage,$e,$transaction);
    }
}

if (realpath($argv[0] ?? '')===__FILE__) {
    nwdAuthorProfileInstallMain(getopt('',array('root:','check','backup:','rollback:','clear-cache')));
}
