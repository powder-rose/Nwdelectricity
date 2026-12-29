<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdOilBreakerCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/oil_breaker_content.php'; }
    return $copy;
}
function nwdOilBreakerFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdOilBreakerValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdOilBreakerCopy();$fields=nwdOilBreakerFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_ocb_model'=>array('Модель выключателя',null),'nwd_ocb_drive'=>array('Тип привода',$copy['drives']),'nwd_ocb_voltage'=>array('Класс напряжения',$copy['voltages']),'nwd_ocb_quantity'=>array('Количество выключателей',null),'nwd_ocb_reason'=>array('Основание для проведения испытаний',$copy['reasons'])) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($field==='nwd_ocb_quantity' && $value!=='' && !preg_match('/^[1-9][0-9]{0,5}$/D',$value)) {
            $errors[$field]='Укажите целое количество от 1 до 999999.';return null;
        }
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_ocb_model',$post) || array_key_exists('nwd_ocb_drive',$post) || array_key_exists('nwd_ocb_quantity',$post) || array_key_exists('nwd_ocb_voltage',$post) || array_key_exists('nwd_ocb_reason',$post)) {
        array_unshift($extra,'Номер услуги: 037');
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
function nwdOilBreakerLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdOilBreakerCopy()['requestTitle'],'Комментарий');
}
