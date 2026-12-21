<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

// Specialized service forms only. The caller has already checked the route
// and normalized the native fields. Parse the entire attribution before
// appending anything to the selected message; preserve the raw POST value.
function nwdFeedbackAppendServiceAttribution(array &$post, array &$errors, $messageKey, $failure) {
    $attribution=$post['nwd_attribution'] ?? '{}';
    if (!is_string($attribution) || strlen($attribution)>4096) { $errors[0]=$failure;return false; }
    $values=json_decode($attribution,true);
    if (!is_array($values)) { $errors[0]=$failure;return false; }
    $lines=array();
    foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','yclid','gclid') as $key) {
        if (!isset($values[$key])) { continue; }
        $v=$values[$key];
        if (!is_string($v) || !mb_check_encoding($v,'UTF-8') || mb_strlen($v,'UTF-8')>256 || preg_match('/[\x00-\x1f\x7f]/',$v)) { $errors[0]=$failure;return false; }
        if ($v!=='') { $lines[]=$key.': '.$v; }
    }
    if ($lines) { $post[$messageKey].="\n\nРекламный источник:\n".implode("\n",$lines); }
    return true;
}
