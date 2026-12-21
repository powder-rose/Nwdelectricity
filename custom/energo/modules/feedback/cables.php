<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';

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
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdCablesLead(array $lead) {
    if (html_entity_decode($lead['url'],ENT_QUOTES,'UTF-8')!=='https://nwdelectricity.ru/services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem/') { return $lead; }
    $lead['form']='Испытания силовых кабельных линий';
    foreach ($lead['fields'] as &$field) { if ($field['type']==='textarea') { $field['label']='Объект и данные о кабеле'; } }
    unset($field);
    $lead['fields'][]=array('label'=>'Услуга','type'=>'text','value'=>'Испытания силовых кабельных линий');
    return $lead;
}
