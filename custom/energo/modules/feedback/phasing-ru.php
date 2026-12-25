<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdPhasingRuCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/phasing_ru_content.php'; }
    return $copy;
}

function nwdPhasingRuFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdPhasingRuValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdPhasingRuCopy();$fields=nwdPhasingRuFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    // Keep the native four-field contract; validated choices travel in the native message.
    $choices=array();
    foreach (array('nwd_ru_equipment'=>array('equipment','Тип оборудования'),'nwd_ru_voltage'=>array('voltages','Номинальное напряжение')) as $name=>$spec) {
        $value=$post[$name] ?? '';
        if (!is_string($value) || ($value!=='' && !in_array($value,$copy[$spec[0]],true))) {
            $errors[$name]='Выберите значение из списка.';
            return null;
        }
        if ($value!=='') { $choices[]=$spec[1].': '.$value; }
    }
    if ($choices) {
        $key='p'.$fields['textarea']['id'];
        $post[$key]=implode("\n",$choices).($post[$key]!=='' ? "\n".$post[$key] : '');
    }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdPhasingRuLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/proverka-fazirovki-ru-i-ikh-prisoedineniy/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdPhasingRuCopy()['requestTitle'],'Комментарий');
}
