<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// CMS-only context: the shared logger must work before PanelError is loaded.
define('DIAFAN', true);
require dirname(__DIR__).'/redaktsiya/lib/diagnostics.php';
$checks=0;
function componentCheck($condition, $name) {
    global $checks;
    if (!$condition) { throw new RuntimeException('Component diagnostic check failed: '.$name); }
    $checks++;
}
$private="fixture-private\r\nAuthorization: synthetic\nSELECT private_field";
$error=new class($private,731) extends RuntimeException {};
$http=array(
    'journal.article'=>'journal','journal.list'=>'journal','library.list'=>'library',
    'views.input'=>'views','views.counts'=>'views','views.visibility'=>'views',
    'views.increment'=>'views','views.after_increment_response'=>'views',
    'traffic.input'=>'traffic','traffic.record'=>'traffic','traffic.after_record'=>'traffic'
);
$operations=array(
    'articles.transaction'=>'articles','articles.post_commit_cache'=>'articles',
    'articles.post_commit_schedule'=>'articles','articles.post_commit_read'=>'articles',
    'library.article_related'=>'library','library.cache_write'=>'library',
    'views.after_increment'=>'views','schedule.publish_transaction'=>'schedule',
    'schedule.post_commit'=>'schedule','schedule.post_commit_cache'=>'schedule',
    'schedule.post_commit_settle'=>'schedule','schedule.tick'=>'schedule','schedule.worker'=>'schedule',
    'feedback.document_validation'=>'feedback','feedback.service_validation'=>'feedback',
    'feedback.transaction'=>'feedback','feedback.rollback'=>'feedback',
    'feedback.post_commit_mail'=>'feedback','feedback.post_commit_crm_rejected'=>'feedback',
    'feedback.post_commit_crm'=>'feedback','feedback.post_commit_sms'=>'feedback'
);
$lines=array();
$writer=function($line) use (&$lines) { $lines[]=$line; return true; };
$prefix='NWD_DIAGNOSTIC ';
componentCheck(!defined('NWD_PANEL') && !class_exists('PanelError',false),'independent CMS context');
foreach (array('http.failure'=>$http,'operation.failure'=>$operations) as $type=>$map) {
    $status=$type==='http.failure' ? 503 : null;
    foreach ($map as $operation=>$component) {
        $expected=array('v'=>1,'event'=>$type,'component'=>$component,'operation'=>$operation,
            'status'=>$status,'kind'=>'runtime','dbCode'=>null);
        componentCheck(nwdComponentDiagnosticEvent($operation,$status,$error)===$expected,'fixed event '.$operation);
        componentCheck(nwdComponentDiagnosticReport($operation,$status,$error,$writer),'write '.$operation);
        $line=end($lines);
        componentCheck(strpos($line,$prefix)===0 && !preg_match('/[\r\n\x00]/',$line) &&
            json_decode(substr($line,strlen($prefix)),true,512,JSON_THROW_ON_ERROR)===$expected,'single JSON event');
        foreach (array('fixture-private','Authorization:','private_field','@anonymous','731') as $forbidden) {
            componentCheck(strpos($line,$forbidden)===false,'no arbitrary data');
        }
        foreach (array(200,204,400,401,403,404,409,413,415,429,600,'503') as $bad) {
            componentCheck(nwdComponentDiagnosticEvent($operation,$bad,$error)===null,'quiet or invalid status');
        }
        componentCheck(nwdComponentDiagnosticEvent($operation,$status===null ? 503 : null,$error)===null,'wrong event mode');
    }
}
$before=count($lines);
foreach (array($private,'api.dispatch',array('traffic.record'),null,731) as $unknown) {
    componentCheck(!nwdComponentDiagnosticReport($unknown,503,$error,$writer) &&
        !nwdComponentDiagnosticReport($unknown,null,$error,$writer),'unknown operations dropped');
}
componentCheck(count($lines)===$before,'no extra records');
componentCheck(!nwdComponentDiagnosticReport('schedule.worker',null,$error,function($line) {
    throw new RuntimeException('Synthetic sink failure');
}),'sink exception contained');
componentCheck(!nwdComponentDiagnosticReport('feedback.post_commit_mail',null,$error,function($line) {
    return false;
}),'sink rejection contained');
componentCheck(nwdPanelDiagnosticEvent('views.counts',503,$error)['operation']==='panel.unknown','old allowlist unchanged');
if (class_exists('mysqli_sql_exception',false)) {
    foreach (array(1045,0,-1,65536) as $code) {
        $event=nwdComponentDiagnosticEvent('feedback.transaction',null,new mysqli_sql_exception($private,$code));
        componentCheck($event['kind']==='database' &&
            $event['dbCode']===($code>=0 && $code<=65535 ? $code : null),'bounded database code');
    }
}
echo 'COMPONENT_DIAGNOSTICS_OK='.$checks.PHP_EOL;
