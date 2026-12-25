<?php
// Install alongside its private output file, outside the document root.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function nwdMetrikaReport($token, $from, $to, $clean) {
    $query = array(
        'ids'=>114341229, 'date1'=>$from, 'date2'=>$to, 'lang'=>'ru',
        'accuracy'=>'full', 'limit'=>100000, 'include_undefined'=>'true',
        'metrics'=>'ym:s:visits,ym:s:pageviews', 'attribution'=>'lastsign',
        'dimensions'=>'ym:s:date',
    );
    if ($clean) {
        $query['filters'] = "ym:s:isRobot=='No'";
    } else {
        $query['dimensions'] .= ',ym:s:<attribution>TrafficSource,ym:s:<attribution>SourceEngine';
    }
    $handle = curl_init('https://api-metrika.yandex.net/stat/v1/data?'.http_build_query($query));
    curl_setopt_array($handle, array(
        CURLOPT_HTTPHEADER=>array('Authorization: OAuth '.$token),
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>60,
    ));
    $raw = curl_exec($handle);
    $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    if ($status !== 200 || !is_string($raw)) {
        throw new RuntimeException('Request failed', (int)$status);
    }
    $data = json_decode($raw, true, 24, JSON_THROW_ON_ERROR);
    if (!is_array($data['data'] ?? null) || !empty($data['sampled']) || !empty($data['total_rows_rounded'])
        || count($data['data']) !== ($data['total_rows'] ?? null)) {
        throw new RuntimeException('Partial report');
    }
    return $data;
}

function nwdMetrikaAggregate(array $days, array $response, $clean) {
    $total = array(0, 0);
    foreach ($response['data'] as $row) {
        $dimensions = $row['dimensions'] ?? array();
        $date = $dimensions[0]['name'] ?? '';
        $visits = $row['metrics'][0] ?? null;
        $views = $row['metrics'][1] ?? null;
        if (!isset($days[$date]) || !is_numeric($visits) || !is_numeric($views) || $visits < 0 || $views < 0) {
            throw new RuntimeException('Invalid report row');
        }
        $total[0] += (int)$visits;
        $total[1] += (int)$views;
        if ($clean) {
            $days[$date]['clean'] = array((int)$visits, (int)$views);
            continue;
        }
        $kind = (string)($dimensions[1]['id'] ?? 'unknown');
        $name = (string)($dimensions[2]['name'] ?? '');
        // Avoid persisting paths, queries, addresses and campaign values.
        if (!in_array($kind, array('organic','referral','social','recommend','recommendation','messenger'), true)
            || !preg_match('~^[\pL\pN ._()⁄+-]{1,100}$~uD', $name)) {
            $name = '';
        }
        $days[$date]['sources'][] = array($kind, $name, (int)$visits, (int)$views);
    }
    if ($total[0] !== (int)($response['totals'][0] ?? -1) || $total[1] !== (int)($response['totals'][1] ?? -1)) {
        throw new RuntimeException('Inconsistent totals');
    }
    return $days;
}

function nwdMetrikaSync() {
    $token = getenv('NWD_METRIKA_TOKEN');
    $root = getenv('NWD_STATISTICS_DIR');
    if (!$root && getenv('HOME')) {
        $root = getenv('HOME').'/.nwd-production';
    }
    if (!$root || !is_dir($root) || !$token || preg_match('/\s/', $token)) {
        throw new RuntimeException('Missing settings');
    }
    umask(0077);
    $dir = realpath($root).'/statistics';
    if (is_link($dir) || (!is_dir($dir) && !mkdir($dir, 0700))) {
        throw new RuntimeException('Storage unavailable');
    }
    $lock = fopen($dir.'/sync.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Sync busy');
    }
    $tmp = null;
    try {
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));
        $days = array();
        for ($n = 89; $n >= 0; --$n) {
            $days[$now->modify('-'.$n.' days')->format('Y-m-d')] = array('sources'=>array(), 'clean'=>array(0,0));
        }
        $from = array_key_first($days);
        $to = array_key_last($days);
        foreach (array(false, true) as $clean) {
            $days = nwdMetrikaAggregate($days, nwdMetrikaReport($token, $from, $to, $clean), $clean);
        }
        $payload = json_encode(array('counter'=>114341229, 'at'=>$now->getTimestamp(), 'days'=>$days),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $tmp = tempnam($dir, 'snapshot-');
        if (!$tmp || strlen($payload) > 4194304 || file_put_contents($tmp, $payload) !== strlen($payload)
            || !rename($tmp, $dir.'/metrika.json')) {
            throw new RuntimeException('Cannot write snapshot');
        }
    } finally {
        if ($tmp && is_file($tmp)) {
            unlink($tmp);
        }
        fclose($lock);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        nwdMetrikaSync();
        echo "NWD_METRIKA_OK\n";
    } catch (Throwable $e) {
        fwrite(STDERR, 'NWD_METRIKA_FAILED code='.(int)$e->getCode()."\n");
        exit(1);
    }
}
