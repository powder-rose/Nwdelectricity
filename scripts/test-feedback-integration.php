<?php
/** Final feedback acceptance: real action, synthetic transactional ledger,
 * real lead/email/outbox builders and strictly private delivery stubs.
 * This is not a MySQL, SMTP or external HTTP integration test.
 */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/diagnostic-test-fixture.php';
require __DIR__.'/feedback-contract-baseline.php';

$fixture=new DiagnosticFixture();
define('DIAFAN',true);
define('_LANG',1);
define('ABSOLUTE_PATH',$fixture->root.'/');
define('EMAIL_CONFIG','sender@example.invalid');

function integrationCheck($ok,$label) {
    global $fixture,$caseLabel;
    $fixture->check($ok,$caseLabel.' / '.$label);
}
$caseLabel='fixture';
$services=feedbackBaselineServices();
foreach (array('feedback.action','lead','document-request','about-form','boykov-hub','service-fields',
    'service-attribution','service-lead','service-registry') as $file) {
    $fixture->copy('custom/energo/modules/feedback/'.$file.'.php');
}
foreach ($services as $mode=>$spec) {
    $fixture->copy('custom/energo/modules/feedback/'.$mode.'.php');
    $fixture->copy('custom/energo/themes/'.str_replace('-','_',$mode).'_content.php');
}
$fixture->copy('custom/energo/themes/laboratory_links.php');
$fixture->copy('custom/energo/modules/feedback/views/feedback.mail.php');
foreach (array('diagnostics','db','encoding','document_identity') as $file) {
    $fixture->copy('redaktsiya/lib/'.$file.'.php');
}
// An obsolete adapter may still exist on the server until deployment cleanup.
$fixture->write('custom/energo/themes/functions/btr.php', '<?php $GLOBALS["legacyAdapterLoaded"] = true; throw new LogicException("Retired CRM adapter must not be loaded");');
integrationCheck(!is_file(ABSOLUTE_PATH.'config.php') && count($services)===42,'private tree and independent inventory');

// No production DB class or bootstrap is loaded. Unexpected SQL is an
// assertion failure even if production code would catch the exception.
class DB {
    public static $store;
    public static $snapshot;
    public static $commits;
    public static $rollbacks;
    public static $fault;
    public static $trace;
    public static $attempts;
    public static $spec;
    public static $violations;
    public static function emptyStore() {
        return array('receipts'=>array(),'leads'=>array(),'fields'=>array(),'mail'=>array(),'hub'=>array());
    }
    public static function reset(array $spec,$fault='none') {
        self::$store=self::emptyStore();self::$snapshot=null;self::$commits=0;self::$rollbacks=0;
        self::$fault=$fault;self::$trace=array();self::$attempts=array('mail'=>array(),'sms'=>array());
        self::$spec=$spec;self::$violations=array();
    }
    public static function guard($ok,$label) {
        if (!$ok) {
            self::$violations[]=$label;
            throw new LogicException('Unexpected fixture operation: '.$label);
        }
    }
    public static function step($label,$inside) {
        self::guard((self::$snapshot!==null)===$inside,$label.' transaction boundary');
        self::$trace[]=$label;
    }
    public static function query($sql,...$args) {
        if ($sql==='START TRANSACTION') {
            self::step('begin',false);self::$snapshot=self::$store;return 1;
        }
        if ($sql==='ROLLBACK') {
            self::step('rollback',true);self::$store=self::$snapshot;self::$snapshot=null;++self::$rollbacks;return 1;
        }
        if ($sql==='COMMIT') {
            self::step('commit',true);self::$snapshot=null;++self::$commits;return 1;
        }
        if (strpos($sql,'INSERT IGNORE INTO {nwd_feedback_request}')===0) {
            self::step('receipt-insert',true);
            self::guard(count($args)===3 && preg_match('/^[a-f0-9]{32}$/D',$args[0])
                && preg_match('/^[a-f0-9]{64}$/D',$args[1]),'receipt arguments');
            if (!isset(self::$store['receipts'][$args[0]])) {
                self::$store['receipts'][$args[0]]=array('digest'=>$args[1],'feedback_id'=>0,'mail_id'=>null);
            }
        } elseif (strpos($sql,'INSERT INTO {feedback}')===0) {
            self::step('lead-insert',true);
            self::guard(count($args)===5 && $args[1]===27 && $args[2]===1 && $args[4]===0,'native lead insert');
            $id=201+count(self::$store['leads']);
            self::$store['leads'][$id]=array('id'=>$id,'created'=>$args[0],
                'url'=>htmlspecialchars($args[3],ENT_QUOTES,'UTF-8'));
            self::$store['fields'][$id]=array();return $id;
        } elseif (strpos($sql,'UPDATE {nwd_feedback_request}')===0) {
            self::step('receipt-update',true);
            self::guard(isset(self::$store['receipts'][$args[2]],self::$store['leads'][$args[0]],self::$store['mail'][$args[1]]),'receipt links');
            self::$store['receipts'][$args[2]]['feedback_id']=$args[0];
            self::$store['receipts'][$args[2]]['mail_id']=$args[1];
        } elseif (strpos($sql,'INSERT IGNORE INTO {boykov_lead_outbox}')===0) {
            self::step('hub-insert',true);
            self::guard(strpos($sql,"VALUES ('%s',%b,'%s',%d)")!==false && count($args)===4,
                'binary-safe outbox placeholder');
            if (self::$fault==='hub_queue') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
            if (!isset(self::$store['hub'][$args[0]])) {
                self::$store['hub'][$args[0]]=array('payload'=>$args[1],'payload_hash'=>$args[2]);
            }
        } else { self::guard(false,'unknown write'); }
        return 1;
    }
    private static function route($native,array $args) {
        self::step('route',false);
        $spec=self::$spec['service'];
        self::guard($spec!==null && $native===($spec[2]!=='') && $args===array($spec[1]),'canonical route and query kind');
        if (self::$fault==='route_throw') { throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER); }
        return self::$fault!=='route_inactive';
    }
    public static function query_fetch_array($sql,...$args) {
        if (strpos($sql,'SELECT s.id FROM {site} s JOIN {rewrite} r')===0) {
            return self::route(true,$args)?array('id'=>901):null;
        }
        if (strpos($sql,'SELECT a.slug,a.payload FROM {panel_article}')===0) {
            self::step('document',false);
            self::guard(self::$spec['kind']==='document' && $args===array(123),'document route lookup');
            if (self::$fault==='document_inactive') { return null; }
            return array('slug'=>'feedback-integration','payload'=>json_encode(array('content'=>
                '<section data-nwd-document="1" data-title="Fixture &quot;A&quot;"><p>Образец документа.</p></section>')));
        }
        if (strpos($sql,'SELECT digest,feedback_id,mail_id')===0) {
            self::step('receipt-read',true);
            self::guard(count($args)===1,'receipt read arguments');
            return self::$store['receipts'][$args[0]]??null;
        }
        if ($sql==='SELECT id,created,url FROM {feedback} WHERE id=%d') {
            self::step('lead-read',true);
            self::guard(isset(self::$store['leads'][$args[0]]),'lead read existing');
            return self::$store['leads'][$args[0]];
        }
        if (strpos($sql,'SELECT payload_hash FROM {boykov_lead_outbox}')===0) {
            self::step('hub-read',true);
            if (self::$fault==='hub_hash') { return array('payload_hash'=>str_repeat('0',64)); }
            return self::$store['hub'][$args[0]]??null;
        }
        self::guard(false,'unknown row query');
    }
    public static function query_fetch_all($sql,...$args) {
        if (strpos($sql,'SELECT r.rewrite FROM {rewrite} r')===0) {
            return self::route(false,$args)?array(array('rewrite'=>self::$spec['service'][1])):array();
        }
        if (strpos($sql,'SELECT p.name1 label,p.type,CASE')===0) {
            self::step('fields-read',true);
            self::guard(isset(self::$store['fields'][$args[0]]),'field read existing');
            return self::$store['fields'][$args[0]];
        }
        self::guard(false,'unknown list query');
    }
    public static function query_result($sql,...$args) {
        self::step('form-read',true);
        self::guard($sql==='SELECT [name] FROM {site} WHERE id=%d' && $args===array(27),'form name lookup');
        return 'Обратная связь';
    }
    public static function insertFields(array $value) {
        self::step('fields-insert',true);
        $id=$value['id'];
        self::guard($value['table']==='feedback' && isset(self::$store['fields'][$id])
            && self::$store['fields'][$id]===array(),'native fields target');
        foreach ($value['params'] as $p) {
            $raw=$_POST['p'.$p['id']]??'';
            self::guard(is_string($raw),'native string value');
            // Mimic the HTML-escaped values read back from DIAFAN.
            self::$store['fields'][$id][]=array('label'=>$p['name'],'type'=>$p['type'],
                'value'=>str_replace("\n","<br>\n",htmlspecialchars($raw,ENT_QUOTES,'UTF-8')));
        }
    }
    public static function queueMail(array $args) {
        self::step('mail-queue',true);
        if (self::$fault==='mail_queue') { return false; }
        $id='fixture-mail-'.(count(self::$store['mail'])+1);
        self::$store['mail'][$id]=$args;return $id;
    }
    public static function delivery($kind,array $args) {
        self::step($kind==='mail'?'mail-send':$kind,false);
        self::guard(self::$commits>0,'delivery requires a commit');
        self::$attempts[$kind][]=$args;
        if (self::$fault===array('mail'=>'mail_send','sms'=>'sms_throw')[$kind]) {
            throw new RuntimeException(DiagnosticFixture::PRIVATE_MARKER);
        }
    }

}

class Action {
    public $result=array();public $site_id=27;public $model;public $diafan;
    public function result() { return !empty($this->result['errors']); }
    public function check_site_id() {}
    public function empty_required_field($value) {
        DB::step('native-required',false);
        // No native CMS bootstrap: all submitted contact fields are valid.
        foreach ($value['params'] as $p) {
            if ($p['required'] && trim($_POST['p'.$p['id']]??'')==='') {
                $this->result['errors']['p'.$p['id']]='fixture required';
            }
        }
    }
    public function insert_values($value) { DB::insertFields($value); }
}
class IntegrationModel {
    public function get_params($value) {
        return array(
            array('id'=>8,'name'=>'Ваше имя','type'=>'text','required'=>true),
            array('id'=>19,'name'=>'Телефон','type'=>'phone','required'=>true),
            array('id'=>42,'name'=>'Почта','type'=>'email','required'=>true),
            array('id'=>67,'name'=>'Сообщение','type'=>'textarea','required'=>true)
        );
    }
}
class IntegrationMail {
    public function db_add(...$args) { return DB::queueMail($args); }
    public function message_send($id) {
        DB::guard(isset(DB::$store['mail'][$id]),'delivery references durable mail');
        DB::delivery('mail',array($id));
    }
    public function message_add_sms(...$args) { DB::delivery('sms',$args); }
}
class IntegrationDiafan {
    public $_users;public $_captcha;public $_postman;
    public function __construct() {
        $this->_users=(object)array('id'=>0);
        $this->_captcha=new class { public function configmodules(...$args) { return false; } };
        $this->_postman=new IntegrationMail();
    }
    public function filter($value,$type,$key) { return $value[$key]??''; }
    public function configmodules(...$args) {
        return array('emailconf'=>false,'sendsmsadmin'=>true,'sms_message_admin'=>'fixture SMS',
            'sms_admin'=>'+70000000000','add_message'=>'fixture success')[$args[0]]??false;
    }
}
require ABSOLUTE_PATH.'custom/energo/modules/feedback/feedback.action.php';

$actions=0;$scenarios=0;
function integrationAction(array $post) {
    global $actions;
    ++$actions;
    DB::$trace=array();
    $_POST=$post;
    $action=new Feedback_action();$action->model=new IntegrationModel();$action->diafan=new IntegrationDiafan();
    $thrown=false;
    try { $action->add(); }
    catch (RuntimeException $error) {
        if ($error->getMessage()!==DiagnosticFixture::PRIVATE_MARKER || DB::$fault!=='sms_throw') { throw $error; }
        $thrown=true;
    }
    integrationCheck(empty($GLOBALS['legacyAdapterLoaded']),'retired adapter was never loaded');
    integrationCheck(DB::$snapshot===null && DB::$violations===array(),'closed transaction and no fixture violations');
    return array($action->result,$thrown);
}
function integrationSuccess(array $response,$marker,$success) {
    $expected=array('errors'=>array(0=>$success),'result'=>'success','data'=>array('form'=>false));
    if ($marker!==null) { $expected['nwd_submission']=$marker; }
    integrationCheck($response===array($expected,false),'exact successful response');
}
function integrationReject(array $response,$error) {
    integrationCheck($response===array(array('errors'=>array(0=>$error)),false),'exact rejected response');
}
function integrationPrefix(array $mode) {
    if ($mode['kind']==='service') { return array('route'); }
    if ($mode['kind']==='document') { return array('document','native-required'); }
    return array('native-required');
}
function integrationFreshTrace(array $mode) {
    return array_merge(integrationPrefix($mode),array('begin','receipt-insert','receipt-read','lead-insert',
        'fields-insert','lead-read','form-read','fields-read','mail-queue','receipt-update','hub-insert','hub-read',
        'commit','mail-send','sms'));
}
function integrationRetryTrace(array $mode) {
    return array_merge(integrationPrefix($mode),array('begin','receipt-insert','receipt-read',
        'lead-read','form-read','fields-read','hub-insert','hub-read','commit'));
}
function integrationNoWrite() {
    integrationCheck(DB::$store===DB::emptyStore() && DB::$commits===0
        && DB::$attempts===array('mail'=>array(),'sms'=>array()),'nothing persisted or delivered');
}
function integrationReset(array $mode,$fault='none') {
    global $fixture;
    DB::reset($mode,$fault);$fixture->resetLog();
    // Intentionally unrelated referrer for special/document modes. Their
    // canonical source must be derived on the server, not from this value.
    putenv('HTTP_REFERER='.($mode['kind']==='ordinary'?'https://www.nwdelectricity.ru/kontakty/?bad=1':
        ($mode['kind']==='about'?'https://nwdelectricity.ru/o-nas/?utm_source=ignored':'https://example.invalid/forged/')));
}
function integrationEvents(array $names,array $mode) {
    global $fixture;
    $expected=array();
    foreach ($names as $name) { $expected[]=DiagnosticFixture::event('feedback','feedback.'.$name); }
    $fixture->events($expected,array($mode['post']['nwd_request_id'],$mode['post']['p8'],$mode['post']['p19'],
        $mode['post']['p42'],'fixture-mail-1','Request data changed'));
}
function integrationPersisted(array $mode,$requestId,$ordinal=1) {
    $id=200+$ordinal;$mailId='fixture-mail-'.$ordinal;$event='request-'.$requestId;
    $receipt=DB::$store['receipts'][$requestId]??null;
    $row=DB::$store['leads'][$id]??null;
    integrationCheck(is_array($receipt) && $receipt['feedback_id']===$id && $receipt['mail_id']===$mailId
        && is_array($row) && html_entity_decode($row['url'],ENT_QUOTES,'UTF-8')===$mode['storedUrl'],'receipt and canonical source');
    $raw=array('site_id'=>27);
    if ($mode['kind']==='service') { $raw['service_source']=$mode['storedUrl']; }
    if ($mode['kind']==='document') { $raw['document_source']=$mode['storedUrl']; }
    $raw+=array('p8'=>$mode['post']['p8'],'p19'=>$mode['post']['p19'],'p42'=>$mode['post']['p42']);
    if ($mode['kind']!=='document') { $raw['p67']=$mode['message']; }
    integrationCheck($receipt['digest']===hash('sha256',serialize($raw)),'exact receipt digest');
    integrationCheck(count(DB::$store['fields'][$id])===($mode['kind']==='document'?3:4),'native field count');
    $native=array('Ваше имя'=>$mode['post']['p8'],'Телефон'=>$mode['post']['p19'],'Почта'=>$mode['post']['p42']);
    if ($mode['kind']!=='document') { $native['Сообщение']=$mode['message']; }
    $nativeFields=array();
    foreach (DB::$store['fields'][$id] as $field) {
        $nativeFields[$field['label']]=html_entity_decode(str_replace("<br>\n","\n",$field['value']),ENT_QUOTES,'UTF-8');
    }
    integrationCheck($nativeFields===$native,'native stored values and labels');

    $expectedFields=array(array('label'=>'Ваше имя','value'=>$mode['post']['p8']),
        array('label'=>'Телефон','value'=>$mode['post']['p19']),array('label'=>'Почта','value'=>$mode['post']['p42']));
    if ($mode['kind']==='document') {
        $expectedFields[]=array('label'=>'Документ','value'=>'Fixture "A"');
    } else {
        $expectedFields[]=array('label'=>$mode['textarea'],'value'=>$mode['message']);
        if ($mode['kind']==='service') { $expectedFields[]=array('label'=>'Услуга','value'=>$mode['form']); }
        if (($mode['post']['nwd_service']??'')==='tubular-arrester') { $expectedFields[]=array('label'=>'Категория обращения','value'=>'Предварительная техническая оценка'); }
    }
    $hubFields=$expectedFields;
    $hubFields[]=array('label'=>'Номер заявки на сайте','value'=>(string)$id);
    $expectedPayload=array('eventId'=>$event,'createdAt'=>gmdate('Y-m-d\TH:i:s.000\Z',$row['created']),
        'name'=>$mode['post']['p8'],'phone'=>$mode['post']['p19'],'email'=>$mode['post']['p42'],
        'service'=>$mode['form'],'message'=>$mode['message'],'pageUrl'=>$mode['pageUrl'],
        'form'=>$mode['form'],'fields'=>$hubFields);
    $queued=DB::$store['hub'][$event]??null;
    integrationCheck(is_array($queued) && $queued['payload_hash']===hash('sha256',$queued['payload'])
        && json_decode($queued['payload'],true,512,JSON_THROW_ON_ERROR)===$expectedPayload,'outbox JSON, field order and hash');

    $mail=DB::$store['mail'][$mailId]??null;
    integrationCheck(is_array($mail) && count($mail)===6 && $mail[0]==='office@nwdelectricity.ru'
        && $mail[1]==='Новая заявка №'.$id.' · '.$mode['form']
        && $mail[3]===EMAIL_CONFIG && $mail[4]==='mail' && $mail[5]===true,'mail queue envelope');
    integrationCheck(strpos($mail[2],htmlspecialchars($mode['url'],ENT_QUOTES,'UTF-8'))!==false
        && strpos($mail[2],'tel:+70000000000')!==false
        && strpos($mail[2],'mailto:fixture@example.invalid')!==false
        && strpos($mail[2],'<резерв>')===false,'email source, contacts and escaped HTML');
    foreach ($expectedFields as $field) {
        integrationCheck(strpos($mail[2],htmlspecialchars($field['label'],ENT_QUOTES,'UTF-8'))!==false,
            'email label');
        foreach (explode("\n",$field['value']) as $line) {
            integrationCheck($line==='' || strpos($mail[2],htmlspecialchars($line,ENT_QUOTES,'UTF-8'))!==false,'email escaped value');
        }
    }

    integrationCheck(DB::$attempts['mail'][$ordinal-1]===array($mailId)
        && DB::$attempts['sms'][$ordinal-1]===array('fixture SMS','+70000000000'),'exact synthetic delivery attempts');
    foreach (array('receipts','leads','fields','mail','hub') as $key) {
        integrationCheck(count(DB::$store[$key])===$ordinal,'ledger cardinality '.$key);
    }
    foreach (DB::$attempts as $attempts) { integrationCheck(count($attempts)===$ordinal,'delivery attempt cardinality'); }
}

$message="Щит \"A\" & <резерв> \\ путь\nСтрока 2";
$basePost=array('nwd_consent'=>'1','nwd_request_id'=>str_repeat('c',32),'add_c'=>'4l',
    'p8'=>'Fixture & Тест','p19'=>'+7 000 000-00-00','p42'=>'fixture@example.invalid','p67'=>$message);
$genericFailure='Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам.';
$modes=array();
foreach ($services as $mode=>$spec) {
    $source='https://nwdelectricity.ru/'.$spec[1].'/';
    $attribution=array('gclid'=>'fixture-"g"','utm_source'=>'fixture\\src');
    $post=$basePost+array('nwd_service'=>$mode,'nwd_attribution'=>json_encode($attribution));
    $modes[$mode]=array('kind'=>'service','service'=>$spec,'post'=>$post,'storedUrl'=>$source,'url'=>$source,'pageUrl'=>$source,
        'form'=>$spec[3],'textarea'=>$spec[4],'message'=>$message."\n\nРекламный источник:\nutm_source: fixture\\src\ngclid: fixture-\"g\"",
        'success'=>$spec[5],'failure'=>feedbackBaselineErrors($spec)['failure'],'marker'=>'lead');
}
foreach (array('ordinary'=>'kontakty','about'=>'o-nas') as $mode=>$path) {
    $source='https://nwdelectricity.ru/'.$path.'/';
    $modes[$mode]=array('kind'=>$mode,'service'=>null,'post'=>$basePost,'storedUrl'=>$source,'url'=>$source,'pageUrl'=>$source,
        'form'=>'Обратная связь','textarea'=>'Сообщение','message'=>$message,
        'success'=>'fixture success','failure'=>$genericFailure,'marker'=>'lead');
}
$modes['about']['post']['nwd_about_service']='mounting';
$modes['about']['message']="Интересующая услуга: Электромонтажные работы\n\n".$message;
$modes['cable-repair']['post']['nwd_cable_repair_task']='Монтаж или замена концевой муфты';
$modes['cable-repair']['message']="Вид работ: Монтаж или замена концевой муфты\n".$modes['cable-repair']['message'];
$modes['phasing-ru']['post']['nwd_ru_equipment']='ГРЩ';
$modes['phasing-ru']['post']['nwd_ru_voltage']='До 1 кВ';
$modes['phasing-ru']['message']="Тип оборудования: ГРЩ\nНоминальное напряжение: До 1 кВ\n".$modes['phasing-ru']['message'];
$modes['occupational-safety']['post']['nwd_os_task']='Документы для допуска подрядчика на объект';
$modes['occupational-safety']['message']="Ваша задача: Документы для допуска подрядчика на объект\n".$modes['occupational-safety']['message'];
$modes['grounding-loop']['post']['nwd_grounding_address']='Москва, Тестовая улица, 1';
$modes['grounding-loop']['message']="Адрес объекта: Москва, Тестовая улица, 1\n".$modes['grounding-loop']['message'];
$modes['touch-step-voltage']['post']['nwd_touch_step_address']='Москва, Тестовая улица, 1';
$modes['touch-step-voltage']['message']="Адрес объекта: Москва, Тестовая улица, 1\n".$modes['touch-step-voltage']['message'];
$modes['paper-insulated-cable']['post']['nwd_bpi_mark']='АСБ 3×120';
$modes['paper-insulated-cable']['post']['nwd_bpi_voltage']='10 кВ';
$modes['paper-insulated-cable']['post']['nwd_bpi_purpose']='Испытания после ремонта';
$modes['paper-insulated-cable']['message']="Номер услуги: 030\nМарка кабеля: АСБ 3×120\nНоминальное напряжение: 10 кВ\nЦель испытаний: Испытания после ремонта\n".$modes['paper-insulated-cable']['message'];
$modes['xlpe-cable']['post']['nwd_xlpe_mark']='АПвПу 1×240/25';
$modes['xlpe-cable']['post']['nwd_xlpe_voltage']='10 кВ';
$modes['xlpe-cable']['post']['nwd_xlpe_purpose']='Испытания после ремонта';
$modes['xlpe-cable']['message']="Номер услуги: 031\nМарка кабеля: АПвПу 1×240/25\nНоминальное напряжение: 10 кВ\nВид испытаний: Испытания после ремонта\n".$modes['xlpe-cable']['message'];
$modes['mobile-hv-lab']['post']['nwd_hv_location']='Москва, объект';
$modes['mobile-hv-lab']['post']['nwd_hv_object']='Трансформаторная подстанция';
$modes['mobile-hv-lab']['post']['nwd_hv_voltage']='10 кВ';
$modes['mobile-hv-lab']['message']="Номер услуги: 032\nМестонахождение объекта: Москва, объект\nНоминальное напряжение: 10 кВ\nТип объекта: Трансформаторная подстанция\n".$modes['mobile-hv-lab']['message'];
$modes['hv-testing']['post']['nwd_hvtest_equipment']='Трансформаторная подстанция';
$modes['hv-testing']['post']['nwd_hvtest_voltage']='10 кВ';
$modes['hv-testing']['post']['nwd_hvtest_purpose']='Ввод в эксплуатацию';
$modes['hv-testing']['message']="Номер услуги: 033\nТип оборудования: Трансформаторная подстанция\nНоминальное напряжение: 10 кВ\nЦель испытаний: Ввод в эксплуатацию\n".$modes['hv-testing']['message'];
$modes['power-transformer']['post']['nwd_ptr_type']='Масляный';
$modes['power-transformer']['post']['nwd_ptr_power']='1000 кВА';
$modes['power-transformer']['post']['nwd_ptr_voltage']='10/0,4 кВ';
$modes['power-transformer']['message']="Номер услуги: 034\nТип трансформатора: Масляный\nМощность трансформатора: 1000 кВА\nНоминальное напряжение: 10/0,4 кВ\n".$modes['power-transformer']['message'];
$modes['instrument-transformer']['post']['nwd_it_equipment']='Трансформаторы тока';
$modes['instrument-transformer']['post']['nwd_it_voltage']='10 кВ';
$modes['instrument-transformer']['post']['nwd_it_quantity']='12';
$modes['instrument-transformer']['message']="Номер услуги: 035\nТип оборудования: Трансформаторы тока\nКласс напряжения: 10 кВ\nКоличество трансформаторов: 12\n".$modes['instrument-transformer']['message'];
$modes['hv-fuse']['post']['nwd_hvf_equipment']='ПКТ';
$modes['hv-fuse']['post']['nwd_hvf_voltage']='10 кВ';
$modes['hv-fuse']['post']['nwd_hvf_quantity']='12';
$modes['hv-fuse']['post']['nwd_hvf_scope']='Испытания предохранителей';
$modes['hv-fuse']['message']="Номер услуги: 036\nТип предохранителей: ПКТ\nКласс напряжения: 10 кВ\nКоличество предохранителей: 12\nСостав работ: Испытания предохранителей\n".$modes['hv-fuse']['message'];
$modes['oil-breaker']['post']['nwd_ocb_model']='ВМП-10';
$modes['oil-breaker']['post']['nwd_ocb_drive']='Пружинный';
$modes['oil-breaker']['post']['nwd_ocb_voltage']='10 кВ';
$modes['oil-breaker']['post']['nwd_ocb_quantity']='12';
$modes['oil-breaker']['post']['nwd_ocb_reason']='Плановые испытания';
$modes['oil-breaker']['message']="Номер услуги: 037\nМодель выключателя: ВМП-10\nТип привода: Пружинный\nКласс напряжения: 10 кВ\nКоличество выключателей: 12\nОснование для проведения испытаний: Плановые испытания\n".$modes['oil-breaker']['message'];
$modes['capacitor-testing']['post']['nwd_cap_equipment']='Автоматическая конденсаторная установка';
$modes['capacitor-testing']['post']['nwd_cap_voltage']='0,4 кВ';
$modes['capacitor-testing']['post']['nwd_cap_power']='300,5';
$modes['capacitor-testing']['post']['nwd_cap_quantity']='2';
$modes['capacitor-testing']['post']['nwd_cap_stages']='8';
$modes['capacitor-testing']['message']="Номер услуги: 038\nТип оборудования: Автоматическая конденсаторная установка\nНоминальное напряжение: 0,4 кВ\nМощность установки, квар: 300,5\nКоличество установок или конденсаторов: 2\nКоличество ступеней: 8\n".$modes['capacitor-testing']['message'];
$modes['tubular-arrester']['post']['nwd_ta_equipment']='РТФ';
$modes['tubular-arrester']['post']['nwd_ta_voltage']='10 кВ';
$modes['tubular-arrester']['post']['nwd_ta_quantity']='6';
$modes['tubular-arrester']['post']['nwd_ta_location']='Воздушная линия электропередачи';
$modes['tubular-arrester']['post']['nwd_ta_region']='Московская область';
$modes['tubular-arrester']['message']="Номер услуги: 039\nТип разрядников: РТФ\nКласс напряжения: 10 кВ\nКоличество разрядников: 6\nМесто установки: Воздушная линия электропередачи\nРегион расположения объекта: Московская область\n".$modes['tubular-arrester']['message'];
$modes['power-quality']['post']['nwd_pq_object']='Производственное предприятие';
$modes['power-quality']['post']['nwd_pq_problem']='Скачки напряжения';
$modes['power-quality']['post']['nwd_pq_duration']='24 часа';
$modes['power-quality']['message']="Номер услуги: 040\nТип объекта: Производственное предприятие\nНаблюдаемая проблема: Скачки напряжения\nПродолжительность мониторинга: 24 часа\n".$modes['power-quality']['message'];
$modes['sks-testing']['post']['nwd_sks_type']='Витая пара Cat 6';
$modes['sks-testing']['post']['nwd_sks_count']='240';
$modes['sks-testing']['post']['nwd_sks_goal']='Сдача объекта заказчику';
$modes['sks-testing']['message']="Номер услуги: 042\nТип кабельной системы: Витая пара Cat 6\nКоличество линий: 240\nЦель проверки: Сдача объекта заказчику\n".$modes['sks-testing']['message'];
$docPage='https://nwdelectricity.ru/articles/feedback-integration/';
$docPost=$basePost+array('nwd_document_request'=>'1','nwd_document_article'=>'123','nwd_document_index'=>'1');
unset($docPost['p67']);
$modes['document']=array('kind'=>'document','service'=>null,'post'=>$docPost,
    'storedUrl'=>$docPage.'#nwd-document=1&title=Fixture%20%22A%22','url'=>$docPage.'#nwd-document-1','pageUrl'=>$docPage,
    'form'=>'Запрос документа','textarea'=>'','message'=>'','success'=>'fixture success','failure'=>$genericFailure,'marker'=>'document');

$oldLocal=getenv('NWD_LOCAL');$oldReferer=getenv('HTTP_REFERER');$oldPost=$_POST;
// Enable delivery branches only against the synthetic mail/SMS adapters.
putenv('NWD_LOCAL=0');
try {
    foreach ($modes as $name=>$mode) {
        $caseLabel=$name.' fresh/repeat/changed/new';
        integrationReset($mode);$post=$mode['post'];$requestId=$post['nwd_request_id'];
        integrationSuccess(integrationAction($post),$mode['marker'],$mode['success']);
        integrationCheck(DB::$trace===integrationFreshTrace($mode) && DB::$commits===1,'fresh operation order');
        integrationPersisted($mode,$requestId);
        $committed=DB::$store;$attempts=DB::$attempts;
        integrationSuccess(integrationAction($post),null,$mode['success']);
        integrationCheck(DB::$trace===integrationRetryTrace($mode) && DB::$store===$committed
            && DB::$attempts===$attempts && DB::$commits===2,'replay does not duplicate anything');
        $changed=$post;$changed['p8']='Changed fixture contact';
        integrationReject(integrationAction($changed),$mode['failure']);
        integrationCheck(DB::$trace===array_merge(integrationPrefix($mode),array('begin','receipt-insert','receipt-read','rollback'))
            && DB::$store===$committed && DB::$attempts===$attempts && DB::$rollbacks===1,'changed replay rolled back');
        $new=$post;$new['nwd_request_id']=str_repeat('d',32);
        integrationSuccess(integrationAction($new),$mode['marker'],$mode['success']);
        integrationCheck(DB::$trace===integrationFreshTrace($mode) && DB::$commits===3,'new identifier accepts a new lead');
        integrationPersisted($mode,$new['nwd_request_id'],2);
        foreach ($committed as $key=>$records) {
            foreach ($records as $recordId=>$record) {
                integrationCheck(DB::$store[$key][$recordId]===$record,'first committed record unchanged');
            }
        }
        integrationEvents(array('transaction'),$mode);++$scenarios;

        foreach (array('mail_queue','hub_queue','hub_hash') as $fault) {
            $caseLabel=$name.' '.$fault;
            integrationReset($mode,$fault);
            integrationReject(integrationAction($post),$mode['failure']);
            integrationNoWrite();
            $blocked=array('mail_queue'=>'mail-queue','hub_queue'=>'hub-insert','hub_hash'=>'hub-read')[$fault];
            $order=integrationFreshTrace($mode);
            $expected=array_slice($order,0,array_search($blocked,$order,true)+1);
            $expected[]='rollback';
            integrationCheck(DB::$trace===$expected && DB::$rollbacks===1,'pre-commit rollback order');
            DB::$fault='none';
            integrationSuccess(integrationAction($post),$mode['marker'],$mode['success']);
            integrationCheck(DB::$trace===integrationFreshTrace($mode) && DB::$commits===1,'rollback permits clean retry');
            integrationPersisted($mode,$requestId);
            integrationEvents(array('transaction'),$mode);++$scenarios;
        }
        foreach (array('mail_send'=>'post_commit_mail','sms_throw'=>'post_commit_sms') as $fault=>$operation) {
            $caseLabel=$name.' '.$fault;
            integrationReset($mode,$fault);
            $response=integrationAction($post);
            if ($fault==='sms_throw') {
                integrationCheck($response===array(array(),true),'SMS failure propagates without conversion marker');
            } else { integrationSuccess($response,$mode['marker'],$mode['success']); }
            integrationCheck(DB::$trace===integrationFreshTrace($mode) && DB::$commits===1 && DB::$rollbacks===0,
                'durable commit precedes all delivery attempts');
            integrationPersisted($mode,$requestId);
            $committed=DB::$store;$attempts=DB::$attempts;
            DB::$fault='none';
            integrationSuccess(integrationAction($post),null,$mode['success']);
            integrationCheck(DB::$trace===integrationRetryTrace($mode) && DB::$store===$committed
                && DB::$attempts===$attempts && DB::$commits===2,'delivery failure replay is not a new conversion');
            integrationEvents(array($operation),$mode);++$scenarios;
        }
        if ($mode['kind']==='service') {
            foreach (array('route_inactive','route_throw') as $fault) {
                $caseLabel=$name.' '.$fault;
                integrationReset($mode,$fault);
                integrationReject(integrationAction($post),$mode['failure']);
                integrationNoWrite();
                integrationCheck(DB::$trace===array('route') && DB::$rollbacks===0,'route failure before transaction');
                integrationEvents($fault==='route_throw'?array('service_validation'):array(),$mode);++$scenarios;
            }
        }
    }
    $mode=$modes['document'];
    $caseLabel='document inactive';
    integrationReset($mode,'document_inactive');
    integrationReject(integrationAction($mode['post']),'Этот документ сейчас недоступен. Обновите статью.');
    integrationNoWrite();integrationCheck(DB::$trace===array('document'),'unpublished document rejected before write');
    integrationEvents(array(),$mode);++$scenarios;

    $caseLabel='document and service conflict';
    integrationReset($mode);
    integrationReject(integrationAction($mode['post']+array('nwd_service'=>'thermal')),feedbackBaselineErrors()['failure']);
    integrationNoWrite();integrationCheck(DB::$trace===array('document'),'valid document cannot be combined with a service');
    integrationEvents(array(),$mode);++$scenarios;

    $caseLabel='matrix';
    integrationCheck(count($modes)===45 && $scenarios===356 && $actions===716,'complete integration matrix');
} finally {
    putenv($oldLocal===false?'NWD_LOCAL':'NWD_LOCAL='.$oldLocal);
    putenv($oldReferer===false?'HTTP_REFERER':'HTTP_REFERER='.$oldReferer);
    $_POST=$oldPost;
    $fixture->close();
}
echo 'FEEDBACK_INTEGRATION_SERVICES='.count($services)."\n";
echo 'FEEDBACK_INTEGRATION_MODES='.count($modes)."\n";
echo 'FEEDBACK_INTEGRATION_SCENARIOS='.$scenarios."\n";
echo 'FEEDBACK_INTEGRATION_ACTIONS='.$actions."\n";
echo 'FEEDBACK_INTEGRATION_OK='.$fixture->count()."\n";
