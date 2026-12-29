<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdHvFuseCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/hv_fuse_content.php'; }
    return $copy;
}
function nwdHvFuseFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdHvFuseValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdHvFuseCopy();$fields=nwdHvFuseFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_hvf_equipment'=>array('Тип предохранителей',null),'nwd_hvf_voltage'=>array('Класс напряжения',$copy['voltages']),'nwd_hvf_quantity'=>array('Количество предохранителей',null),'nwd_hvf_scope'=>array('Состав работ',$copy['scopes'])) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($field==='nwd_hvf_quantity' && $value!=='' && !preg_match('/^[1-9][0-9]{0,5}$/D',$value)) {
            $errors[$field]='Укажите целое количество от 1 до 999999.';return null;
        }
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_hvf_equipment',$post) || array_key_exists('nwd_hvf_quantity',$post) || array_key_exists('nwd_hvf_voltage',$post) || array_key_exists('nwd_hvf_scope',$post)) {
        array_unshift($extra,'Номер услуги: 036');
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
function nwdHvFuseLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdHvFuseCopy()['requestTitle'],'Перечень оборудования и комментарий');
}
