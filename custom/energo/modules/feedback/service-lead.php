<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

// Keep exact canonical URL matching. Decode the stored HTML entities only
// for comparison, never rewrite the source URL or normalize other routes.
function nwdFeedbackServiceLeadMatches(array $lead, $source) {
    return html_entity_decode($lead['url'],ENT_QUOTES,'UTF-8')===$source;
}

// The facade checks its source first, then supplies its own approved title
// and message label. Preserve all original fields, order, and values.
function nwdFeedbackEnrichServiceLead(array $lead, $serviceName, $messageLabel) {
    $lead['form']=$serviceName;
    foreach ($lead['fields'] as &$field) { if ($field['type']==='textarea') { $field['label']=$messageLabel; } }
    unset($field);
    $lead['fields'][]=array('label'=>'Услуга','type'=>'text','value'=>$serviceName);
    return $lead;
}
