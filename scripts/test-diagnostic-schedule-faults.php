<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/diagnostic-test-fixture.php';
define('NWD_PANEL', true);
$fixture = new DiagnosticFixture();
define('ABSOLUTE_PATH',$fixture->root.'/');
// Real scheduler, with a deliberately closed in-memory storage and CMS cache adapter.
$fixture->write('includes/custom.php', '<?php class Custom { static function init() {} static function inc($file) { if (!in_array($file,array("includes/file.php","includes/cache.php"),true)) { throw new LogicException("Unexpected CMS dependency"); } } } class Cache { function delete($key,$module) { if ($GLOBALS["fault"] === "cache") { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); } } }');
class PanelError extends RuntimeException {}
function panelFail($message,$status=400) { throw new PanelError($message,$status); }
function panelTable($name) { return $name; }
function panelJson($value) { return json_encode($value,JSON_THROW_ON_ERROR); }
function panelForm($input,&$images) { return $input; }
function panelPublish($form,$site,$date,$state) {
    if (!$GLOBALS['inside']) { throw new LogicException('Publication outside transaction'); }
    $GLOBALS['publishes']++;
    return 17;
}
function panelRefreshJournal($id) {
    if ($GLOBALS['fault'] === 'journal') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
}
function panelTransaction(callable $work) {
    global $article,$schedule,$inside,$fault,$publishes;
    if ($inside) { throw new LogicException('Nested fixture transaction'); }
    $snapshot = array($article,$schedule,$publishes);
    $inside = true;
    try {
        $result = $work();
    } catch (Throwable $e) {
        list($article,$schedule,$publishes) = $snapshot;
        throw $e;
    } finally { $inside = false; }
    // Simulate a lost commit acknowledgement, not a MySQL driver test.
    if ($result === true && $fault === 'commit_ack') {
        throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER);
    }
    return $result;
}
function panelRows($sql,$args=array()) {
    global $article,$schedule;
    if (strpos($sql,"s.state='publishing'") !== false) {
        return $schedule['state']==='publishing' && $article['status']==='published' ? array(array('article_id'=>$article['id'],'token'=>$schedule['token'])) : array();
    }
    if (strpos($sql,"s.state='scheduled'") !== false) {
        return $schedule['state']==='scheduled' && $article['status']==='scheduled' ? array(array('article_id'=>$article['id'],'token'=>$schedule['token'])) : array();
    }
    throw new LogicException('Unexpected fixture select list');
}
function panelRow($sql,$args=array()) {
    global $article,$schedule,$inside;
    if (!$inside) { throw new LogicException('Read outside fixture transaction'); }
    if (strpos($sql,'FROM panel_state') !== false) { return array('id'=>1,'journal_id'=>1); }
    if (strpos($sql,'FROM panel_article') !== false) { return $article; }
    if (strpos($sql,'FROM panel_schedule') !== false) { return $schedule; }
    throw new LogicException('Unexpected fixture select');
}
function panelQuery($sql,$args=array()) {
    global $article,$schedule,$fault,$inside;
    if (!$inside) { throw new LogicException('Write outside fixture transaction'); }
    if (strpos($sql,'UPDATE panel_article SET payload=') === 0) {
        $article['payload']=$args[0];$article['status']='published';$article['site_id']=$args[1];$article['published_at']=$args[2];$article['revision']++;
    } elseif (strpos($sql,"UPDATE panel_schedule SET state='publishing'") === 0) {
        $schedule['state']='publishing';$schedule['error']='';
    } elseif (strpos($sql,'UPDATE panel_schedule SET state=?,') === 0) {
        if ($args[0]==='success' && $fault==='settle') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
        $schedule['state']=$args[0];$schedule['error']=$args[2];
    } elseif (strpos($sql,"UPDATE panel_schedule SET state='error'") === 0) {
        if (in_array($schedule['state'],array('scheduled','publishing'),true)) { $schedule['state']='error';$schedule['error']=$args[1]; }
    } else { throw new LogicException('Unexpected fixture write'); }
}
require dirname(__DIR__).'/redaktsiya/lib/scheduling.php';
foreach (array('none','journal','commit_ack','cache','settle') as $fault) {
    $fixture->resetLog();
    $inside=false;$publishes=0;
    $article=array('id'=>'synthetic-article','status'=>'scheduled','deleted'=>0,'site_id'=>null,'published_at'=>null,'revision'=>1,
        'payload'=>json_encode(array('status'=>'scheduled','title'=>'NWD_FIXTURE_ARTICLE_TITLE')));
    $schedule=array('state'=>'scheduled','token'=>'NWD_FIXTURE_SCHEDULE_TOKEN','scheduled_at'=>time()-60,'error'=>'');
    panelScheduleTick();
    $beforeCommit=$fault==='journal';
    $fixture->check($article['status']===($beforeCommit?'scheduled':'published') && $article['revision']===($beforeCommit?1:2),'publication state');
    $fixture->check($publishes===($beforeCommit?0:1),'publication count');
    $fixture->check($schedule['state']===($fault==='none'?'success':'error'),'schedule state');
    $fixture->check(strpos($schedule['error'],'NWD_SYNTHETIC_PRIVATE_84')===false,'safe stored error');
    if ($fault==='none') { $expected=array(); }
    elseif ($fault==='journal' || $fault==='commit_ack') { $expected=array(DiagnosticFixture::event('schedule','schedule.publish_transaction')); }
    else { $expected=array(DiagnosticFixture::event('schedule',$fault==='cache'?'schedule.post_commit_cache':'schedule.post_commit_settle'),DiagnosticFixture::event('schedule','schedule.post_commit')); }
    // A second tick must not re-publish either a succeeded or failed schedule.
    $after=$article;
    panelScheduleTick();
    $fixture->check($article===$after,'no second publication');
    $fixture->events($expected,array('NWD_FIXTURE_ARTICLE_TITLE','NWD_FIXTURE_SCHEDULE_TOKEN','synthetic-article'));
}
$fixture->close();
echo 'DIAGNOSTIC_SCHEDULE_FAULTS_OK='.$fixture->count().PHP_EOL;
