<?php
/** Characterization suite for the existing specialized service forms.
 * Executes real form handlers and lead assembly with a strictly read-only
 * synthetic DB class. No CMS bootstrap, config, network or mail delivery.
 */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
define('DIAFAN',true);
define('_LANG',1);
define('ABSOLUTE_PATH',dirname(__DIR__).'/');
require __DIR__.'/feedback-contract-baseline.php';

$checks=0;
function feedbackContractCheck($condition,$label) {
    global $checks;
    if (!$condition) { throw new RuntimeException('FEEDBACK_CONTRACT_FAILED='.$label); }
    ++$checks;
}
class DB {
    public static $spec;
    public static $active;
    public static $routeReads;
    public static $lead;
    public static $fields;
    public static $leadReads;
    public static function reset(array $spec,$active) {
        self::$spec=$spec;self::$active=$active;self::$routeReads=array();
        self::$lead=null;self::$fields=array();self::$leadReads=array();
    }
    private static function route($kind,$sql,array $args) {
        $spec=self::$spec;
        $expected=$spec[2]!==''?'native-theme':'active-path';
        feedbackContractCheck($kind===$expected && $args===array($spec[1]),'route type and canonical argument '.$spec[0]);
        if ($kind==='native-theme') {
            foreach (array("r.module_name='site'","r.element_type='element'","s.theme='".$spec[2]."'","s.trash='0'","s.act1='1'","r.rewrite='%s'") as $part) {
                feedbackContractCheck(strpos($sql,$part)!==false,'native predicate '.$spec[0].' '.$part);
            }
            // Current native route and shared active-path contracts differ.
            // Any intentional access-policy change must be reviewed separately.
            feedbackContractCheck(strpos($sql,"s.access=")===false,'baseline native access predicate '.$spec[0]);
        } else {
            foreach (array("r.module_name='site'","r.element_type='element'","r.module_name='shop'","r.element_type='cat'",
                "s.trash='0'","s.act1='1'","s.access='0'","c.trash='0'","c.act1='1'","c.access='0'",
                "e.trash='0'","e.act1='1'","e.access='0'","TRIM(BOTH '/' FROM r.rewrite) IN ('%s')") as $part) {
                feedbackContractCheck(strpos($sql,$part)!==false,'shared predicate '.$spec[0].' '.$part);
            }
        }
        self::$routeReads[]=$kind;
    }
    public static function query_fetch_array($sql,...$args) {
        if (strpos($sql,'SELECT s.id FROM {site} s JOIN {rewrite} r')===0) {
            self::route('native-theme',$sql,$args);
            return self::$active?array('id'=>901):null;
        }
        if ($sql==='SELECT id,created,url FROM {feedback} WHERE id=%d' && $args===array(201) && self::$lead) {
            self::$leadReads[]='record';return self::$lead;
        }
        throw new LogicException('Unexpected fixture array query');
    }
    public static function query_fetch_all($sql,...$args) {
        if (strpos($sql,'SELECT r.rewrite FROM {rewrite} r')===0) {
            self::route('active-path',$sql,$args);
            return self::$active?array(array('rewrite'=>self::$spec[1])):array();
        }
        if (strpos($sql,'SELECT p.name1 label,p.type,CASE')===0 && $args===array(201) && self::$lead) {
            self::$leadReads[]='fields';return self::$fields;
        }
        throw new LogicException('Unexpected fixture list query');
    }
    public static function query_result($sql,...$args) {
        if ($sql==='SELECT [name] FROM {site} WHERE id=%d' && $args===array(27) && self::$lead) {
            self::$leadReads[]='name';return 'Обратная связь';
        }
        throw new LogicException('Unexpected fixture scalar query');
    }
    public static function query($sql,...$args) {
        throw new LogicException('DB writes forbidden in feedback contract tests');
    }
}
function feedbackContractParam($id,$type,$name) {
    return array('id'=>$id,'type'=>$type,'name'=>$name,'required'=>true);
}
function feedbackContractJson(array $data) {
    return json_encode($data,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

$services=feedbackBaselineServices();
feedbackContractCheck(count($services)===42,'inventory count');
feedbackContractCheck(count(array_unique(array_column($services,1)))===42,'unique canonical routes');
feedbackContractCheck(count(array_filter($services,function($spec){return $spec[2]!=='';}))===3,'native theme group');
foreach ($services as $mode=>$spec) {
    require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/'.$mode.'.php';
}
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/lead.php';
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/boykov-hub.php';
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/about-form.php';
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/service-registry.php';

$registry=nwdFeedbackServiceRegistry();
feedbackContractCheck(array_keys($registry)===array_keys($services),'exact registry inventory and lead order');
foreach ($services as $mode=>$spec) {
    $expected=array('file'=>$mode.'.php','copy'=>$spec[0].'Copy','validate'=>$spec[0].'Validate','lead'=>$spec[0].'Lead');
    feedbackContractCheck(nwdFeedbackResolveService($mode)===$expected,'registry dispatch '.$mode);
    foreach (array('copy','validate','lead') as $key) {
        feedbackContractCheck(is_callable($registry[$mode][$key]),'registry callable '.$mode.' '.$key);
    }
}
$invalidModes=array('','unknown','RCD','rcd ','../lead','nwdRcdValidate','0',0,1,true,false,array('rcd'),null);
foreach ($invalidModes as $mode) {
    feedbackContractCheck(nwdFeedbackResolveService($mode)===null,'strict mode rejection '.var_export($mode,true));
}


$baseParams=array(
    feedbackContractParam(8,'text','Ваше имя'),
    feedbackContractParam(19,'phone','Телефон'),
    feedbackContractParam(42,'email','Почта'),
    feedbackContractParam(67,'textarea','Сообщение'),
);
$basePost=array(
    'p8'=>'  Тестовый контакт  ','p19'=>' +7 000 000-00-00 ',
    'p42'=>' fixture@example.invalid ','p67'=>"  Объект: щит № 1\nСтрока 2  ",
    'nwd_consent'=>'1','nwd_request_id'=>str_repeat('a',32),'add_c'=>'4l',
    'extra'=>'unchanged'
);
$cases=array();
function feedbackContractCase($label,array $change=array(),$accepted=true,$params=null,$active=true,array $initialErrors=array(),array $remove=array()) {
    global $cases,$baseParams,$basePost;
    $post=array_replace($basePost,$change);
    foreach ($remove as $key) { unset($post[$key]); }
    $cases[]=array('label'=>$label,'params'=>$params??$baseParams,'post'=>$post,'expected'=>$accepted,'active'=>$active,'errors'=>$initialErrors);
}
feedbackContractCase('all four fields trim');
feedbackContractCase('only phone',array(),true,null,true,array(),array('p8','p42','p67'));
feedbackContractCase('empty optional',array('p8'=>'','p42'=>'','p67'=>''));
feedbackContractCase('phone empty',array('p19'=>''),false);
feedbackContractCase('phone whitespace',array('p19'=>'   '),false);
feedbackContractCase('phone missing',array(),false,null,true,array(),array('p19'));
feedbackContractCase('phone array',array('p19'=>array('70000000000')),false);
feedbackContractCase('phone numeric',array('p19'=>70000000000),false);
feedbackContractCase('phone 9 digits',array('p19'=>'123456789'),false);
feedbackContractCase('phone 10 digits',array('p19'=>'1234567890'));
feedbackContractCase('phone 15 digits',array('p19'=>'+123456789012345'));
feedbackContractCase('phone 16 digits',array('p19'=>'+1234567890123456'),false);
feedbackContractCase('phone punctuation',array('p19'=>'+7 (000) 000-00-00'));
feedbackContractCase('phone invalid plus',array('p19'=>'7+0000000000'),false);
feedbackContractCase('phone letters',array('p19'=>'1234567890x'),false);
feedbackContractCase('phone 40 bytes',array('p19'=>'1'.str_repeat(' ',30).'234567890'));
feedbackContractCase('phone 41 bytes',array('p19'=>'1'.str_repeat(' ',31).'234567890'),false);
feedbackContractCase('name multibyte 100',array('p8'=>str_repeat('Я',100)));
feedbackContractCase('name multibyte 101',array('p8'=>str_repeat('Я',101)),false);
feedbackContractCase('name array',array('p8'=>array('name')),false);
feedbackContractCase('name zero byte',array('p8'=>"text\0"),false);
feedbackContractCase('name invalid UTF-8',array('p8'=>"\xC3\x28"),false);
feedbackContractCase('email wrong',array('p42'=>'not-an-email'),false);
feedbackContractCase('email array',array('p42'=>array('mail')),false);
feedbackContractCase('email over limit',array('p42'=>str_repeat('a',245).'@example.invalid'),false);
feedbackContractCase('message multibyte 4000',array('p67'=>str_repeat('я',4000)));
feedbackContractCase('message multibyte 4001',array('p67'=>str_repeat('я',4001)),false);
feedbackContractCase('message tab and newline',array('p67'=>"  Строка\t1\r\nСтрока 2  "));
feedbackContractCase('message control byte',array('p67'=>"a\x01b"),false);
feedbackContractCase('message array',array('p67'=>array('body')),false);
feedbackContractCase('multiple invalid fields',array('p8'=>array(),'p19'=>'bad','p42'=>'bad','p67'=>str_repeat('я',4001)),false);
feedbackContractCase('missing native textarea',array(),false,array_slice($baseParams,0,3));
feedbackContractCase('inactive native page',array(),false,null,false);
feedbackContractCase('existing error',array(),false,null,true,array('already'=>'Existing error'));
$duplicateParams=array(
    feedbackContractParam(1,'title','Заголовок'),
    $baseParams[1],feedbackContractParam(20,'phone','Второй телефон'),
    feedbackContractParam(5,'text','Организация'),$baseParams[0],
    $baseParams[2],feedbackContractParam(43,'email','Вторая почта'),
    $baseParams[3],feedbackContractParam(68,'textarea','Второй комментарий'),
    feedbackContractParam(9,'text','ИНН'),feedbackContractParam(99,'checkbox','Опция')
);
feedbackContractCase('native duplicate field selection',array('p20'=>'bad','p5'=>'other','p43'=>'bad','p68'=>'other'),true,$duplicateParams);
$lastName=$duplicateParams;
$lastName[]=feedbackContractParam(10,'text','Фамилия');
feedbackContractCase('last matching name wins',array('p10'=>' Фамилия '),true,$lastName);
feedbackContractCase('reordered native fields',array(),true,array_reverse($baseParams));
$allAttribution=array('gclid'=>'test-g','yclid'=>'test-y','utm_term'=>'электрика','utm_content'=>'banner','utm_campaign'=>'winter','utm_medium'=>'cpc','utm_source'=>'test','foreign'=>array('ignored'));
feedbackContractCase('whitelisted UTM order',array('nwd_attribution'=>feedbackContractJson($allAttribution)));
feedbackContractCase('empty attribution',array('nwd_attribution'=>'{}'));
feedbackContractCase('empty list attribution baseline',array('nwd_attribution'=>'[]'));
feedbackContractCase('unknown nested attribution ignored',array('nwd_attribution'=>'{"unknown":{"x":1}}'));
feedbackContractCase('empty attribution value omitted',array('nwd_attribution'=>'{"utm_source":"","gclid":"a"}'));
feedbackContractCase('null attribute value ignored',array('nwd_attribution'=>'{"utm_source":null}'));
feedbackContractCase('attribution invalid JSON',array('nwd_attribution'=>'{'),false);
feedbackContractCase('attribution scalar JSON',array('nwd_attribution'=>'"x"'),false);
feedbackContractCase('attribution native array',array('nwd_attribution'=>array()),false);
feedbackContractCase('attribution value numeric',array('nwd_attribution'=>'{"utm_source":12}'),false);
feedbackContractCase('attribution value array',array('nwd_attribution'=>'{"gclid":["x"]}'),false);
feedbackContractCase('attribution value control',array('nwd_attribution'=>'{"utm_source":"x\u000Ay"}'),false);
feedbackContractCase('attribution value 256',array('nwd_attribution'=>feedbackContractJson(array('utm_source'=>str_repeat('я',256)))));
feedbackContractCase('attribution value 257',array('nwd_attribution'=>feedbackContractJson(array('utm_source'=>str_repeat('я',257)))),false);
$limit='{"unknown":"'.str_repeat('a',4096-strlen('{"unknown":""}')).'"}';
feedbackContractCase('attribution body 4096',array('nwd_attribution'=>$limit));
feedbackContractCase('attribution body 4097',array('nwd_attribution'=>$limit.' '),false);

feedbackContractCheck(count($cases)===53,'shared scenario inventory');
$matrix=0;
$leadMatrix=0;
$errorsBaseline=feedbackBaselineErrors();
foreach ($services as $mode=>$spec) {
    list($prefix,$path,$theme,$name,$description,$success)=$spec;
    $copyFn=$prefix.'Copy';$fieldsFn=$prefix.'Fields';$validateFn=$prefix.'Validate';$leadFn=$prefix.'Lead';
    $source='https://nwdelectricity.ru/'.$path.'/';
    $copy=nwdFeedbackServiceCopy($registry[$mode]);
    feedbackContractCheck($copy['path']===$path && $copy['errors']['success']===$success,$mode.' canonical page and success text');
    foreach (feedbackBaselineErrors($spec) as $key=>$value) {
        feedbackContractCheck($copy['errors'][$key]===$value,$mode.' error text '.$key);
    }
    foreach ($cases as $case) {
        $label=$mode.' '.$case['label'];
        $aParams=$bParams=$case['params'];$aPost=$bPost=$case['post'];$aErrors=$bErrors=$case['errors'];
        $aFields=feedbackBaselineFields($aParams);
        feedbackContractCheck($fieldsFn($bParams)===$aFields,$label.' selected field IDs and order');
        $expected=feedbackBaselineValidate($spec,$case['active'],$aParams,$aPost,$aErrors);
        feedbackContractCheck(($expected!==null)===$case['expected'],$label.' fixture expectation');
        DB::reset($spec,$case['active']);
        $dispatch=nwdFeedbackResolveService($mode)['validate'];
        $actual=$dispatch($bParams,$bPost,$bErrors);
        feedbackContractCheck($expected===$actual,$label.' return context');
        feedbackContractCheck($aParams===$bParams,$label.' required flags and parameter order');
        feedbackContractCheck($aPost===$bPost,$label.' normalized POST payload');
        feedbackContractCheck($aErrors===$bErrors,$label.' error keys and exact texts');
        $expectedRead=count($aFields)===4?array($theme!==''?'native-theme':'active-path'):array();
        feedbackContractCheck(DB::$routeReads===$expectedRead,$label.' visibility lookup order');
        if ($actual!==null) {
            feedbackContractCheck($actual===array('source'=>$source) && !$bErrors,$label.' canonical source');
        }
        ++$matrix;
    }
    // Explicit, independent assertions for native duplicate fields and UTM order.
    $params=$duplicateParams;$post=$basePost;$post['nwd_attribution']=feedbackContractJson($allAttribution);$errors=array();
    DB::reset($spec,true);$ctx=$validateFn($params,$post,$errors);
    $expectedMessage="Объект: щит № 1\nСтрока 2\n\nРекламный источник:\nutm_source: test\nutm_medium: cpc\nutm_campaign: winter\nutm_content: banner\nutm_term: электрика\nyclid: test-y\ngclid: test-g";
    feedbackContractCheck($ctx===array('source'=>$source) && array_column($params,'id')===array(19,8,42,67)
        && array_column($params,'required')===array(true,false,false,false),$mode.' explicit native contract');
    feedbackContractCheck($post['p67']===$expectedMessage && $post['p19']==='+7 000 000-00-00'
        && $post['p8']==='Тестовый контакт' && $post['p42']==='fixture@example.invalid'
        && $post['extra']==='unchanged',$mode.' explicit trim and attribution payload');

    // The full read-only lead assembler invokes all service adapters in order.
    // Unknown/nonmatching URLs must not get a service label even if a path is similar.
    $row=array('id'=>201,'created'=>1700000000,'url'=>$source,'form'=>'Обратная связь','fields'=>array(
        array('label'=>'Ваше имя','type'=>'text','value'=>'Тестовый контакт'),
        array('label'=>'Телефон','type'=>'phone','value'=>$post['p19']),
        array('label'=>'Почта','type'=>'email','value'=>$post['p42']),
        array('label'=>'Сообщение','type'=>'textarea','value'=>$expectedMessage),
    ));
    $expectedLead=$row;$expectedLead['form']=$name;$expectedLead['fields'][3]['label']=$description;
    $expectedLead['fields'][]=array('label'=>'Услуга','type'=>'text','value'=>$name);
    if ($mode==='tubular-arrester') { $expectedLead['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка'); }
    feedbackContractCheck($leadFn($row)===$expectedLead,$mode.' isolated lead shape');
    foreach (array('https://example.invalid/'.$path.'/',$source.'?test=1',rtrim($source,'/'),'https://www.nwdelectricity.ru/'.$path.'/') as $other) {
        $unrelated=$row;$unrelated['url']=$other;
        feedbackContractCheck($leadFn($unrelated)===$unrelated,$mode.' ignores noncanonical URL');
    }
    // Stage 11.4: verify the exact enrichment contract independently of
    // the new helper, including field order/keys, source encoding, multiple
    // or absent textarea fields and existing service fields.
    $serviceField=array('label'=>'Услуга','type'=>'text','value'=>$name);
    $multiple=$row;
    $multiple['extra']='preserve lead metadata';
    $multiple['fields']=array(2=>$row['fields'][3],5=>$row['fields'][1],
        9=>array('label'=>'Вторая textarea','type'=>'textarea','value'=>"Строка 1\nСтрока 2",'extra'=>'preserve field metadata'),
        11=>$row['fields'][0]);
    $multipleExpected=$multiple;
    $multipleExpected['form']=$name;
    $multipleExpected['fields'][2]['label']=$description;
    $multipleExpected['fields'][9]['label']=$description;
    $multipleExpected['fields'][12]=$serviceField;
    if ($mode==='tubular-arrester') { $multipleExpected['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка'); }

    $encoded=$row;$encoded['url']=str_replace('/','&#47;',$source);
    $encodedExpected=$expectedLead;$encodedExpected['url']=$encoded['url'];

    $noTextarea=$row;$noTextarea['fields']=array_slice($row['fields'],0,3);
    $noTextareaExpected=$noTextarea;$noTextareaExpected['form']=$name;
    $noTextareaExpected['fields'][]=$serviceField;
    if ($mode==='tubular-arrester') { $noTextareaExpected['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка'); }

    $empty=$row;$empty['fields']=array();
    $emptyExpected=$empty;$emptyExpected['form']=$name;
    $emptyExpected['fields'][]=$serviceField;
    if ($mode==='tubular-arrester') { $emptyExpected['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка'); }

    // Preserve the old additive behavior: this helper enriches once per
    // facade call, it does not remove a pre-existing similarly named field.
    $existing=$row;$existing['fields'][]=array('label'=>'Услуга','type'=>'text','value'=>'Existing fixture value');
    $existingExpected=$existing;$existingExpected['form']=$name;
    $existingExpected['fields'][3]['label']=$description;
    $existingExpected['fields'][]=$serviceField;
    if ($mode==='tubular-arrester') { $existingExpected['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка'); }

    $fragment=$row;$fragment['url']=$source.'#test';
    $http=$row;$http['url']=str_replace('https://','http://',$source);
    $query=$row;$query['url']=$source.'?a=1&amp;b=2';

    $leadCases=array(
        array('multiple textarea and sparse keys',$multiple,$multipleExpected),
        array('entity-encoded canonical URL',$encoded,$encodedExpected),
        array('no textarea',$noTextarea,$noTextareaExpected),
        array('empty fields',$empty,$emptyExpected),
        array('existing service field',$existing,$existingExpected),
        array('fragment not canonical',$fragment,$fragment),
        array('HTTP not canonical',$http,$http),
        array('entity-encoded query not canonical',$query,$query)
    );
    $leadReadsBefore=DB::$leadReads;$routeReadsBefore=DB::$routeReads;
    foreach ($leadCases as $leadCase) {
        list($label,$inputLead,$expectedResult)=$leadCase;
        $before=$inputLead;
        feedbackContractCheck($leadFn($inputLead)===$expectedResult
            && nwdFeedbackEnrichServices($inputLead)===$expectedResult && $inputLead===$before,
            $mode.' enrichment '.$label);
        ++$leadMatrix;
    }
    feedbackContractCheck(DB::$leadReads===$leadReadsBefore && DB::$routeReads===$routeReadsBefore,
        $mode.' enrichment performs no DB reads');

    // Preserve HTML-escaped values as read from DIAFAN, not artificial raw form rows.
    DB::$lead=array('id'=>201,'created'=>1700000000,'url'=>$source);
    DB::$fields=$row['fields'];DB::$fields[3]['value']=str_replace("\n","<br>\n",htmlspecialchars($expectedMessage,ENT_QUOTES,'UTF-8'));
    $assembled=nwdFeedbackLead(201,27);
    feedbackContractCheck($assembled===$expectedLead,$mode.' actual lead assembler');
    feedbackContractCheck(DB::$leadReads===array('record','name','fields'),$mode.' read-only projection');
    $expectedHubFields=array();
    foreach ($expectedLead['fields'] as $field) { $expectedHubFields[]=array('label'=>$field['label'],'value'=>$field['value']); }
    $expectedHubFields[]=array('label'=>'Номер заявки на сайте','value'=>'201');
    $payload=nwdHubPayload($assembled,str_repeat('a',32));
    feedbackContractCheck($payload===array(
        'eventId'=>'request-'.str_repeat('a',32),'createdAt'=>'2023-11-14T22:13:20.000Z',
        'name'=>'Тестовый контакт','phone'=>'+7 000 000-00-00','email'=>'fixture@example.invalid',
        'service'=>$name,'message'=>$expectedMessage,'pageUrl'=>$source,'form'=>$name,'fields'=>$expectedHubFields
    ),$mode.' outbox JSON shape');
    feedbackContractCheck(json_decode(nwdHubEncode($payload),true)=== $payload,$mode.' outbox JSON serialization');
}

feedbackContractCheck($leadMatrix===336,'complete enrichment comparison matrix');
echo 'FEEDBACK_LEAD_ENRICHMENT_OK='.$leadMatrix."\n";

// Stage 11.2: directly verify the extracted field helper. Error texts come
// from the caller, partial mutations match the old contract, and attribution
// and route lookups are outside this helper even when fields are valid.
DB::reset($services['rcd'],true);
$messages=array('emptyPhone'=>'fixture-empty','phone'=>'fixture-phone','email'=>'fixture-email','failure'=>'fixture-failure');
$params=$baseParams;$fields=nwdFeedbackServiceFields($params);
$post=array_replace($basePost,array('p8'=>array('bad'),'p19'=>'   ','p42'=>'bad','p67'=>'  Объект  ','nwd_attribution'=>'{'));
$errors=array();
feedbackContractCheck(!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$messages)
    && $errors===array('p8'=>'fixture-failure','p19'=>'fixture-empty','p42'=>'fixture-email')
    && $post['p8']===array('bad') && $post['p19']==='   ' && $post['p42']==='bad'
    && $post['p67']==='Объект' && $post['nwd_attribution']==='{'
    && array_column($params,'required')===array(false,true,false,false)
    && $params===array_values($fields),'shared helper preserves caller errors and partial mutations');
$params=$baseParams;$fields=nwdFeedbackServiceFields($params);
$post=$basePost+array('nwd_attribution'=>'{');$errors=array();
feedbackContractCheck(nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$messages)
    && !$errors && $post['p8']==='Тестовый контакт' && $post['p19']==='+7 000 000-00-00'
    && $post['nwd_attribution']==='{' && $post['p67']==="Объект: щит № 1\nСтрока 2",
    'shared helper does not interpret attribution');
$params=$baseParams;$fields=nwdFeedbackServiceFields($params);
$post=$basePost;$errors=array('already'=>'Existing error');
feedbackContractCheck(!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$messages)
    && $errors===array('already'=>'Existing error') && $post['p8']==='Тестовый контакт'
    && DB::$routeReads===array() && DB::$leadReads===array(),'shared helper preserves existing errors and performs no reads');
echo 'FEEDBACK_NATIVE_FIELDS_OK=3'."\n";

// Stage 11.3: the attribution helper is independent of route and field
// selection. Its input is already normalized by the service adapter.
// Compare the whole POST to detect partial append, raw metadata changes
// or writing to a field other than the caller's selected message.
DB::reset($services['rcd'],true);
$attributionPost=array('p67'=>'Не изменять','p88'=>'Объект','extra'=>'unchanged');
$attributionFailure='fixture-attribution-error';
$attributionLimit='{"unknown":"'.str_repeat('a',4096-strlen('{"unknown":""}')).'"}';
$attributionHead="\n\nРекламный источник:\n";
$attributionOrdered=feedbackContractJson(array('gclid'=>'0','yclid'=>'test-y','utm_term'=>'электрика',
    'utm_content'=>'banner','utm_campaign'=>'winter','utm_medium'=>'cpc','utm_source'=>'  test  ',
    'foreign'=>array('ignored')));
$attributionFixtures=array(
    array('absent',array(),true,''),
    array('null body',array('nwd_attribution'=>null),true,''),
    array('empty object',array('nwd_attribution'=>'{}'),true,''),
    array('empty list',array('nwd_attribution'=>'[]'),true,''),
    array('unknown nested value ignored',array('nwd_attribution'=>'{"other":{"x":[1]}}'),true,''),
    array('empty and null values omitted',array('nwd_attribution'=>'{"utm_source":"","yclid":null}'),true,''),
    array('fixed order and original value',array('nwd_attribution'=>$attributionOrdered),true,
        $attributionHead."utm_source:   test  \nutm_medium: cpc\nutm_campaign: winter\nutm_content: banner\nutm_term: электрика\nyclid: test-y\ngclid: 0"),
    array('256 characters',array('nwd_attribution'=>feedbackContractJson(array('gclid'=>str_repeat('я',256)))),true,
        $attributionHead.'gclid: '.str_repeat('я',256)),
    array('4096 bytes',array('nwd_attribution'=>$attributionLimit),true,''),
    array('native array rejected',array('nwd_attribution'=>array()),false,''),
    array('JSON scalar rejected',array('nwd_attribution'=>'"x"'),false,''),
    array('invalid JSON',array('nwd_attribution'=>'{'),false,''),
    array('invalid UTF-8',array('nwd_attribution'=>'{"utm_source":"'."\xC3\x28".'"}'),false,''),
    array('control character',array('nwd_attribution'=>'{"utm_source":"x\u000Ay"}'),false,''),
    array('numeric attribute',array('nwd_attribution'=>'{"utm_source":12}'),false,''),
    array('invalid later attribute leaves message unchanged',array('nwd_attribution'=>'{"utm_source":"valid","gclid":[]}'),false,''),
    array('257 characters',array('nwd_attribution'=>feedbackContractJson(array('gclid'=>str_repeat('я',257)))),false,''),
    array('4097 bytes',array('nwd_attribution'=>$attributionLimit.' '),false,'')
);
foreach ($attributionFixtures as $case) {
    list($label,$input,$accepted,$suffix)=$case;
    $post=array_replace($attributionPost,$input);$expected=$post;$errors=array();
    if ($accepted) { $expected['p88'].=$suffix; }
    $result=nwdFeedbackAppendServiceAttribution($post,$errors,'p88',$attributionFailure);
    feedbackContractCheck($result===$accepted && $post===$expected
        && $errors===($accepted?array():array(0=>$attributionFailure)), 'attribution helper '.$label);
}
feedbackContractCheck(count($attributionFixtures)===18 && strlen($attributionLimit)===4096
    && DB::$routeReads===array() && DB::$leadReads===array(),'attribution helper inventory and no reads');
echo 'FEEDBACK_ATTRIBUTION_OK='.count($attributionFixtures)."\n";

// Other modes are not interchangeable with specialized service validation.
$aboutServices=array('laboratory'=>'Электроизмерительная лаборатория','maintenance'=>'Техническое обслуживание электроустановок',
    'responsible'=>'Аутсорсинг ответственного за электрохозяйство','mounting'=>'Электромонтажные работы','complex'=>'Комплексное сопровождение');
feedbackContractCheck(nwdAboutServices()===$aboutServices,'about approved service options');
foreach ($aboutServices as $key=>$name) {
    $params=$baseParams;$post=array('nwd_about_service'=>$key,'p19'=>'+7 000 000-00-00','p67'=>'Объект');
    feedbackContractCheck(nwdAboutAppendService($params,$post,27)===true
        && $post['p67']==='Интересующая услуга: '.$name."\n\nОбъект"
        && array_column($params,'required')===array(false,true,false,false),'about service '.$key);
}
$params=$baseParams;$post=array('p19'=>'+7 000 000-00-00','p67'=>'Объект');$before=$post;
feedbackContractCheck(nwdAboutAppendService($params,$post,27)===true && $post===$before && $params===$baseParams,'ordinary form untouched');
$post['nwd_about_service']='';$params=$baseParams;
feedbackContractCheck(nwdAboutAppendService($params,$post,27)===true && $post['p67']==='Объект','about no selected service');
foreach (array(array('nwd_about_service'=>'unknown'),array('nwd_about_service'=>array('laboratory')),array('nwd_about_service'=>'laboratory','nwd_service'=>'rcd'),
    array('nwd_about_service'=>'laboratory','nwd_document_request'=>'1')) as $bad) {
    $params=$baseParams;$post=$bad+array('p19'=>'+7 000 000-00-00','p67'=>'Объект');$before=$post;
    feedbackContractCheck(nwdAboutAppendService($params,$post,27)===false && $post===$before && $params===$baseParams,'about incompatible mode');
}
$params=$baseParams;$post=array('nwd_about_service'=>'laboratory','p19'=>'+7 000 000-00-00');
feedbackContractCheck(nwdAboutAppendService($params,$post,28)===false,'about native form 27 only');
feedbackContractCheck(nwdAboutFields($duplicateParams)===array(),'about strict and different field mapping');
// Document requests need three fields, not the four-field service contract.
$docFields=nwdDocumentRequestFields($baseParams);
feedbackContractCheck(array_keys($docFields)===array('name','phone','email'),'document required contact fields');
$params=$baseParams;$post=array('p19'=>'+7 000 000-00-00','p8'=>'','p42'=>'','nwd_document_article'=>'12','nwd_document_index'=>'1');$errors=array();
feedbackContractCheck(nwdDocumentRequestValidate($params,$post,$errors)===null
    && array_keys($errors)===array('p8','p42'),'document name and email required');
$docSource=nwdDocumentRequestSource('/articles/test-contract/',2,'Образец документа');
$docUrl='https://nwdelectricity.ru/articles/test-contract/#nwd-document-2';
feedbackContractCheck(nwdDocumentRequestContext($docSource)===array('index'=>2,'title'=>'Образец документа','url'=>$docUrl),'document source context');
feedbackContractCheck(nwdDocumentRequestContext('https://example.invalid/articles/test-contract/#nwd-document=2&title=test')===null,'foreign document rejected');
DB::reset($services['rcd'],true);
DB::$lead=array('id'=>201,'created'=>1700000000,'url'=>$docSource);
DB::$fields=array(array('label'=>'Ваше имя','type'=>'text','value'=>'Тест'));
$doc=nwdFeedbackLead(201,27);
feedbackContractCheck($doc['form']==='Запрос документа' && $doc['url']===$docUrl
    && $doc['fields']===array(DB::$fields[0],array('label'=>'Документ','type'=>'text','value'=>'Образец документа')),'document lead not relabelled as service');
DB::$lead['url']='https://nwdelectricity.ru/o-nas/';
$ordinary=nwdFeedbackLead(201,27);
feedbackContractCheck($ordinary['form']==='Обратная связь' && $ordinary['fields']===DB::$fields,'ordinary lead not relabelled as service');
$referer=getenv('HTTP_REFERER');
try {
    putenv('HTTP_REFERER=https://www.nwdelectricity.ru/o-nas/?utm_source=test#fragment');
    feedbackContractCheck(nwdFeedbackSource()==='https://nwdelectricity.ru/o-nas/','ordinary source strips query fragment');
    putenv('HTTP_REFERER=https://example.invalid/form');
    feedbackContractCheck(nwdFeedbackSource()==='https://nwdelectricity.ru/','ordinary foreign source fallback');
} finally { putenv($referer===false?'HTTP_REFERER':'HTTP_REFERER='.$referer); }

// Exercise the real action before any persistence. The isolated fixture
// has no postman, user session, CRM adapter or writable DB. Ordinary modes
// stop inside the native required-field check, before entering a transaction.
class Action {
    public $result=array();
    public $site_id=27;
    public $model;
    public $diafan;
    public $requiredChecks=0;
    public function result() { return !empty($this->result['errors']); }
    public function check_site_id() {}
    public function empty_required_field($value) {
        ++$this->requiredChecks;
        $this->result['errors'][0]='fixture native required check';
    }
}
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/feedback.action.php';
function feedbackContractAction(array $post,array $params,$siteId=27) {
    $_POST=$post;
    $action=new Feedback_action();
    $action->site_id=$siteId;
    $action->model=new class($params) {
        private $params;
        public function __construct(array $params) { $this->params=$params; }
        public function get_params($value) { return $this->params; }
    };
    $action->diafan=new class {
        public $_captcha;
        public function __construct() {
            $this->_captcha=new class {
                public function configmodules(...$args) { return false; }
            };
        }
        public function filter($value,$type,$key) { return $value[$key]; }
    };
    $action->add();
    return $action;
}

$routingCases=0;
foreach ($services as $mode=>$spec) {
    $post=array_replace($basePost,array('nwd_service'=>$mode,'p19'=>''));
    DB::reset($spec,true);
    $expectedParams=$baseParams;$expectedPost=$post;$expectedErrors=array();
    feedbackBaselineValidate($spec,true,$expectedParams,$expectedPost,$expectedErrors);
    $action=feedbackContractAction($post,$baseParams);
    feedbackContractCheck($action->result===array('errors'=>$expectedErrors)
        && $_POST===$expectedPost && $action->requiredChecks===0
        && count(DB::$routeReads)===1,'action dispatch and reference mutations '.$mode);
    ++$routingCases;
    DB::reset($spec,false);
    $expectedParams=$baseParams;$expectedPost=$post;$expectedErrors=array();
    feedbackBaselineValidate($spec,false,$expectedParams,$expectedPost,$expectedErrors);
    $action=feedbackContractAction($post,$baseParams);
    feedbackContractCheck($action->result===array('errors'=>$expectedErrors)
        && $_POST===$expectedPost && $action->requiredChecks===0
        && count(DB::$routeReads)===1,'action inactive route '.$mode);
    ++$routingCases;
    DB::reset($spec,true);
    $action=feedbackContractAction($post,$baseParams,28);
    feedbackContractCheck($action->result===array('errors'=>array(0=>feedbackBaselineErrors($spec)['failure']))
        && $_POST===$post && $action->requiredChecks===0 && DB::$routeReads===array(),'action wrong form '.$mode);
    ++$routingCases;
    DB::reset($spec,true);
    $conflict=$post+array('nwd_about_service'=>'laboratory');
    $action=feedbackContractAction($conflict,$baseParams);
    feedbackContractCheck($action->result===array('errors'=>array(0=>'Проверьте телефон и выбранное направление или обновите страницу.'))
        && $_POST===$conflict && $action->requiredChecks===0 && DB::$routeReads===array(),'action about conflict '.$mode);
    ++$routingCases;
}
foreach ($invalidModes as $mode) {
    // Null must still be treated like an absent mode by isset in the action.
    DB::reset($services['phase-neutral'],true);
    $post=array_replace($basePost,array('nwd_service'=>$mode));
    $action=feedbackContractAction($post,$baseParams);
    $expected=$mode===null?'fixture native required check':$errorsBaseline['failure'];
    feedbackContractCheck($action->result===array('errors'=>array(0=>$expected))
        && $_POST===$post && $action->requiredChecks===($mode===null?1:0)
        && DB::$routeReads===array(),'action strict rejection '.var_export($mode,true));
    ++$routingCases;
}
DB::reset($services['rcd'],true);
$action=feedbackContractAction($basePost,$baseParams);
feedbackContractCheck($action->result===array('errors'=>array(0=>'fixture native required check'))
    && $action->requiredChecks===1 && $_POST===$basePost && DB::$routeReads===array(),'action ordinary mode');
++$routingCases;
$action=feedbackContractAction($basePost+array('nwd_document_request'=>'0','nwd_service'=>'rcd'),$baseParams);
feedbackContractCheck($action->result===array('errors'=>array(0=>'Неверная форма запроса документа.'))
    && $action->requiredChecks===0 && DB::$routeReads===array(),'action document mode rejection precedes service routing');
++$routingCases;
feedbackContractCheck($routingCases===183,'complete action routing inventory');
echo 'FEEDBACK_SERVICE_ROUTING_OK='.$routingCases."\n";

// The new optional field is validated independently and preserved in the native message.
$registration=$services['registration-etl'];
$tasks=nwdRegistrationEtlCopy()['tasks'];
feedbackContractCheck(count($tasks)===6 && count(array_unique($tasks))===6,'registration task inventory');
foreach ($tasks as $task) {
    DB::reset($registration,true);
    $p=$baseParams;$post=$basePost+array('nwd_registration_task'=>$task);$errors=array();
    $result=nwdRegistrationEtlValidate($p,$post,$errors);
    feedbackContractCheck($result!==null && !$errors && strpos($post['p67'],'Ваша задача: '.$task."\n")===0,'registration task retained');
}
foreach (array('unknown',array('Первичная регистрация ЭТЛ'),1) as $invalidTask) {
    DB::reset($registration,true);
    $p=$baseParams;$post=$basePost+array('nwd_registration_task'=>$invalidTask);$errors=array();
    feedbackContractCheck(nwdRegistrationEtlValidate($p,$post,$errors)===null && isset($errors['nwd_registration_task']),'registration invalid task rejected');
}
// The repair choice is optional, strictly enumerated and stored in the native message.
$repair=$services['cable-repair'];
$repairTasks=nwdCableRepairCopy()['tasks'];
feedbackContractCheck(count($repairTasks)===7 && count(array_unique($repairTasks))===7,'cable repair task inventory');
foreach ($repairTasks as $task) {
    DB::reset($repair,true);
    $p=$baseParams;$post=$basePost+array('nwd_cable_repair_task'=>$task);$errors=array();
    $result=nwdCableRepairValidate($p,$post,$errors);
    feedbackContractCheck($result!==null && !$errors && strpos($post['p67'],'Вид работ: '.$task."\n")===0,'cable repair task retained');
}
foreach (array('unknown',array('Аварийный ремонт кабельной линии'),1) as $invalidTask) {
    DB::reset($repair,true);
    $p=$baseParams;$post=$basePost+array('nwd_cable_repair_task'=>$invalidTask);$errors=array();
    feedbackContractCheck(nwdCableRepairValidate($p,$post,$errors)===null && isset($errors['nwd_cable_repair_task']),'cable repair invalid task rejected');
}
// The RU dropdown choices are optional and preserved with the native message.
$ru=$services['phasing-ru'];
$ruCopy=nwdPhasingRuCopy();
feedbackContractCheck(count($ruCopy['equipment'])===8 && count($ruCopy['voltages'])===5,'RU choice inventory');
foreach (array('nwd_ru_equipment'=>'equipment','nwd_ru_voltage'=>'voltages') as $field=>$key) {
    foreach ($ruCopy[$key] as $choice) {
        DB::reset($ru,true);
        $p=$baseParams;$post=$basePost+array($field=>$choice);$errors=array();
        feedbackContractCheck(nwdPhasingRuValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],$choice."\n")!==false,'RU choice retained');
    }
    foreach (array('unknown',array('invalid'),1) as $invalid) {
        DB::reset($ru,true);
        $p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdPhasingRuValidate($p,$post,$errors)===null && isset($errors[$field]),'RU invalid choice rejected');
    }
}
// Optional occupational safety task is retained in the native message.
$os=$services['occupational-safety'];
$osCopy=nwdOccupationalSafetyCopy();
feedbackContractCheck(count($osCopy['tasks'])===7,'occupational safety task inventory');
foreach ($osCopy['tasks'] as $choice) {
    DB::reset($os,true);
    $p=$baseParams;$post=$basePost+array('nwd_os_task'=>$choice);$errors=array();
    feedbackContractCheck(nwdOccupationalSafetyValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],'Ваша задача: '.$choice."\n")!==false,'occupational safety task retained');
}
foreach (array('unknown',array('invalid'),1) as $invalid) {
    DB::reset($os,true);
    $p=$baseParams;$post=$basePost+array('nwd_os_task'=>$invalid);$errors=array();
    feedbackContractCheck(nwdOccupationalSafetyValidate($p,$post,$errors)===null && isset($errors['nwd_os_task']),'occupational safety invalid task rejected');
}
// Optional address must survive the native four-field contract and reject malformed input.
$gl=$services['grounding-loop'];
DB::reset($gl,true);
$p=$baseParams;$post=$basePost+array('nwd_grounding_address'=>'Москва, ул. Тестовая, 1');$errors=array();
feedbackContractCheck(nwdGroundingLoopValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Адрес объекта: Москва, ул. Тестовая, 1\n")===0,'grounding loop address retained');
foreach (array(array('bad'),str_repeat('а',251),"Москва\nАдрес",42) as $invalid) {
    DB::reset($gl,true);$p=$baseParams;$post=$basePost+array('nwd_grounding_address'=>$invalid);$errors=array();
    feedbackContractCheck(nwdGroundingLoopValidate($p,$post,$errors)===null && isset($errors['nwd_grounding_address']),'grounding loop invalid address rejected');
}
DB::reset($gl,true);$p=$baseParams;$post=$basePost;$post['p67']=str_repeat('а',4000);$post['nwd_grounding_address']='Москва';$errors=array();
feedbackContractCheck(nwdGroundingLoopValidate($p,$post,$errors)===null && isset($errors['p67']),'grounding loop combined message limit');
// Optional address must survive the native four-field contract and reject malformed input.
$tsv=$services['touch-step-voltage'];
DB::reset($tsv,true);
$p=$baseParams;$post=$basePost+array('nwd_touch_step_address'=>'Москва, ул. Тестовая, 1');$errors=array();
feedbackContractCheck(nwdTouchStepVoltageValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Адрес объекта: Москва, ул. Тестовая, 1\n")===0,'touch and step voltage address retained');
foreach (array(array('bad'),str_repeat('а',251),"Москва\nАдрес",42) as $invalid) {
    DB::reset($tsv,true);$p=$baseParams;$post=$basePost+array('nwd_touch_step_address'=>$invalid);$errors=array();
    feedbackContractCheck(nwdTouchStepVoltageValidate($p,$post,$errors)===null && isset($errors['nwd_touch_step_address']),'touch and step voltage invalid address rejected');
}
DB::reset($tsv,true);$p=$baseParams;$post=$basePost;$post['p67']=str_repeat('а',4000);$post['nwd_touch_step_address']='Москва';$errors=array();
feedbackContractCheck(nwdTouchStepVoltageValidate($p,$post,$errors)===null && isset($errors['p67']),'touch and step voltage combined message limit');
$bpi=$services['paper-insulated-cable'];
DB::reset($bpi,true);
$p=$baseParams;$post=$basePost+array('nwd_bpi_mark'=>'АСБ 3×120','nwd_bpi_voltage'=>'10 кВ','nwd_bpi_purpose'=>'Испытания после ремонта');$errors=array();
feedbackContractCheck(nwdPaperInsulatedCableValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 030\nМарка кабеля: АСБ 3×120\nНоминальное напряжение: 10 кВ\nЦель испытаний: Испытания после ремонта\n")===0,'BPI optional details retained');
foreach (array('nwd_bpi_mark'=>array(array('bad'),str_repeat('а',121),"АСБ\n10",42),'nwd_bpi_voltage'=>array('12 кВ',array('bad')),'nwd_bpi_purpose'=>array('bad',array('bad'))) as $field=>$invalids) {
    foreach ($invalids as $invalid) {
        DB::reset($bpi,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdPaperInsulatedCableValidate($p,$post,$errors)===null && isset($errors[$field]),'BPI invalid detail rejected');
    }
}
DB::reset($bpi,true);$p=$baseParams;$post=$basePost+array('nwd_bpi_mark'=>'');$errors=array();
feedbackContractCheck(nwdPaperInsulatedCableValidate($p,$post,$errors)!==null && strpos($post['p67'],"Номер услуги: 030\n")===0,'BPI empty optional data accepted');
DB::reset($bpi,true);$p=$baseParams;$post=$basePost;$post['p67']=str_repeat('а',4000);$post['nwd_bpi_mark']='АСБ';$errors=array();
feedbackContractCheck(nwdPaperInsulatedCableValidate($p,$post,$errors)===null && isset($errors['p67']),'BPI combined message limit');
$xlpe=$services['xlpe-cable'];
DB::reset($xlpe,true);
$p=$baseParams;$post=$basePost+array('nwd_xlpe_mark'=>'АПвПу 1×240/25','nwd_xlpe_voltage'=>'10 кВ','nwd_xlpe_purpose'=>'Испытания после ремонта');$errors=array();
feedbackContractCheck(nwdXlpeCableValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 031\nМарка кабеля: АПвПу 1×240/25\nНоминальное напряжение: 10 кВ\nВид испытаний: Испытания после ремонта\n")===0,'XLPE optional details retained');
foreach (array('nwd_xlpe_mark'=>array(array('bad'),str_repeat('а',121),"АСБ\n10",42),'nwd_xlpe_voltage'=>array('12 кВ',array('bad')),'nwd_xlpe_purpose'=>array('bad',array('bad'))) as $field=>$invalids) {
    foreach ($invalids as $invalid) {
        DB::reset($xlpe,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdXlpeCableValidate($p,$post,$errors)===null && isset($errors[$field]),'XLPE invalid detail rejected');
    }
}
DB::reset($xlpe,true);$p=$baseParams;$post=$basePost+array('nwd_xlpe_mark'=>'');$errors=array();
feedbackContractCheck(nwdXlpeCableValidate($p,$post,$errors)!==null && strpos($post['p67'],"Номер услуги: 031\n")===0,'XLPE empty optional data accepted');
DB::reset($xlpe,true);$p=$baseParams;$post=$basePost;$post['p67']=str_repeat('а',4000);$post['nwd_xlpe_mark']='АСБ';$errors=array();
feedbackContractCheck(nwdXlpeCableValidate($p,$post,$errors)===null && isset($errors['p67']),'XLPE combined message limit');
feedbackContractCheck($matrix===2226,'complete comparison matrix');
$hv=$services['mobile-hv-lab'];
DB::reset($hv,true);
$p=$baseParams;$post=$basePost+array('nwd_hv_location'=>'Москва','nwd_hv_voltage'=>'10 кВ','nwd_hv_object'=>'Трансформаторная подстанция');$errors=array();
feedbackContractCheck(nwdMobileHvLabValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 032\nМестонахождение объекта: Москва\nНоминальное напряжение: 10 кВ\nТип объекта: Трансформаторная подстанция\n")===0,'HV optional details retained');
foreach (array('nwd_hv_location'=>array(array('bad'),str_repeat('а',251),"Москва\nадрес"),'nwd_hv_voltage'=>array('12 кВ',array('bad')),'nwd_hv_object'=>array('bad',array('bad'))) as $field=>$invalids) {
    foreach ($invalids as $invalid) {
        DB::reset($hv,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdMobileHvLabValidate($p,$post,$errors)===null && isset($errors[$field]),'HV invalid detail rejected');
    }
}

$hvtest=$services['hv-testing'];DB::reset($hvtest,true);
$p=$baseParams;$post=$basePost+array('nwd_hvtest_equipment'=>'Трансформаторная подстанция','nwd_hvtest_voltage'=>'10 кВ','nwd_hvtest_purpose'=>'Ввод в эксплуатацию');$errors=array();
feedbackContractCheck(nwdHvTestingValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 033\nТип оборудования: Трансформаторная подстанция\nНоминальное напряжение: 10 кВ\nЦель испытаний: Ввод в эксплуатацию\n")===0,'HV testing optional details retained');
foreach (array('nwd_hvtest_equipment','nwd_hvtest_voltage','nwd_hvtest_purpose') as $field) {
    foreach (array('invalid',array('bad'),str_repeat('а',251)) as $invalid) {
        DB::reset($hvtest,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdHvTestingValidate($p,$post,$errors)===null && isset($errors[$field]),'HV testing invalid detail rejected');
    }
}

$ptr=$services['power-transformer'];DB::reset($ptr,true);
$p=$baseParams;$post=$basePost+array('nwd_ptr_type'=>'Масляный','nwd_ptr_power'=>'1000 кВА','nwd_ptr_voltage'=>'10/0,4 кВ');$errors=array();
feedbackContractCheck(nwdPowerTransformerValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 034\nТип трансформатора: Масляный\nМощность трансформатора: 1000 кВА\nНоминальное напряжение: 10/0,4 кВ\n")===0,'Transformer optional details retained');
foreach (array('nwd_ptr_type','nwd_ptr_power','nwd_ptr_voltage') as $field) {
    foreach (array('invalid',array('bad'),str_repeat('а',251)) as $invalid) {
        DB::reset($ptr,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdPowerTransformerValidate($p,$post,$errors)===null && isset($errors[$field]),'Transformer invalid detail rejected');
    }
}


$it=$services['instrument-transformer'];DB::reset($it,true);
$p=$baseParams;$post=$basePost+array('nwd_it_equipment'=>'Трансформаторы тока','nwd_it_voltage'=>'10 кВ','nwd_it_quantity'=>'12');$errors=array();
feedbackContractCheck(nwdInstrumentTransformerValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 035\nТип оборудования: Трансформаторы тока\nКласс напряжения: 10 кВ\nКоличество трансформаторов: 12\n")===0,'Instrument transformer optional details retained');
foreach (array('nwd_it_equipment','nwd_it_voltage','nwd_it_quantity') as $field) {
    $invalids=array('invalid',array('bad'),str_repeat('а',251));
    if ($field==='nwd_it_quantity') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3')); }
    foreach ($invalids as $invalid) {
        DB::reset($it,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdInstrumentTransformerValidate($p,$post,$errors)===null && isset($errors[$field]),'Instrument transformer invalid detail rejected');
    }
}


$hvf=$services['hv-fuse'];DB::reset($hvf,true);
$p=$baseParams;$post=$basePost+array('nwd_hvf_equipment'=>'ПКТ','nwd_hvf_voltage'=>'10 кВ','nwd_hvf_quantity'=>'12','nwd_hvf_scope'=>'Испытания предохранителей');$errors=array();
feedbackContractCheck(nwdHvFuseValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 036\nТип предохранителей: ПКТ\nКласс напряжения: 10 кВ\nКоличество предохранителей: 12\nСостав работ: Испытания предохранителей\n")===0,'HV fuse optional details retained');
foreach (array('nwd_hvf_equipment','nwd_hvf_voltage','nwd_hvf_quantity','nwd_hvf_scope') as $field) {
    $invalids=array(array('bad'),str_repeat('а',251),"test\nvalue");
    if ($field!=='nwd_hvf_equipment') { $invalids[]='invalid'; }
    if ($field==='nwd_hvf_quantity') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3')); }
    foreach ($invalids as $invalid) {
        DB::reset($hvf,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdHvFuseValidate($p,$post,$errors)===null && isset($errors[$field]),'HV fuse invalid detail rejected');
    }
}


$ocb=$services['oil-breaker'];DB::reset($ocb,true);
$p=$baseParams;$post=$basePost+array('nwd_ocb_model'=>'ВМП-10','nwd_ocb_drive'=>'Пружинный','nwd_ocb_voltage'=>'10 кВ','nwd_ocb_quantity'=>'12','nwd_ocb_reason'=>'Плановые испытания');$errors=array();
feedbackContractCheck(nwdOilBreakerValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 037\nМодель выключателя: ВМП-10\nТип привода: Пружинный\nКласс напряжения: 10 кВ\nКоличество выключателей: 12\nОснование для проведения испытаний: Плановые испытания\n")===0,'Oil breaker optional details retained');
foreach (array('nwd_ocb_model','nwd_ocb_drive','nwd_ocb_voltage','nwd_ocb_quantity','nwd_ocb_reason') as $field) {
    $invalids=array(array('bad'),str_repeat('а',251),"test\nvalue");
    if ($field!=='nwd_ocb_model') { $invalids[]='invalid'; }
    if ($field==='nwd_ocb_quantity') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3')); }
    foreach ($invalids as $invalid) {
        DB::reset($ocb,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdOilBreakerValidate($p,$post,$errors)===null && isset($errors[$field]),'Oil breaker invalid detail rejected');
    }
}


$cap=$services['capacitor-testing'];DB::reset($cap,true);
$p=$baseParams;$post=$basePost+array('nwd_cap_equipment'=>'Автоматическая конденсаторная установка','nwd_cap_voltage'=>'0,4 кВ','nwd_cap_power'=>'300,5','nwd_cap_quantity'=>'2','nwd_cap_stages'=>'8');$errors=array();
feedbackContractCheck(nwdCapacitorTestingValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 038\nТип оборудования: Автоматическая конденсаторная установка\nНоминальное напряжение: 0,4 кВ\nМощность установки, квар: 300,5\nКоличество установок или конденсаторов: 2\nКоличество ступеней: 8\n")===0,'Capacitor testing optional details retained');
foreach (array('nwd_cap_equipment','nwd_cap_voltage','nwd_cap_power','nwd_cap_quantity','nwd_cap_stages') as $field) {
    $invalids=array(array('bad'),str_repeat('а',251),"test\nvalue",'invalid');
    if ($field==='nwd_cap_quantity' || $field==='nwd_cap_stages') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3')); }
    if ($field==='nwd_cap_power') { $invalids=array_merge($invalids,array('0','-1','0,0','1e3','1,2.3','1234567890')); }
    foreach ($invalids as $invalid) {
        DB::reset($cap,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdCapacitorTestingValidate($p,$post,$errors)===null && isset($errors[$field]),'Capacitor testing invalid detail rejected');
    }
}
foreach (array('0,4','300.25','300') as $power) {
    DB::reset($cap,true);$p=$baseParams;$post=$basePost+array('nwd_cap_power'=>$power);$errors=array();
    feedbackContractCheck(nwdCapacitorTestingValidate($p,$post,$errors)!==null && !$errors,'Capacitor testing accepts positive decimal power');
}


$ta=$services['tubular-arrester'];DB::reset($ta,true);
$p=$baseParams;$post=$basePost+array('nwd_ta_equipment'=>'РТФ','nwd_ta_voltage'=>'10 кВ','nwd_ta_quantity'=>'6','nwd_ta_location'=>'Воздушная линия электропередачи','nwd_ta_region'=>'Московская область');$errors=array();
feedbackContractCheck(nwdTubularArresterValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 039\nТип разрядников: РТФ\nКласс напряжения: 10 кВ\nКоличество разрядников: 6\nМесто установки: Воздушная линия электропередачи\nРегион расположения объекта: Московская область\n")===0,'Tubular arrester optional details retained');
foreach (array('nwd_ta_equipment','nwd_ta_voltage','nwd_ta_quantity','nwd_ta_location','nwd_ta_region') as $field) {
    $invalids=array(array('bad'),str_repeat('а',251),"test\nvalue");
    if (in_array($field,array('nwd_ta_equipment','nwd_ta_location'),true)) { $invalids[]='invalid'; }
    if ($field==='nwd_ta_quantity') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3','invalid')); }
    foreach ($invalids as $invalid) {
        DB::reset($ta,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdTubularArresterValidate($p,$post,$errors)===null && isset($errors[$field]),'Tubular arrester invalid detail rejected');
    }
}


$pq=$services['power-quality'];DB::reset($pq,true);
$p=$baseParams;$post=$basePost+array('nwd_pq_object'=>'Производственное предприятие','nwd_pq_problem'=>'Скачки напряжения','nwd_pq_duration'=>'24 часа');$errors=array();
feedbackContractCheck(nwdPowerQualityValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 040\nТип объекта: Производственное предприятие\nНаблюдаемая проблема: Скачки напряжения\nПродолжительность мониторинга: 24 часа\n")===0,'Power quality monitoring details retained');
foreach (array('nwd_pq_object','nwd_pq_problem','nwd_pq_duration') as $field) {
    foreach (array(array('bad'),str_repeat('а',251),"test\nvalue",'invalid') as $invalid) {
        DB::reset($pq,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdPowerQualityValidate($p,$post,$errors)===null && isset($errors[$field]),'Power quality invalid option rejected');
    }
}
DB::reset($pq,true);$p=$baseParams;$post=$basePost+array('nwd_pq_object'=>'','nwd_pq_problem'=>'','nwd_pq_duration'=>'');$errors=array();
feedbackContractCheck(nwdPowerQualityValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 040\n")===0,'Optional empty details retain service number');

$sks=$services['sks-testing'];DB::reset($sks,true);
$p=$baseParams;$post=$basePost+array('nwd_sks_type'=>'Витая пара Cat 6','nwd_sks_count'=>'240','nwd_sks_goal'=>'Сдача объекта заказчику');$errors=array();
feedbackContractCheck(nwdSksTestingValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 042\nТип кабельной системы: Витая пара Cat 6\nКоличество линий: 240\nЦель проверки: Сдача объекта заказчику\n")===0,'SKS optional details retained');
foreach (array('nwd_sks_type','nwd_sks_count','nwd_sks_goal') as $field) {
    $invalids=array(array('bad'),str_repeat('а',251),"test\nvalue",'invalid');
    if ($field==='nwd_sks_count') { $invalids=array_merge($invalids,array('0','-1','1.5','1000000','1e3')); }
    foreach ($invalids as $invalid) {
        DB::reset($sks,true);$p=$baseParams;$post=$basePost+array($field=>$invalid);$errors=array();
        feedbackContractCheck(nwdSksTestingValidate($p,$post,$errors)===null && isset($errors[$field]),'SKS invalid detail rejected');
    }
}
DB::reset($sks,true);$p=$baseParams;$post=$basePost+array('nwd_sks_type'=>'','nwd_sks_count'=>'','nwd_sks_goal'=>'');$errors=array();
feedbackContractCheck(nwdSksTestingValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],"Номер услуги: 042\n")===0,'SKS optional empty details retain service number');

// The technical page's referral belongs to the existing cable testing lead,
 // not a new independent service or a new form contract.
DB::reset($services['cables'],true);$p=$baseParams;$post=$basePost;
$post['nwd_attribution']=json_encode(array('utm_source'=>'fixture-ad','nwd_related_service'=>'041','nwd_cta_position'=>'hero'));
$errors=array();
feedbackContractCheck(nwdCablesValidate($p,$post,$errors)!==null && !$errors
    && strpos($post['p67'],'utm_source: fixture-ad')!==false
    && strpos($post['p67'],'Основная услуга: 007')!==false
    && strpos($post['p67'],'Исходная услуга: 041')!==false
    && strpos($post['p67'],'Позиция перехода: hero')!==false,
    'Cable lead retains advertising source and technical referral');
DB::reset($services['rcd'],true);$p=$baseParams;$post=$basePost;
$post['nwd_attribution']=json_encode(array('nwd_related_service'=>'041','nwd_cta_position'=>'hero'));$errors=array();
feedbackContractCheck(nwdRcdValidate($p,$post,$errors)!==null && !$errors && strpos($post['p67'],'Исходная услуга: 041')===false,
    'Technical referral cannot annotate unrelated service');
echo 'FEEDBACK_CONTRACT_SERVICES='.count($services)."\n";
echo 'FEEDBACK_CONTRACT_CASES_PER_SERVICE='.count($cases)."\n";
echo 'FEEDBACK_CONTRACT_MATRIX='.$matrix."\n";
echo 'FEEDBACK_CONTRACT_OK='.$checks."\n";
