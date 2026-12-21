<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';
require_once __DIR__.'/service-attribution.php';

function nwdPowerToolsCopy() {
    static $copy;
    if (!$copy) { $copy=require ABSOLUTE_PATH.'custom/energo/themes/power_tools_content.php'; }
    return $copy;
}

function nwdPowerToolsFields(array $params) {
    return nwdFeedbackServiceFields($params);
}

/** Restricts this mode to the four existing native fields. No global form configuration changes. */
function nwdPowerToolsValidate(array &$params, array &$post, array &$errors) {
    $copy=nwdPowerToolsCopy();$fields=nwdPowerToolsFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    $lang=(int)_LANG;
    $page=DB::query_fetch_array("SELECT s.id FROM {site} s JOIN {rewrite} r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' WHERE r.rewrite='%s' AND s.theme='power_tools.php' AND s.trash='0' AND s.act$lang='1' LIMIT 1",$copy['path']);
    if (!$page) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!nwdFeedbackValidateServiceFields($fields,$params,$post,$errors,$copy['errors'])) { return null; }
    if (!nwdFeedbackAppendServiceAttribution($post,$errors,'p'.$fields['textarea']['id'],$copy['errors']['failure'])) { return null; }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}

function nwdPowerToolsLead(array $lead) {
    if (html_entity_decode($lead['url'],ENT_QUOTES,'UTF-8')!=='https://nwdelectricity.ru/services/ispytanie-elektroinstrumenta/') { return $lead; }
    $lead['form']='Испытание переносного электроинструмента';
    foreach ($lead['fields'] as &$field) { if ($field['type']==='textarea') { $field['label']='Перечень электроинструмента'; } }
    unset($field);
    $lead['fields'][]=array('label'=>'Услуга','type'=>'text','value'=>'Испытание переносного электроинструмента');
    return $lead;
}
