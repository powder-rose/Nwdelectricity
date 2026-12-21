<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once __DIR__.'/service-fields.php';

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
    // Attribution is bounded, allowlisted and stored in the native message field, not in a URL.
    $attribution=$post['nwd_attribution'] ?? '{}';
    if (!is_string($attribution) || strlen($attribution)>4096) { $errors[0]=$copy['errors']['failure'];return null; }
    $values=json_decode($attribution,true);
    if (!is_array($values)) { $errors[0]=$copy['errors']['failure'];return null; }
    $lines=array();
    foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','yclid','gclid') as $key) {
        if (!isset($values[$key])) { continue; }
        $v=$values[$key];
        if (!is_string($v) || !mb_check_encoding($v,'UTF-8') || mb_strlen($v,'UTF-8')>256 || preg_match('/[\x00-\x1f\x7f]/',$v)) { $errors[0]=$copy['errors']['failure'];return null; }
        if ($v!=='') { $lines[]=$key.': '.$v; }
    }
    if ($lines) { $post['p'.$fields['textarea']['id']].="\n\nРекламный источник:\n".implode("\n",$lines); }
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
