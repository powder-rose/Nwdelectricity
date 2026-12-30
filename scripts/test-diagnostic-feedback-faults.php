<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/diagnostic-test-fixture.php';
$fixture = new DiagnosticFixture();
define('DIAFAN',true);
define('_LANG',1);
// ABSOLUTE_PATH must be the private synthetic tree. Never load a site config,
// a live external adapter, real postman or a real DB connection.
define('ABSOLUTE_PATH',$fixture->root.'/');
define('EMAIL_CONFIG','sender@example.invalid');
$fixture->copy('redaktsiya/lib/diagnostics.php');
foreach (array('feedback.action','about-form','lead','document-request','boykov-hub','service-fields','service-attribution','service-lead','service-registry','phase-neutral','rcd','power-tools','laboratory',
    'insulation','grounding','breakers','cables','commissioning','tehotchet','continuity','lightning','cablefault','avr','relay','phasing','thermal','single-line','registration-etl','illumination','industrial','cable-repair','grounding-passport','soil-resistivity','protection-operation','phasing-ru','occupational-safety','fire-safety','grounding-loop','touch-step-voltage','paper-insulated-cable','xlpe-cable','mobile-hv-lab','hv-testing','power-transformer','instrument-transformer','hv-fuse','oil-breaker','capacitor-testing','tubular-arrester','power-quality','sks-testing') as $file) {
    $fixture->copy('custom/energo/modules/feedback/'.$file.'.php');
}
$fixture->copy('custom/energo/modules/feedback/views/feedback.mail.php');
// An obsolete adapter may still exist on the server until deployment cleanup.
$fixture->write('custom/energo/themes/functions/btr.php', '<?php $GLOBALS["legacyAdapterLoaded"] = true; throw new LogicException("Retired CRM adapter must not be loaded");');
class DB {
    public static $store;
    public static $snapshot;
    public static $committed;
    public static $fault;
    public static function reset($fault) {
        self::$store=array('receipt'=>null,'lead'=>null,'fields'=>array(),'mail'=>array(),'hub'=>array());
        self::$snapshot=null;self::$committed=0;self::$fault=$fault;
    }
    public static function query($sql,...$args) {
        if ($sql==='START TRANSACTION') { self::$snapshot=self::$store;return 1; }
        if ($sql==='ROLLBACK') {
            if (self::$fault==='rollback') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
            self::$store=self::$snapshot;self::$snapshot=null;return 1;
        }
        if ($sql==='COMMIT') { self::$committed++;self::$snapshot=null;return 1; }
        if (self::$snapshot===null) { throw new LogicException('Write outside fixture transaction'); }
        if (strpos($sql,'INSERT IGNORE INTO {nwd_feedback_request}')===0) {
            if (!self::$store['receipt']) { self::$store['receipt']=array('digest'=>$args[1],'feedback_id'=>0,'mail_id'=>null); }
        } elseif (strpos($sql,'INSERT INTO {feedback}')===0) {
            self::$store['lead']=array('id'=>56,'created'=>$args[0],'url'=>htmlspecialchars($args[3],ENT_QUOTES,'UTF-8'));return 56;
        } elseif (strpos($sql,'UPDATE {nwd_feedback_request}')===0) {
            self::$store['receipt']['feedback_id']=$args[0];self::$store['receipt']['mail_id']=$args[1];
        } elseif (strpos($sql,'INSERT IGNORE INTO {boykov_lead_outbox}')===0) {
            if (in_array(self::$fault,array('enqueue','rollback'),true)) { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
            if (!isset(self::$store['hub'][$args[0]])) {
                // DIAFAN %s without an apostrophe leaves JSON escapes for MySQL to consume.
                $payload = strpos($sql, "VALUES ('%s',%b,'%s',%d)") !== false ? $args[1] : stripslashes($args[1]);
                self::$store['hub'][$args[0]]=array('payload_hash'=>$args[2],'payload'=>$payload);
            }
        } else { throw new LogicException('Unexpected fixture write'); }
        return 1;
    }
    public static function query_fetch_array($sql,...$args) {
        if (strpos($sql,'a.slug,a.payload')!==false && self::$fault==='validation') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
        if (strpos($sql,'SELECT digest,feedback_id')===0) { return self::$store['receipt']; }
        if (strpos($sql,'SELECT id,created,url')===0) { return self::$store['lead']; }
        if (strpos($sql,'SELECT payload_hash')===0) { return self::$store['hub'][$args[0]] ?? null; }
        throw new LogicException('Unexpected fixture read');
    }
    public static function query_result($sql,...$args) { return 'Обратная связь'; }
    public static function query_fetch_all($sql,...$args) { return self::$store['fields']; }
}
class Action {
    public $result=array();public $site_id=27;public $model;public $diafan;
    public function result(){return !empty($this->result['errors']);}
    public function check_site_id(){}
    public function empty_required_field($value){}
    public function insert_values($value){
        foreach ($value['params'] as $p) { DB::$store['fields'][]=array('label'=>$p['name'],'type'=>$p['type'],'value'=>$_POST['p'.$p['id']]); }
    }
}
class FixtureModel {
    public function get_params($value) {
        $params=array(array('id'=>8,'name'=>'Ваше имя','type'=>'text'),array('id'=>19,'name'=>'Телефон','type'=>'phone'),array('id'=>42,'name'=>'Почта','type'=>'email'));
        if (array_key_exists('nwd_about_service', $_POST)) {
            $params[]=array('id'=>67,'name'=>'Сообщение','type'=>'textarea');
            foreach ($params as &$param) { $param['required']=true; }
            unset($param);
        }
        return $params;
    }
}
class FixturePostman {
    public function db_add(...$args) {
        if (DB::$fault==='mail_queue') { return false; }
        DB::$store['mail'][]='fixture-notification';return 'fixture-mail-id';
    }
    public function message_send($id) {
        $GLOBALS['mailCalls']++;
        if (DB::$fault==='mail_send') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
    }
    public function message_add_sms(...$args) {
        $GLOBALS['smsCalls']++;
        if (DB::$fault==='sms_throw') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
    }
}
class FixtureDiafan {
    public $_users;public $_captcha;public $_postman;
    public function __construct(){
        $this->_users=(object)array('id'=>0);
        $this->_captcha=new class { public function configmodules(...$args){return false;} };
        $this->_postman=new FixturePostman();
    }
    public function filter($value,$type,$key){return $value[$key];}
    public function configmodules(...$args){return $args[0]==='sendsmsadmin' && DB::$fault==='sms_throw';}
}
require ABSOLUTE_PATH.'custom/energo/modules/feedback/feedback.action.php';
function feedbackFixtureAction(array $post) {
    $action=new Feedback_action();$action->model=new FixtureModel();$action->diafan=new FixtureDiafan();
    $_POST=$post;return $action;
}
$post=array('nwd_consent'=>'1','nwd_request_id'=>str_repeat('b',32),'add_c'=>'4l','p8'=>'NWD_FIXTURE_CONTACT',
    'p19'=>'+7 000 000-00-00','p42'=>'fixture@example.invalid');
$private=array($post['nwd_request_id'],$post['p8'],$post['p19'],$post['p42'],'fixture-mail-id','fixture-notification');
$oldLocal=getenv('NWD_LOCAL');$oldReferer=getenv('HTTP_REFERER');$oldPost=$_POST;
// Enable just the isolated stub delivery branches; no real adapter exists in this tree.
putenv('NWD_LOCAL=0');putenv('HTTP_REFERER=https://nwdelectricity.ru/');
try {
    foreach (array('validation','mail_queue','enqueue','rollback','mail_send','sms_throw','none') as $fault) {
        DB::reset($fault);$fixture->resetLog();$mailCalls=$smsCalls=0;
        $input=$post;
        if ($fault==='validation') { $input+=array('nwd_document_request'=>'1','nwd_document_article'=>'123','nwd_document_index'=>'1'); }
        $action=feedbackFixtureAction($input);
        $thrown=false;
        try { $action->add(); }
        catch (RuntimeException $error) { $thrown=$error->getMessage()===DiagnosticFixture::PRIVATE_MARKER; if (!$thrown) { throw $error; } }
        $pre=in_array($fault,array('validation','mail_queue','enqueue','rollback'),true);
        $fixture->check(empty($GLOBALS['legacyAdapterLoaded']),'retired adapter was never loaded');
        $fixture->check(DB::$committed===($pre?0:1),'commit count');
        $fixture->check(($action->result['nwd_submission'] ?? null) === ($pre || $thrown ? null : 'lead'), 'new successful feedback only');
        $fixture->check($thrown===in_array($fault,array('rollback','sms_throw'),true),'existing exception propagation');
        if ($pre) {
            $fixture->check($mailCalls===0 && $smsCalls===0,'no delivery before commit');
            if ($fault!=='rollback') {
                $fixture->check(DB::$store['receipt']===null && DB::$store['lead']===null && !DB::$store['mail'] && !DB::$store['hub'],'rollback or no write');
                $fixture->check(!empty($action->result['errors']),'safe failure result');
            }
        } else {
            $fixture->check(DB::$store['receipt']['feedback_id']===56 && count(DB::$store['mail'])===1 && count(DB::$store['hub'])===1,'committed lead and both queues retained');
            $fixture->check($mailCalls===1 && $smsCalls===($fault==='sms_throw'?1:0),'only synthetic delivery attempts');
            if ($fault!=='sms_throw') { $fixture->check(($action->result['result']??null)==='success','success after post-commit failure'); }
            $retry=feedbackFixtureAction($post);$retry->add();
            $fixture->check(!isset($retry->result['nwd_submission']), 'retry has no new conversion');
            $fixture->check(($retry->result['result']??null)==='success' && count(DB::$store['mail'])===1 && count(DB::$store['hub'])===1 &&
                $mailCalls===1,'repeat does not re-send');
        }
        $names=array('validation'=>array('document_validation'),'mail_queue'=>array('transaction'),'enqueue'=>array('transaction'),
            'rollback'=>array('transaction','rollback'),'mail_send'=>array('post_commit_mail'),
            'sms_throw'=>array('post_commit_sms'),'none'=>array());
        $expected=array();
        foreach ($names[$fault] as $name) { $expected[]=DiagnosticFixture::event('feedback','feedback.'.$name); }
        $fixture->events($expected,$private);
    }
    // The About mode still uses the real transaction, native message field and both queues.
    DB::reset('none');$fixture->resetLog();$mailCalls=$smsCalls=0;
    putenv('HTTP_REFERER=https://nwdelectricity.ru/o-nas/');
    $input=array_merge($post,array('p8'=>'','p42'=>'','p67'=>'Проверка формы','nwd_about_service'=>'mounting'));
    $action=feedbackFixtureAction($input);$action->add();
    $fixture->check(($action->result['result']??null)==='success' && DB::$committed===1,'About native form committed');
    $fixture->check(($action->result['nwd_submission'] ?? null) === 'lead', 'About lead accepted');
    $fixture->check(DB::$store['lead']['url']==='https://nwdelectricity.ru/o-nas/' && DB::$store['fields'][3]['value']==="Интересующая услуга: Электромонтажные работы\n\nПроверка формы",'About choice persists in the native message');
    $fixture->check(count(DB::$store['mail'])===1 && count(DB::$store['hub'])===1,'About both queues retained');
    $queued = reset(DB::$store['hub']);
    $payload = json_decode($queued['payload'], true);
    $fixture->check($queued['payload_hash'] === hash('sha256', $queued['payload'])
        && ($payload['message'] ?? null) === DB::$store['fields'][3]['value'], 'About multiline message preserves the delivery payload and its hash');
    $retry=feedbackFixtureAction($input);$retry->add();
    $fixture->check(!isset($retry->result['nwd_submission']), 'About retry has no new conversion');
    $fixture->check(($retry->result['result']??null)==='success' && count(DB::$store['mail'])===1 && count(DB::$store['hub'])===1 && $mailCalls===1,'About retries do not duplicate deliveries');
    DB::reset('none');$mailCalls=$smsCalls=0;
    foreach (array('unapproved', array('mounting')) as $bad) {
        $invalid=feedbackFixtureAction(array_merge($input,array('nwd_about_service'=>$bad)));$invalid->add();
        $fixture->check(!empty($invalid->result['errors']) && DB::$committed===0 && DB::$store['lead']===null,'About invalid selection rejected without writes');
    }
    $fixture->check(empty($GLOBALS['legacyAdapterLoaded']),'retired adapter remains unused');
} finally {
    putenv($oldLocal===false?'NWD_LOCAL':'NWD_LOCAL='.$oldLocal);
    putenv($oldReferer===false?'HTTP_REFERER':'HTTP_REFERER='.$oldReferer);
    $_POST=$oldPost;
    $fixture->close();
}
echo 'DIAGNOSTIC_FEEDBACK_FAULTS_OK='.$fixture->count().PHP_EOL;
