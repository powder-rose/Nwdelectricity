<?php
if (PHP_SAPI !== 'cli') { exit(1); }
define('NWD_PANEL', true);
define('NWD_STATISTICS_DIR', sys_get_temp_dir().'/nwd-test-'.bin2hex(random_bytes(6)));
require __DIR__.'/../redaktsiya/lib/statistics.php';
require __DIR__.'/../tools/nwd-statistics-metrika.php';

$checked = 0;
function checkStats($ok, $what) {
    ++$GLOBALS['checked'];
    if (!$ok) { throw new RuntimeException($what); }
}
function panelDb() {}
function panelTable($name) { return $name; }
function panelHtml($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function panelRow($sql) { return array('first_view'=>$GLOBALS['first']); }
function panelRows($sql, $args) {
    if (strpos($sql, ' AS slot') === false) { return array(); }
    $slot = (int)(($args[2] - $args[1])/86400) - 1;
    $GLOBALS['first'] = $args[1] + 86400*$slot;
    if (strpos($sql, 'entry=1') !== false) {
        $rows = array();
        foreach (array('direct','internal','ref:ya.ru','ref:yandex.ru','ref:google.com','ref:bing.com','ref:test.ru','utm:email') as $source) {
            $rows[] = compact('slot','source') + array('amount'=>1);
        }
        return $rows;
    }
    return array(array('slot'=>$slot,'visits'=>8,'articles'=>4,'views'=>16,'total'=>2));
}
$today = new DateTimeImmutable('2024-03-01', new DateTimeZone('Europe/Moscow'));
foreach (array(1,7,30,90) as $period) {
    list($days, $end) = panelStatsRange((string)$period, array(), $today);
    $report = panelStatistics($days, $end);
    $data = panelStatsPayload($report, $today);
    checkStats(count($data['rows']) === $period && $days === $period, 'period');
    checkStats($data['rows'][$days-1] === array('2024-03-01',8,16,4,2), 'daily');
    checkStats($days === 1 || $data['rows'][0][1] === null, 'missing before first view');
    checkStats(count($data['entries']) === 8 && array_sum(array_column($report['sources'],'total')) === 8, 'sources');
    checkStats($data['metrika'] === null, 'optional');
}
checkStats(panelStatsRange(7, array('from'=>'2024-02-29','to'=>'2024-03-01'), $today)[0] === 2, 'leap date');
foreach (array('2024-02-30','2024-03-02','2023-12-01',array()) as $invalid) {
    checkStats(panelStatsRange(7, array('from'=>$invalid,'to'=>'2024-03-01'), $today)[0] === 7, 'range');
}
checkStats(panelStatsRange(array(), array(), $today)[0] === 30, 'invalid days');
ob_start();
panelShowStatistics('90');
$html = ob_get_clean();
checkStats(substr_count($html,'statistics-report.js') === 1 && strpos($html,'Сегодня') !== false, 'assets');
checkStats(strpos($html,'Популярные страницы') !== false && strpos($html,'История DIAFAN') !== false, 'rankings');

$dir = NWD_STATISTICS_DIR;
mkdir($dir.'/statistics',0700,true);
mkdir($dir.'/indexnow',0700,true);
try {
    $day = '2024-03-01';
    $raw = array('data'=>array(array('dimensions'=>array(array('name'=>$day),array('id'=>'organic'),array('name'=>'Bing')),
        'metrics'=>array(3,6))), 'totals'=>array(3,6));
    $days = nwdMetrikaAggregate(array($day=>array('sources'=>array(),'clean'=>array(2,5))), $raw, false);
    $cache = array('counter'=>114341229,'at'=>time(),'days'=>$days);
    file_put_contents($dir.'/statistics/metrika.json', json_encode($cache));
    file_put_contents($dir.'/statistics/index.json',json_encode(array('host'=>'nwdelectricity.ru','pages'=>array(
        array('path'=>'//host','date'=>$day),array('path'=>'/articles/','date'=>$day)))));
    $run = array('utc'=>$day.'T02:15:00Z','changes'=>3,'submitted'=>3,'http'=>202,'pages'=>25,'private'=>'omit');
    file_put_contents($dir.'/indexnow/cron.log', "bad line\n".json_encode($run)."\n");
    file_put_contents($dir.'/indexnow/last-run.json', json_encode($run));
    $data = panelStatsPayload(panelStatistics(1,$today),$today);
    checkStats($data['metrika']['days'][0]['sources'][0] === array('organic','Bing',3,6), 'aggregate');
    checkStats($data['metrika']['days'][0]['clean'] === array(2,5), 'filtered');
    checkStats(count($data['index']) === 1 && count($data['indexNow']) === 1 && strpos(json_encode($data),'omit') === false, 'private');
    checkStats(panelStatsMetrika($dir, array('2024-02-29',$day)) === null, 'partial');
    $cache['at'] -= 86401;
    file_put_contents($dir.'/statistics/metrika.json',json_encode($cache));
    checkStats(panelStatsMetrika($dir,array($day)) === null, 'expired');
} finally {
    foreach (array('statistics/metrika.json','statistics/index.json','indexnow/cron.log','indexnow/last-run.json') as $file) {
        if (is_file($dir.'/'.$file)) { unlink($dir.'/'.$file); }
    }
    rmdir($dir.'/statistics');
    rmdir($dir.'/indexnow');
    rmdir($dir);
}
echo "PANEL_STATISTICS_OK=".$checked."\n";
