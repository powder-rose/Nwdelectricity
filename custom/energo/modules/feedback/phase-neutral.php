<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdPhaseNeutralCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/phase_neutral_content.php'; }
    return $copy;
}

function nwdPhaseNeutralFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdPhaseNeutralValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdPhaseNeutralCopy();$fields=nwdPhaseNeutralFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    $lang=(int)_LANG;
    $page=DB::query_fetch_array("SELECT s.id FROM {site} s JOIN {rewrite} r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' WHERE r.rewrite='%s' AND s.theme='phase_neutral.php' AND s.trash='0' AND s.act$lang='1' LIMIT 1",$copy['path']);
    if (!$page) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdPhaseNeutralLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/izmerenie-petli-faza-nul/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,'Измерение петли фаза-нуль','Объект и объём работ');
}
