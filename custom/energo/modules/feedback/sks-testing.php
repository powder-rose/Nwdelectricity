<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdSksTestingCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/sks_testing_content.php'; }
    return $copy;
}
function nwdSksTestingFields(array $params) {
    return nwdFeedbackServiceFields($params);
}
function nwdSksTestingValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdSksTestingCopy();
    $fields=nwdSksTestingFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_sks_type'=>array('Тип кабельной системы',$copy['systemTypes']),'nwd_sks_count'=>array('Количество линий',null),'nwd_sks_goal'=>array('Цель проверки',$copy['goals'])) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';
            return null;
        }
        $value=trim($value);
        if ($value==='') { continue; }
        if ($spec[1]===null ? !preg_match('/^[1-9][0-9]{0,5}$/D',$value) : !in_array($value,$spec[1],true)) {
            $errors[$field]=$spec[1]===null?'Укажите целое число от 1 до 999999.':'Выберите допустимый вариант.';
            return null;
        }
        $extra[]=$spec[0].': '.$value;
    }
    if (array_key_exists('nwd_sks_type',$post) || array_key_exists('nwd_sks_count',$post) || array_key_exists('nwd_sks_goal',$post)) {
        array_unshift($extra,'Номер услуги: 042');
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
function nwdSksTestingLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/testirovanie-sks/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdSksTestingCopy()['requestTitle'],'Комментарий');
}
