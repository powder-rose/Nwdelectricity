<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdCableRepairCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/cable_repair_content.php'; }
    return $copy;
}

function nwdCableRepairFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdCableRepairValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdCableRepairCopy();$fields=nwdCableRepairFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    // The optional task uses the existing native textarea and survives delivery/retry.
    $task=$post['nwd_cable_repair_task'] ?? '';
    if (!is_string($task) || ($task!=='' && !in_array($task,$copy['tasks'],true))) {
        $errors['nwd_cable_repair_task']='Выберите вид работ из списка.';
        return null;
    }
    if ($task!=='') {
        $key='p'.$fields['textarea']['id'];
        $post[$key]='Вид работ: '.$task.($post[$key]!=='' ? "\n".$post[$key] : '');
    }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdCableRepairLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,nwdCableRepairCopy()['requestTitle'],'Адрес и описание повреждения');
}
