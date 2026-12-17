<?php
/**
 * Compile the legacy embedded CMS snippets without ever executing them.
 * Ordinary php -l on developer.php sees only the encoded string literals.
 */
$source = file_get_contents(__DIR__ . '/../includes/developer.php');
$start = strpos($source, 'static private function register_backtrace(');
$end = strpos($source, 'static public function backtrace_prepare_string(', $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('Unexpected developer payload location.');
}
$section = substr($source, $start, $end - $start);
preg_match_all("~^\\s*([0-5]) => '([A-Za-z0-9+/=]+)',~m", $section, $matches, PREG_SET_ORDER);
if (count($matches) !== 6) {
    throw new RuntimeException('Unexpected developer payload count.');
}
$checked = 0;
foreach ($matches as $i => $match) {
    if ((int) $match[1] !== $i) {
        throw new RuntimeException('Unexpected developer payload order.');
    }
    $raw = base64_decode(str_rot13($match[2]), true);
    if ($raw === false) {
        throw new RuntimeException('Invalid encoded developer payload.');
    }
    if ($i === 4) {
        // This entry is the eval-string prefix, not a standalone PHP snippet.
        if ($raw !== "eval('") {
            throw new RuntimeException('Unexpected developer wrapper.');
        }
        continue;
    }
    $code = '';
    for ($j = 0; $j < strlen($raw); $j++) {
        $code .= chr(ord($raw[$j]) + 31);
    }
    if (substr($code, 0, 12) === 'function sgi' && substr($code, -3) !== '}}}') {
        $code .= '}}';
    }

    // The CMS uses a single-quoted PHP literal before the inner eval.
    // Reproduce only string-literal escaping, not execution.
    $code = strtr($code, array("\\\\" => "\\", "\\'" => "'"));
    $file = tempnam(sys_get_temp_dir(), 'nwd-dev-lint-');
    if ($file === false) {
        throw new RuntimeException('Unable to allocate temporary lint file.');
    }
    try {
        if (file_put_contents($file, "<?php\n" . $code . "\n") === false) {
            throw new RuntimeException('Unable to write temporary lint file.');
        }
        $output = array();
        $status = 1;
        exec(escapeshellarg(PHP_BINARY) . ' -n -d short_open_tag=1 -l ' . escapeshellarg($file) . ' 2>&1', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Embedded developer PHP syntax failed for payload ' . $i);
        }
        $checked++;
    } finally {
        unlink($file);
    }
}
if ($checked !== 5) {
    throw new RuntimeException('Incomplete developer payload lint.');
}
echo "DEVELOPER_RUNTIME_SYNTAX_OK=" . $checked . PHP_EOL;
