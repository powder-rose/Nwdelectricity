<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';
require_once __DIR__.'/service-lead.php';

function nwdCablesCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/cables_content.php'; }
    return $copy;
}

function nwdCablesFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdCablesValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdCablesCopy();$fields=nwdCablesFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    require_once ABSOLUTE_PATH.'custom/energo/themes/laboratory_links.php';
    $active=nwdLaboratoryActivePaths(array('/'.$copy['path'].'/'));
    if (empty($active['/'.$copy['path'].'/'])) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    // Related-service attribution is accepted only for the native form of 007.
    // Append canonical, server-owned values so existing lead delivery keeps the
    // topic even when the visitor edits or replaces the suggested comment.
    $attribution=json_decode($post['nwd_attribution'] ?? '{}',true);
    if (($attribution['nwd_related_service'] ?? '')==='041') {
        $position=$attribution['nwd_cta_position'] ?? 'unknown';
        if (!is_string($position) || !in_array($position,array('hero','content','faq','unknown'),true)) { $position='unknown'; }
        $post['p'.$fields['textarea']['id']].="\n\nТема обращения: current_distribution\nОсновная услуга: 007 — Испытания силовых кабельных линий\nИсходная услуга: 041 — Измерение распределения тока по одножильным кабелям\nИсходная страница: https://nwdelectricity.ru/services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam/\nСтраница заявки: https://nwdelectricity.ru/services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem/\nПозиция перехода: ".$position;
    }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdCablesLead(array $lead) {
    if (!nwdFeedbackServiceLeadMatches($lead,'https://nwdelectricity.ru/services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem/')) { return $lead; }
    return nwdFeedbackEnrichServiceLead($lead,'Испытания силовых кабельных линий','Объект и данные о кабеле');
}
