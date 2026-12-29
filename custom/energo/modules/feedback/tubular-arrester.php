<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdTubularArresterCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/tubular_arrester_content.php'; }
    return $copy;
}
function nwdTubularArresterFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdTubularArresterValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdTubularArresterCopy();$fields=nwdTubularArresterFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_ta_equipment'=>array('Тип разрядников',$copy['equipment']),'nwd_ta_voltage'=>array('Класс напряжения',null),'nwd_ta_quantity'=>array('Количество разрядников',null),'nwd_ta_location'=>array('Место установки',$copy['locations']),'nwd_ta_region'=>array('Регион расположения объекта',null)) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($field==='nwd_ta_quantity' && $value!=='' && !preg_match('/^[1-9][0-9]{0,5}$/D',$value)) {
            $errors[$field]='Укажите целое количество от 1 до 999999.';return null;
        }
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_ta_equipment',$post) || array_key_exists('nwd_ta_location',$post) || array_key_exists('nwd_ta_quantity',$post) || array_key_exists('nwd_ta_voltage',$post) || array_key_exists('nwd_ta_region',$post)) {
        array_unshift($extra,'Номер услуги: 039');
    }
    $key='p'.$fields['textarea']['id'];
    if ($extra) {
        $message=implode("\n",$extra).($post[$key]!=='' ? "\n".$post[$key] : '');
        if (mb_strlen($message,'UTF-8')>4000) { $errors[$key]='Сократите комментарий.';return null; }
        $post[$key]=$message;
    }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,$key,$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}
function nwdTubularArresterLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-trubchatykh-razryadnikov/')) { return $lead; }
    $lead=nwdFeedbackEnrichServiceLead($lead,nwdTubularArresterCopy()['requestTitle'],'Техническое задание и комментарий');
    $lead['fields'][]=array('label'=>'Категория обращения','type'=>'text','value'=>'Предварительная техническая оценка');
    return $lead;
}
