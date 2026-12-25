<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdTouchStepVoltageCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/touch_step_voltage_content.php'; }
    return $copy;
}

function nwdTouchStepVoltageFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdTouchStepVoltageValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdTouchStepVoltageCopy();$fields=nwdTouchStepVoltageFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    // Keep the standard four native fields; store the optional address in the native message.
    $address=$post['nwd_touch_step_address'] ?? '';
    $key='p'.$fields['textarea']['id'];
    if (!is_string($address) || !mb_check_encoding($address,'UTF-8') ||
        mb_strlen($address,'UTF-8')>250 || preg_match('/[\x00-\x1f\x7f]/',$address)) {
        $errors['nwd_touch_step_address']='Проверьте адрес объекта (до 250 символов).';
        return null;
    }
    $address=trim($address);
    if ($address!=='') {
        $message='Адрес объекта: '.$address.($post[$key]!=='' ? "\n".$post[$key] : '');
        if (mb_strlen($message,'UTF-8')>4000) {
            $errors[$key]='Сократите описание объекта и задачи.';
            return null;
        }
        $post[$key]=$message;
    }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdTouchStepVoltageLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdTouchStepVoltageCopy()['requestTitle'],'Объект и задача');
}
