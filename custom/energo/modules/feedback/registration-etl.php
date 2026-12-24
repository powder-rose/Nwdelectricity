<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdRegistrationEtlCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/registration_etl_content.php'; }
    return $copy;
}

function nwdRegistrationEtlFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdRegistrationEtlValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdRegistrationEtlCopy();$fields=nwdRegistrationEtlFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    // The optional task uses the existing native textarea and survives delivery/retry.
    $task=$post['nwd_registration_task'] ?? '';
    if (!is_string($task) || ($task!=='' && !in_array($task,$copy['tasks'],true))) {
        $errors['nwd_registration_task']='Выберите задачу из списка.';
        return null;
    }
    if ($task!=='') {
        $key='p'.$fields['textarea']['id'];
        $post[$key]='Ваша задача: '.$task.($post[$key]!=='' ? "\n".$post[$key] : '');
    }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdRegistrationEtlLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/registratsiya-elektrolaboratorii/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdRegistrationEtlCopy()['requestTitle'],'Дополнительная информация');
}
