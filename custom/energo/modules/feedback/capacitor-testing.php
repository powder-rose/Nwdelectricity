<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdCapacitorTestingCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/capacitor_testing_content.php'; }
    return $copy;
}
function nwdCapacitorTestingFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdCapacitorTestingValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdCapacitorTestingCopy();$fields=nwdCapacitorTestingFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_cap_equipment'=>array('Тип оборудования',$copy['equipment']),'nwd_cap_voltage'=>array('Номинальное напряжение',$copy['voltages']),'nwd_cap_power'=>array('Мощность установки, квар',null),'nwd_cap_quantity'=>array('Количество установок или конденсаторов',null),'nwd_cap_stages'=>array('Количество ступеней',null)) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if (in_array($field,array('nwd_cap_quantity','nwd_cap_stages'),true) && $value!=='' && !preg_match('/^[1-9][0-9]{0,5}$/D',$value)) {
            $errors[$field]='Укажите целое количество от 1 до 999999.';return null;
        }
        if ($field==='nwd_cap_power' && $value!=='' && (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:[,.][0-9]{1,6})?$/D',$value) || (float)str_replace(',','.',$value)<=0)) {
            $errors[$field]='Укажите положительную мощность в квар.';return null;
        }
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_cap_equipment',$post) || array_key_exists('nwd_cap_power',$post) || array_key_exists('nwd_cap_quantity',$post) || array_key_exists('nwd_cap_voltage',$post) || array_key_exists('nwd_cap_stages',$post)) {
        array_unshift($extra,'Номер услуги: 038');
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
function nwdCapacitorTestingLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-kondensatorov/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdCapacitorTestingCopy()['requestTitle'],'Комментарий');
}
