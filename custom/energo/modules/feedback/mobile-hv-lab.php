<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdMobileHvLabCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/mobile_hv_lab_content.php'; }
    return $copy;
}
function nwdMobileHvLabFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdMobileHvLabValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdMobileHvLabCopy();$fields=nwdMobileHvLabFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_hv_location'=>array('Местонахождение объекта',null),'nwd_hv_voltage'=>array('Номинальное напряжение',$copy['voltages']),'nwd_hv_object'=>array('Тип объекта',$copy['objects'])) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_hv_location',$post) || array_key_exists('nwd_hv_voltage',$post) || array_key_exists('nwd_hv_object',$post)) {
        array_unshift($extra,'Номер услуги: 032');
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
function nwdMobileHvLabLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/vysokovoltnaya-laboratoriya-10-kv/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdMobileHvLabCopy()['requestTitle'],'Комментарий');
}
