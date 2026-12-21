<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

// Shared native-field contract for specialized service forms only.
// Keep field selection order and the original name-field preference.
function nwdFeedbackServiceFields(array $params) {
    $fields=array();
    foreach ($params as $param) {
        $type=$param['type'];
        if (in_array($type,array('phone','email','textarea'),true) && !isset($fields[$type])) { $fields[$type]=$param; }
        if ($type==='text' && (!isset($fields['name']) || preg_match('/имя|фио|фамил/ui',$param['name']))) { $fields['name']=$param; }
    }
    return $fields;
}

// The service adapter must first select all four fields and verify its
// route. This helper only validates fields and applies the original POST,
// required and error mutations (including on failure). No DB or attribution.
function nwdFeedbackValidateServiceFields(array &$fields, array &$params, array &$post, array &$errors, array $messages) {
    foreach ($fields as $type=>&$param) {
        $key='p'.$param['id'];$value=$post[$key] ?? '';
        $valid=is_string($value) && mb_check_encoding($value,'UTF-8') && !preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value);
        if ($valid) {
            $value=trim($value);
            $valid=mb_strlen($value,'UTF-8')<=($type==='textarea' ? 4000 : ($type==='name' ? 100 : 254));
        }
        if ($type==='phone') {
            $valid=$valid && strlen($value)<=40 && preg_match('/^\+?[0-9 ()\-]+$/D',$value) && strlen(preg_replace('/\D/','',$value))>=10 && strlen(preg_replace('/\D/','',$value))<=15;
        } elseif ($type==='email' && $value!=='') { $valid=$valid && filter_var($value,FILTER_VALIDATE_EMAIL); }
        if (!$valid) { $errors[$key]=$type==='phone' ? ($value==='' ? $messages['emptyPhone'] : $messages['phone']) : ($type==='email' ? $messages['email'] : $messages['failure']); }
        $param['required']=$type==='phone';
        if ($valid) { $post[$key]=$value; }
    }
    unset($param);
    $params=array_values($fields);
    return !$errors;
}
