<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

/** The approved options and native form-27 field mapping are shared by view and action. */
function nwdAboutServices() {
    return array(
        'laboratory' => 'Электроизмерительная лаборатория',
        'maintenance' => 'Техническое обслуживание электроустановок',
        'responsible' => 'Аутсорсинг ответственного за электрохозяйство',
        'mounting' => 'Электромонтажные работы',
        'complex' => 'Комплексное сопровождение',
    );
}

function nwdAboutFields(array $params) {
    $fields = array();
    foreach ($params as $param) {
        $type = $param['type'] ?? '';
        if ($type === 'title') { continue; }
        if (!in_array($type, array('text', 'phone', 'email', 'textarea'), true)
            || isset($fields[$type]) || (int)($param['id'] ?? 0) <= 0) {
            return array();
        }
        $fields[$type] = $param;
    }
    return count($fields) === 4 ? $fields : array();
}

/** Add the requested service to the existing native message field before persistence.
 * No separate database column, HTTP endpoint, mail or CRM integration is introduced.
 */
function nwdAboutAppendService(array &$params, array &$post, $siteId) {
    if (!array_key_exists('nwd_about_service', $post)) { return true; }
    $services = nwdAboutServices();
    $service = $post['nwd_about_service'];
    $fields = nwdAboutFields($params);
    if ((int)$siteId !== 27 || isset($post['nwd_service']) || isset($post['nwd_document_request'])
        || !$fields || !is_string($service) || ($service !== '' && !isset($services[$service]))) {
        return false;
    }
    foreach ($fields as $type => $field) {
        $value = $post['p'.$field['id']] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)
            || mb_strlen($value, 'UTF-8') > ($type === 'textarea' ? 4000 : ($type === 'text' ? 100 : 254))
            || ($type === 'phone' && trim($value) === '')) {
            return false;
        }
    }
    $phone = $post['p'.$fields['phone']['id']] ?? '';
    if (!is_string($phone) || !preg_match('/^\+?[0-9 ()-]+$/D', $phone)
        || strlen($phone) > 40 || strlen(preg_replace('/\D/', '', $phone)) < 10
        || strlen(preg_replace('/\D/', '', $phone)) > 15) {
        return false;
    }
    $key = 'p'.$fields['textarea']['id'];
    $message = $post[$key] ?? '';
    if (!is_string($message) || strlen($message) > 16000) { return false; }
    if ($service !== '') {
        $post[$key] = 'Интересующая услуга: '.$services[$service].($message !== '' ? "\n\n".$message : '');
    }
    // The approved About form requires only the phone; this changes neither
    // stored CMS settings nor the validation of any other feedback mode.
    foreach ($fields as $type => &$field) { $field['required'] = $type === 'phone'; }
    unset($field);
    $params = array_values($fields);
    return true;
}
