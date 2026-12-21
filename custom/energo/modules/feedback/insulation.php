<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdInsulationCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/insulation_content.php'; }
    return $copy;
}

function nwdInsulationFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdInsulationValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdInsulationCopy();$fields=nwdInsulationFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdInsulationLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/zamer-soprotivleniya-izolyatsii/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,'Измерение сопротивления изоляции','Объект и объём работ');
}
