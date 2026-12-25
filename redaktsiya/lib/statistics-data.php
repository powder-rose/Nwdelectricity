<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

function panelStatsRange($period, array $query, DateTimeImmutable $today) {
    $days = is_scalar($period) && in_array((string)$period, array('1', '7', '30', '90'), true)
        ? (int)$period : 30;
    $dates = array();
    foreach (array('from', 'to') as $key) {
        $value = $query[$key] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return array($days, $today);
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
        if (!$date || $date->format('Y-m-d') !== $value || $date < $today->modify('-89 days') || $date > $today) {
            return array($days, $today);
        }
        $dates[] = $date;
    }
    if ($dates[0] > $dates[1]) {
        return array($days, $today);
    }
    return array(1 + $dates[0]->diff($dates[1])->days, $dates[1]);
}

function panelStatsDomainTotals(array $rows) {
    $totals = array();
    foreach ($rows as $row) {
        $key = $row['source'];
        $totals[$key] = ($totals[$key] ?? 0) + (int)$row['amount'];
    }
    arsort($totals, SORT_NUMERIC);
    $result = array();
    foreach ($totals as $key => $total) {
        $result[] = array('source'=>$key, 'total'=>$total);
    }
    return $result;
}

// Only aggregate files outside the public directory are read. No remote calls in the page request.
function panelStatsDirectory() {
    $dir = defined('NWD_STATISTICS_DIR') ? NWD_STATISTICS_DIR : getenv('NWD_STATISTICS_DIR');
    if (!$dir && getenv('HOME')) {
        $dir = getenv('HOME').'/.nwd-production';
    }
    if (!$dir || !is_dir($dir)) {
        return null;
    }
    $root = realpath($dir);
    $web = realpath(dirname(__DIR__, 2));
    if (!$root || !$web || strpos($root.DIRECTORY_SEPARATOR, $web.DIRECTORY_SEPARATOR) === 0
        || is_link($root.'/statistics') || is_link($root.'/indexnow')) {
        return null;
    }
    return $root;
}

function panelStatsRead($path, $limit) {
    if (!is_file($path) || !is_readable($path) || is_link($path)) {
        return null;
    }
    $raw = file_get_contents($path, false, null, 0, $limit + 1);
    if ($raw === false || strlen($raw) > $limit) {
        return null;
    }
    $value = json_decode($raw, true, 12);
    return is_array($value) ? $value : null;
}

function panelStatsIndexNow($root) {
    $path = $root.'/indexnow/cron.log';
    $runs = array();
    if (is_file($path) && is_readable($path) && !is_link($path)) {
        $file = fopen($path, 'rb');
        if ($file) {
            if (filesize($path) > 65536) {
                fseek($file, -65536, SEEK_END);
                fgets($file);
            }
            foreach (explode("\n", (string)stream_get_contents($file, 65536)) as $line) {
                $runs[] = json_decode($line, true, 6);
            }
            fclose($file);
        }
    }
    $runs[] = panelStatsRead($root.'/indexnow/last-run.json', 8192);
    $safe = array();
    foreach ($runs as $row) {
        if (!is_array($row) || !empty($row['preview']) || !is_string($row['utc'] ?? null)
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $row['utc'])
            || !is_int($row['changes'] ?? null) || !is_int($row['pages'] ?? null)) {
            continue;
        }
        $safe[$row['utc']] = array($row['utc'], $row['pages'], $row['changes'],
            (int)($row['submitted'] ?? 0), (int)($row['http'] ?? 0));
    }
    krsort($safe);
    return array_slice(array_values($safe), 0, 100);
}

function panelStatsPayload(array $report, DateTimeImmutable $today) {
    $rows = array();
    $first = $report['first']['first_view'] ?? null;
    foreach ($report['daily'] as $row) {
        $missing = !$row['views'] && (!$first || $first >= $row['date']->modify('+1 day')->getTimestamp());
        $rows[] = array($row['date']->format('Y-m-d'), $missing ? null : $row['visits'],
            $missing ? null : $row['views'], $missing ? null : $row['articles'], $row['leads']);
    }
    $entries = array();
    foreach ($report['sourceDays'] as $row) {
        $entries[] = array((int)$row['slot'], (string)$row['source'], (int)$row['amount']);
    }
    $data = array('today'=>$today->format('Y-m-d'), 'min'=>$today->modify('-89 days')->format('Y-m-d'),
        'rows'=>$rows, 'entries'=>$entries, 'metrika'=>null, 'indexNow'=>array(), 'index'=>array());
    try {
        $root = panelStatsDirectory();
        if ($root) {
            $data['indexNow'] = panelStatsIndexNow($root);
            $data['metrika'] = panelStatsMetrika($root, array_column($rows, 0));
            $data['index'] = panelStatsIndex($root);
        }
    } catch (Throwable $e) {
        error_log('NWD statistics: optional report unavailable');
    }
    return $data;
}

function panelStatsMetrika($root, array $dates) {
    $cache = panelStatsRead($root.'/statistics/metrika.json', 4194304);
    if (!$cache || ($cache['counter'] ?? 0) !== 114341229 || !is_int($cache['at'] ?? null)
        || $cache['at'] < time() - 86400 || $cache['at'] > time() + 300) {
        return null;
    }
    $result = array();
    foreach ($dates as $date) {
        $day = $cache['days'][$date] ?? null;
        if (!is_array($day) || !is_array($day['sources'] ?? null)) {
            return null;
        }
        $sources = array();
        foreach ($day['sources'] as $row) {
            if (!is_array($row) || count($row) !== 4 || !is_string($row[0] ?? null) || !is_string($row[1] ?? null)
                || !is_int($row[2] ?? null) || !is_int($row[3] ?? null) || $row[2] < 0 || $row[3] < 0) {
                return null;
            }
            $sources[] = array(substr($row[0], 0, 40), substr($row[1], 0, 160), $row[2], $row[3]);
        }
        $clean = $day['clean'] ?? null;
        if (!is_array($clean) || !is_int($clean[0] ?? null) || !is_int($clean[1] ?? null)
            || $clean[0] < 0 || $clean[1] < 0 || $clean[0] > array_sum(array_column($sources, 2))
            || $clean[1] > array_sum(array_column($sources, 3))) {
            $clean = null;
        }
        $result[] = array('sources'=>$sources, 'clean'=>$clean ? array($clean[0], $clean[1]) : null);
    }
    return array('at'=>$cache['at'], 'days'=>$result);
}

function panelStatsIndex($root) {
    $cache = panelStatsRead($root.'/statistics/index.json', 2097152);
    if (!$cache || ($cache['host'] ?? '') !== 'nwdelectricity.ru' || !is_array($cache['pages'] ?? null)) {
        return array();
    }
    $pages = array();
    foreach ($cache['pages'] as $row) {
        if (!is_array($row) || !is_string($row['path'] ?? null)
            || !preg_match('~^/[\pL\pN_./-]*$~uD', $row['path']) || strpos($row['path'], '//') !== false
            || !is_string($row['date'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row['date'])) {
            continue;
        }
        $page = array('path'=>$row['path'], 'date'=>$row['date']);
        foreach (array('name','google','ya','bing') as $field) {
            $page[$field] = is_string($row[$field] ?? null) ? substr($row[$field], 0, 300) : '';
        }
        $pages[] = $page;
    }
    return $pages;
}
