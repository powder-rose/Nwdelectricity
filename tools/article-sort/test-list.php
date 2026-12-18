<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated SQL adapter: no project config, network, or persistent database.
define('NWD_PANEL', true);
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queryCount = 0;
$db->sqliteCreateFunction('JSON_EXTRACT', function($json,$path) { return json_decode($json,true)[substr($path,2)] ?? null; }, 2);
$db->sqliteCreateFunction('JSON_UNQUOTE', function($value) { return $value; }, 1);
$db->sqliteCreateFunction('LOCATE', function($needle,$text) { $position=mb_stripos($text,$needle);return $position===false ? 0 : $position+1; }, 2);
function panelTable($name) { return '`'.$name.'`'; }
function panelRows($sql,array $values=array()) {
    global $db, $queryCount;
    $queryCount++;
    if (!preg_match('/^SELECT /',$sql)) { throw new RuntimeException('Unexpected write'); }
    $statement=$db->prepare($sql);$statement->execute($values);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}
function panelRow($sql,array $values=array()) { return panelRows($sql,$values)[0] ?? null; }
require dirname(__DIR__,2).'/redaktsiya/lib/scheduling.php';
require dirname(__DIR__,2).'/redaktsiya/lib/articles.php';
$db->exec('CREATE TABLE panel_article (id TEXT PRIMARY KEY,title TEXT,slug TEXT,category TEXT,status TEXT,revision INTEGER,created_at INTEGER,updated_at INTEGER,published_at INTEGER,payload TEXT,deleted INTEGER)');
$db->exec('CREATE TABLE panel_schedule (article_id TEXT PRIMARY KEY,token TEXT,scheduled_at INTEGER,state TEXT,created_at INTEGER,started_at INTEGER,finished_at INTEGER,error TEXT)');
$insert=$db->prepare('INSERT INTO panel_article VALUES (?,?,?,?,?,?,?,?,?,?,?)');
$published=array();$scheduled=array();
for ($i=1;$i<=70;$i++) {
    $id=sprintf('p%03d',$i);$published[]=$id;
    $insert->execute(array($id,'Article '.$i,$id,'General','published',7,1700000000-$i,1900000000-$i,1700000000+$i*3600,'{"image":"","imageAlt":""}',0));
}
$plan=$db->prepare('INSERT INTO panel_schedule VALUES (?,?,?,?,?,?,?,?)');
for ($i=1;$i<=30;$i++) {
    $id=sprintf('s%03d',$i);$scheduled[]=$id;
    $insert->execute(array($id,'Planned '.$i,$id,'Plan','scheduled',3,1700000000-$i,1950000000-$i,$i===3?1690000000:null,'{"image":"","imageAlt":""}',0));
    $plan->execute(array($id,$id,1800000000+$i*3600,'scheduled',1700000000,null,null,''));
}
// Null dates and drafts with cancelled schedules or historical publication dates.
foreach (array('d1'=>1700000000,'d2'=>1699990000,'d3'=>1700010000) as $id=>$created) {
    $insert->execute(array($id,'Draft',$id,'Draft','draft',2,$created,3500000000-$created,$id==='d3'?2000000000:null,'{}',0));
}
$plan->execute(array('d3','cancelled',2100000000,'cancelled',1700000000,null,null,''));
$plan->execute(array('p001','success',1700003600,'success',1700000000,1700003600,1700003610,''));
$plan->execute(array('p002','error',1700007200,'error',1700000000,1700007200,1700007210,'Fixture cache failure'));
$insert->execute(array('missing','No date','missing','Other','published',1,1600000000,1990000000,null,'{}',0));
$insert->execute(array('removed','Deleted','removed','Other','published',1,1700000000,1990000000,2200000000,'{}',1));
$checks=0;
function checkSort($condition,$name) { global $checks;if (!$condition) { throw new RuntimeException($name); }$checks++; }
function allIds($query) {
    $first=panelArticleList($query);$ids=array_column($first['articles'],'id');
    for ($page=2;$page<=$first['pages'];$page++) { $query['page']=$page;$ids=array_merge($ids,array_column(panelArticleList($query)['articles'],'id')); }
    checkSort(count($ids)===$first['total'],'pagination total');
    checkSort(count(array_unique($ids))===count($ids),'no duplicates across pages');
    return $ids;
}
$undated=array('d3','d1','d2','missing');
checkSort(allIds(array())===array_merge(array_reverse($scheduled),array_reverse($published),$undated),'default publication order including scheduled');
checkSort(allIds(array('sort'=>'publication-asc'))===array_merge($published,$scheduled,$undated),'ascending publication order with undated last');
checkSort(allIds(array('status'=>'published'))===array_merge(array_reverse($published),array('missing')),'published by publication date');
checkSort(allIds(array('status'=>'scheduled','sort'=>'publication-asc'))===$scheduled,'scheduled by planned date');
checkSort(allIds(array('status'=>'scheduled'))===array_reverse($scheduled),'scheduled descending');
checkSort(allIds(array('status'=>'draft'))===array('d3','d1','d2'),'drafts newest by creation date');
checkSort(allIds(array('status'=>'draft','sort'=>'publication-asc'))===array('d2','d1','d3'),'drafts oldest by creation date');
checkSort(allIds(array('q'=>'Planned','category'=>'Plan','sort'=>'publication-asc'))===$scheduled,'search and category retained');
$before=allIds(array());$db->exec("UPDATE panel_article SET updated_at=2500000000 WHERE id='p001'");
checkSort(allIds(array())===$before,'editing does not reorder publication list');
checkSort(panelArticleList(array('sort'=>'DESC; DROP TABLE panel_article'))['sort']==='publication-desc','invalid sort allowlist');
checkSort(panelArticleList(array('sort'=>array('publication-asc')))['sort']==='publication-desc','array sort allowlist');
checkSort(panelArticleList(array('page'=>999))['page']===5,'page bounds');
checkSort(panelArticleList(array('q'=>'not found'))['total']===0,'empty search');
// Matching timestamps are stable by creation date, then ID.
$db->exec("UPDATE panel_article SET published_at=1700003600 WHERE id='p002'");
checkSort(array_slice(allIds(array('status'=>'published','sort'=>'publication-asc')),0,2)===array('p001','p002'),'equal dates stable');
$db->exec("UPDATE panel_schedule SET scheduled_at=1800111600 WHERE article_id='s001'");
checkSort(allIds(array('status'=>'scheduled','sort'=>'publication-asc'))[29]==='s001','rescheduled date takes effect');
checkSort(!array_key_exists('sort_date',panelArticleList(array())['articles'][0]),'internal sort key not exposed');
$moreDrafts=array();
for ($i=1;$i<=28;$i++) {
    $id=sprintf('extra-draft-%02d',$i);$moreDrafts[]=$id;
    $insert->execute(array($id,'Extra draft',$id,'Draft','draft',1,1800000000+$i*3600,1990000000,null,'{}',0));
}
$insert->execute(array('draft-without-date','Draft without date','draft-without-date','Draft','draft',1,0,1990000000,null,'{}',0));
checkSort(allIds(array('status'=>'draft','sort'=>'publication-asc'))===array_merge(array('d2','d1','d3'),$moreDrafts,array('draft-without-date')),'oldest drafts across pages, undated last');
checkSort(allIds(array('status'=>'draft'))===array_merge(array_reverse($moreDrafts),array('d3','d1','d2','draft-without-date')),'newest drafts across pages, undated last');
// Compare the joined schedules with the existing single-record path and
// count actual SQL calls, not elapsed time on the synthetic SQLite fixture.
foreach (array(array('status'=>'published','sort'=>'publication-asc'), array('status'=>'scheduled'), array('status'=>'draft','page'=>2), array('q'=>'not found')) as $query) {
    $before = $queryCount;
    $result = panelArticleList($query);
    checkSort($queryCount-$before===3,'one count, one page and one categories query');
    $expected = array_map(function ($article) {
        return panelScheduleRecord(panelScheduleRow($article['id']));
    }, $result['articles']);
    checkSort(array_column($result['articles'],'publicationSchedule')===$expected,'schedule response parity');
    foreach ($result['articles'] as $article) {
        if (array_filter(array_keys($article),function ($key) { return strpos($key,'schedule_')===0; })) {
            throw new RuntimeException('Internal schedule projection leaked to response');
        }
        if ($article['scheduledAt']!==($article['publicationSchedule']['at'] ?? null)) {
            throw new RuntimeException('Scheduled date differs from schedule response');
        }
    }
}
// Real schedule repository reads on the same isolated database: due cutoff,
// stable order, deleted/status filtering, and the worker/list response.
$db->exec("UPDATE panel_schedule SET scheduled_at=1800010800 WHERE article_id='s005'");
$db->exec("UPDATE panel_schedule SET state='cancelled' WHERE article_id='s004'");
$plan->execute(array('p003','wrong-status',1800000000,'scheduled',1700000000,null,null,''));
$insert->execute(array('removed-scheduled','Deleted planned','removed-scheduled','Plan','scheduled',1,1700000000,1900000000,null,'{}',1));
$plan->execute(array('removed-scheduled','deleted',1800000000,'scheduled',1700000000,null,null,''));
$due = panelScheduleDueRows(1800018000);
checkSort(array_column($due,'article_id') === array('s002','s003','s005'),'due cutoff, status and deleted filters, equal-date ID order');
checkSort(array_column($due,'token') === array('s002','s003','s005') && array_keys($due[0]) === array('article_id','token'),'due projection');
$db->exec("UPDATE panel_schedule SET state='publishing' WHERE article_id IN ('p001','d3')");
$plan->execute(array('removed','deleted-publishing',1800000000,'publishing',1700000000,null,null,''));
checkSort(panelSchedulePendingRows() === array(array('article_id'=>'p001','token'=>'success')),'only committed public jobs pending');
checkSort(panelSchedulePendingRows('p001') === panelSchedulePendingRows() && panelSchedulePendingRows('p002') === array(),'pending filter by article');
$db->exec('CREATE TABLE panel_schedule_worker (id INTEGER PRIMARY KEY,checked_at INTEGER,error TEXT)');
$checked = time();
$db->prepare('INSERT INTO panel_schedule_worker VALUES (?,?,?)')->execute(array(1,$checked,'Fixture worker error'));
$planList = panelScheduleList();
$planIds = array_column($planList['schedules'],'id');
checkSort(count($planIds) === 34 && array_slice($planIds,0,3) === array('p001','p002','p003'),'schedule list order and exclusion of deleted articles');
checkSort(in_array('d3',$planIds,true) && !in_array('removed',$planIds,true) && !in_array('removed-scheduled',$planIds,true),'schedule list includes historical rows but not deleted articles');
checkSort($planList['schedules'][0]['schedule']['id'] === 'success' && $planList['schedules'][0]['schedule']['state'] === 'publishing' && !array_key_exists('payload',$planList['schedules'][0]),'schedule list response contract');
checkSort($planList['scheduler'] === array('enabled'=>true,'lastCheckedAt'=>gmdate('c',$checked),'lastError'=>'Fixture worker error','intervalMs'=>15000,'timeZone'=>'Europe/Moscow'),'worker heartbeat response');
$db->exec('UPDATE panel_schedule_worker SET checked_at=1');
checkSort(panelScheduleList()['scheduler']['enabled'] === false,'stale heartbeat disabled');
$db->exec('DELETE FROM panel_schedule_worker');
checkSort(panelScheduleList()['scheduler'] === array('enabled'=>false,'lastCheckedAt'=>null,'lastError'=>null,'intervalMs'=>15000,'timeZone'=>'Europe/Moscow'),'missing heartbeat response');
$batchIds = array();
for ($i=1;$i<=105;$i++) {
	$id = sprintf('batch%03d',$i);
	$batchIds[] = $id;
	$insert->execute(array($id,'Batch '.$i,$id,'Plan','scheduled',1,1700000000,1900000000,null,'{}',0));
	$plan->execute(array($id,$id,1800000000,'scheduled',1700000000,null,null,''));
}
checkSort(array_column(panelScheduleDueRows(1800000000),'article_id') === array_slice($batchIds,0,100),'due limit and deterministic tie-breaker');
echo 'ARTICLE_SORT_SQLITE_OK='.$checks.PHP_EOL;
