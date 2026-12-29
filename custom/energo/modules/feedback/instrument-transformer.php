<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';
function nwdInstrumentTransformerCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/instrument_transformer_content.php'; }
    return $copy;
}
function nwdInstrumentTransformerFields(array $params) { return nwdFeedbackServiceFields($params); }
function nwdInstrumentTransformerValidate(array &$params,array &$post,array &$errors) {
    $copy=nwdInstrumentTransformerCopy();$fields=nwdInstrumentTransformerFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    $extra=array();
    foreach (array('nwd_it_equipment'=>array('Тип оборудования',$copy['equipment']),'nwd_it_voltage'=>array('Класс напряжения',$copy['voltages']),'nwd_it_quantity'=>array('Количество трансформаторов',null)) as $field=>$spec) {
        $value=$post[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$value)) {
            $errors[$field]='Проверьте поле «'.$spec[0].'».';return null;
        }
        $value=trim($value);
        if ($field==='nwd_it_quantity' && $value!=='' && !preg_match('/^[1-9][0-9]{0,5}$/D',$value)) {
            $errors[$field]='Укажите целое количество от 1 до 999999.';return null;
        }
        if ($value!=='' && $spec[1]!==null && !in_array($value,$spec[1],true)) {
            $errors[$field]='Выберите допустимый вариант.';return null;
        }
        if ($value!=='') { $extra[]=$spec[0].': '.$value; }
    }
    if (array_key_exists('nwd_it_equipment',$post) || array_key_exists('nwd_it_quantity',$post) || array_key_exists('nwd_it_voltage',$post)) {
        array_unshift($extra,'Номер услуги: 035');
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
function nwdInstrumentTransformerLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdInstrumentTransformerCopy()['requestTitle'],'Комментарий');
}
