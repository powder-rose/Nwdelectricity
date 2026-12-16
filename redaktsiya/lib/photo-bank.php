<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// Called only after the editor session and (for POST) CSRF checks in api.php.
function panelPhotoRequest($suffix, $payload = null, $limit = 2097152) {
    $token = defined('PHOTO_BANK_TOKEN') ? PHOTO_BANK_TOKEN : getenv('PHOTO_BANK_TOKEN');
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token) || !function_exists('curl_init')) {
        panelFail('Доступ к фотобанку не настроен.', 503);
    }
    $curl = curl_init('https://boykov-services.ru/api/photo-exchange'.$suffix);
    $response = '';
    curl_setopt_array($curl, array(
        CURLOPT_HTTPHEADER => array('Authorization: Bearer '.$token, 'Content-Type: application/json'),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => $payload === null ? 15 : 90,
        CURLOPT_WRITEFUNCTION => function ($handle, $part) use (&$response, $limit) {
            if (strlen($response) + strlen($part) > $limit) { return 0; }
            $response .= $part;
            return strlen($part);
        },
    ));
    if ($payload !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, panelJson($payload)); }
    $ok = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if ($code === 404 || $code === 409) { panelFail('Фотобанк изменился. Откройте подбор заново.', 409); }
    if (!$ok || $code !== 200) { panelFail('Фотобанк временно недоступен.', 502); }
    return $response;
}

function panelPhotoStore($id, $bytes) {
    if (!hash_equals($id, hash('sha256', $bytes)) || substr($bytes, 0, 4) !== 'RIFF' ||
        substr($bytes, 8, 4) !== 'WEBP' || strlen($bytes) > 327680) {
        panelFail('Ошибка проверки фотографии.', 502);
    }
    $size = @getimagesizefromstring($bytes);
    if (!$size || $size['mime'] !== 'image/webp' || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > 4096) {
        panelFail('Некорректный формат фотографии.', 502);
    }
    return $size;
}

function panelPhotoBank($method, $id, $input) {
    header('Cache-Control: private, no-store');
    if ($method === 'GET' && $id === '') {
        $data = json_decode(panelPhotoRequest(''), true);
        if (!is_array($data['items'] ?? null)) { panelFail('Некорректный каталог.', 502); }
        return $data;
    }
    if ($method === 'POST' && $id === 'select') {
        if (($input['confirmText'] ?? null) !== true) { panelFail('Подтвердите подбор.'); }
        $data = json_decode(panelPhotoRequest('/select', array(
            'confirmText'=>true, 'photos'=>$input['photos'] ?? null, 'sections'=>$input['sections'] ?? null
        )), true);
        if (!is_array($data['pairs'] ?? null)) { panelFail('Подбор временно недоступен.', 502); }
        return $data;
    }
    if (!in_array($method, array('GET','POST'), true) || !is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id)) {
        panelFail('Фотография не найдена.', 404);
    }
    $bytes = panelPhotoRequest('/'.$id, null, 327680);
    $size = panelPhotoStore($id, $bytes);
    if ($method === 'GET') {
        header('Content-Type: image/webp');
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }
    // A published article must outlive removal from the upstream bank.
    $local = substr($id, 0, 32);
    $table = panelTable('panel_image');
    panelQuery("INSERT INTO $table (id,mime,width,height,bytes) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id",
        array($local,'image/webp',$size[0],$size[1],$bytes));
    $row = panelRow("SELECT bytes FROM $table WHERE id=?",array($local));
    if (!$row || !hash_equals($id, hash('sha256',$row['bytes']))) { panelFail('Конфликт идентификаторов фото.',409); }
    return array('url'=>'/redaktsiya/image.php?id='.$local);
}
