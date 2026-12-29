<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdPowerQualityCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/power_quality_content.php'; }
    return $copy;
}
function nwdPowerQualityFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdPowerQualityValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdPowerQualityCopy();$fields=nwdPowerQualityFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_pq_object'=>array('Тип объекта',$copy['objectTypes']),'nwd_pq_problem'=>array('Наблюдаемая проблема',$copy['problems']),'nwd_pq_duration'=>array('Продолжительность мониторинга',$copy['durations'])) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($value!=='' && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_pq_object',$post) || array_key_exists('nwd_pq_problem',$post) || array_key_exists('nwd_pq_duration',$post)) {
        array_unshift($extra,'Номер услуги: 040');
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
function nwdPowerQualityLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdPowerQualityCopy()['requestTitle'],'Комментарий');
}
