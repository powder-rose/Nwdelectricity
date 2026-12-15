<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Read-only integration check against the installed editor database.
define('NWD_PANEL', true);
$root=realpath($argv[1] ?? dirname(__DIR__));
if (!$root || !is_file($root.'/config.php')) { fwrite(STDERR,"ARTICLE_SORT_FAILED=Site not found\n");exit(1); }
define('ABSOLUTE_PATH',$root.'/');
foreach (array('db','scheduling','articles') as $name) { require $root.'/redaktsiya/lib/'.$name.'.php'; }
try {
    panelDb();
    foreach (array('panel_article'=>array('id','status','created_at','published_at','deleted'), 'panel_schedule'=>array('article_id','scheduled_at')) as $table=>$required) {
        $columns=array_column(panelRows('SHOW COLUMNS FROM '.panelTable($table)),'Field');
        if (array_diff($required,$columns)) { throw new RuntimeException('Editor schema is incomplete'); }
    }
    if (in_array('--preflight',$argv,true)) { echo "ARTICLE_SORT_SCHEMA_OK\n";exit; }
    panelDb()->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    panelDb()->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
    foreach (array('all','published','scheduled','draft') as $status) {
        foreach (array('publication-desc','publication-asc') as $sort) {
            $previous=null;$undated=false;$seen=array();
            // Two adjacent pages check ordering before LIMIT, including their boundary.
            for ($page=1;$page<=2;$page++) {
                $list=panelArticleList(array('status'=>$status,'sort'=>$sort,'page'=>$page));
                if (($list['sort'] ?? null)!==$sort) { throw new RuntimeException('Sort parameter is not active'); }
                if ($list['page']!==$page) { break; }
                foreach ($list['articles'] as $row) {
                    $date=$status==='draft'
                        ? $row['createdAt']
                        : ($row['status']==='scheduled' ? $row['scheduledAt'] : ($row['status']==='published' ? $row['publishedAt'] : null));
                    $stamp=$date ? strtotime($date) : null;
                    if (isset($seen[$row['id']]) || ($undated && $stamp!==null) || ($stamp!==null && $previous!==null && ($sort==='publication-asc' ? $stamp<$previous : $stamp>$previous))) { throw new RuntimeException('Article date order mismatch: '.$status.' / '.$sort); }
                    $seen[$row['id']]=true;$undated=$undated || $stamp===null;
                    if ($stamp!==null) { $previous=$stamp; }
                }
            }
        }
    }
    panelDb()->commit();
    echo "ARTICLE_SORT_DATABASE_OK\n";
} catch (Throwable $e) { fwrite(STDERR,'ARTICLE_SORT_FAILED='.($e instanceof mysqli_sql_exception ? 'Database read failed MYSQL_CODE='.(int)$e->getCode() : $e->getMessage()).PHP_EOL);exit(1); }
