<?php
/** Deterministic contract tests for route collision and rollback guards; no real database. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/install-author-profile.php';

function panelTable($name) { return $name; }
function panelHtml($value) { return htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); }
function panelRows($sql,array $args=array()) {
    global $fixture;
    if (strpos($sql,'FROM rewrite WHERE rewrite IN')!==false) { return $fixture['routes']; }
    if (strpos($sql,'FROM redirect WHERE')!==false) { return $fixture['redirects']; }
    if (strpos($sql,'FROM rewrite WHERE module_name')!==false) { return $fixture['snapshot']['rewrite']; }
    if (strpos($sql,'FROM map_index WHERE module_name')!==false) { return $fixture['snapshot']['map']; }
    throw new RuntimeException('Unexpected fixture read');
}
function panelRow($sql,array $args=array()) {
    global $fixture;
    if (strpos($sql,'SELECT * FROM site WHERE id=')!==false) { return $fixture['snapshot']['site']; }
    if (strpos($sql,'FROM site WHERE parent_id=')!==false) { return $fixture['child']; }
    if (strpos($sql,'FROM panel_article WHERE site_id=')!==false) { return $fixture['article']; }
    throw new RuntimeException('Unexpected fixture read');
}
function panelQuery($sql,array $args=array()) {
    global $fixture;
    if (strpos($sql,'DELETE FROM map_index ')===0) { $fixture['snapshot']['map']=array(); return; }
    if (strpos($sql,'DELETE FROM rewrite ')===0) { $fixture['snapshot']['rewrite']=array();$fixture['routes']=array();return; }
    if (strpos($sql,'DELETE FROM site ')===0) { $fixture['snapshot']['site']=null;return; }
    throw new RuntimeException('Unexpected fixture write');
}
function profileInstallerFixture() {
    $r=array('id'=>'20','rewrite'=>NWD_AUTHOR_PROFILE_ROUTE,'trash'=>'0','module_name'=>'site','element_type'=>'element','element_id'=>'17');
    $page=array('id'=>'17','theme'=>'site_and_order.php','parent_id'=>'0','trash'=>'0','act1'=>'1','access'=>'0','noindex'=>'0','map_no_show'=>'0',
        'date_start'=>'0','date_finish'=>'0','name1'=>NWD_AUTHOR_PROFILE_NAME,'title_meta1'=>panelHtml(NWD_AUTHOR_PROFILE_TITLE),
        'descr1'=>panelHtml(NWD_AUTHOR_PROFILE_DESCRIPTION),'text1'=>'','canonical1'=>NWD_AUTHOR_PROFILE_ROUTE.'/');
    return array('routes'=>array($r),'redirects'=>array(),'child'=>null,'article'=>null,
        'snapshot'=>array('site'=>$page,'rewrite'=>array($r),'map'=>array(array('url'=>NWD_AUTHOR_PROFILE_ROUTE.'ROUTE_END'))));
}
$checks=0;
function profileInstallerCheck($ok,$label) {
    global $checks;
    if (!$ok) { throw new RuntimeException($label); }
    $checks++;
}
function profileInstallerRefuses(callable $fn,$label) {
    $rejected=false;
    try {$fn();} catch (RuntimeException $e) {$rejected=true;}
    profileInstallerCheck($rejected,$label);
}
$fixture=profileInstallerFixture();$fixture['routes']=array();
profileInstallerCheck(nwdAuthorProfileRoute(1)===null,'new route available');
$fixture=profileInstallerFixture();
$valid=nwdAuthorProfileRoute(1);
profileInstallerCheck($valid===$fixture['snapshot'],'exact existing page is idempotent');
$fixture['redirects']=array(array('id'=>'2'));
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'redirect conflict');
$fixture=profileInstallerFixture();$fixture['routes'][]=$fixture['routes'][0];
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'duplicate route conflict');
$fixture=profileInstallerFixture();$fixture['routes'][0]['module_name']='shop';
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'other module conflict');
$fixture=profileInstallerFixture();$fixture['snapshot']['site']['title_meta1']='Other title';
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'existing metadata never overwritten');
$fixture=profileInstallerFixture();$fixture['snapshot']['site']['act1']='0';
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'inactive existing page not silently enabled');
$fixture=profileInstallerFixture();$fixture['snapshot']['map']=array();
profileInstallerRefuses(function(){nwdAuthorProfileRoute(1);},'missing sitemap record refused');
$fixture=profileInstallerFixture();
$backup=array('id'=>17,'created'=>true,'language'=>1,'after'=>$fixture['snapshot']);
$fixture['child']=array('id'=>18);
profileInstallerRefuses(function()use($backup){nwdAuthorProfileRollback($backup,1);},'dependent child refused');
$fixture=profileInstallerFixture();$fixture['article']=array('id'=>'19');
profileInstallerRefuses(function()use($backup){nwdAuthorProfileRollback($backup,1);},'dependent article refused');
$fixture=profileInstallerFixture();$fixture['snapshot']['site']['descr1']='Edited';
profileInstallerRefuses(function()use($backup){nwdAuthorProfileRollback($backup,1);},'changed page refused');
$fixture=profileInstallerFixture();
nwdAuthorProfileRollback(array('id'=>17,'created'=>false,'language'=>1),1);
profileInstallerCheck($fixture['snapshot']===$backup['after'],'preexisting page untouched');
nwdAuthorProfileRollback($backup,1);
profileInstallerCheck($fixture['snapshot']===array('site'=>null,'rewrite'=>array(),'map'=>array()),'only owned records removed');
nwdAuthorProfileRollback($backup,1);
profileInstallerCheck($fixture['snapshot']['site']===null,'repeated rollback is safe');
echo 'AUTHOR_PROFILE_INSTALLER_OK='.$checks.PHP_EOL;
