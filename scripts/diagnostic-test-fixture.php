<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Test-only helpers; no config, connection, real log or CMS bootstrap.
final class DiagnosticFixture {
    public $root;
    private $previousLog;
    private $log;
    private $checks = 0;
    private $closed = false;
    public const PRIVATE_MARKER = "NWD_SYNTHETIC_PRIVATE_84\r\nAuthorization: synthetic-only\nSELECT private_field";
    public function __construct() {
        $base = rtrim(sys_get_temp_dir(), '/\\');
        $this->root = $base.'/nwd-diag84-'.bin2hex(random_bytes(16));
        if (!mkdir($this->root, 0700)) { throw new RuntimeException('Fixture creation failed'); }
        $this->log = $this->root.'/events.txt';
        $this->previousLog = ini_get('error_log');
        register_shutdown_function(function () { $this->close(); });
        $this->resetLog();
        $this->check(ini_set('error_log', $this->log) !== false, 'disposable log');
    }
    public function check($condition, $label) {
        if (!$condition) { throw new RuntimeException('Diagnostic fixture check failed: '.$label); }
        $this->checks++;
    }
    public function count() { return $this->checks; }
    public function write($relative, $contents) {
        if (!preg_match('~^(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)+$~D', $relative)) {
            throw new LogicException('Invalid fixture path');
        }
        $file = $this->root.'/'.$relative;
        if (!is_dir(dirname($file)) && !mkdir(dirname($file),0700,true)) { throw new RuntimeException('Fixture directory failed'); }
        $out = fopen($file,'xb');
        if (!$out) { throw new RuntimeException('Fixture file creation failed'); }
        try {
            if (fwrite($out,$contents) !== strlen($contents)) { throw new RuntimeException('Fixture write failed'); }
        } finally { fclose($out); }
    }
    public function copy($relative) {
        $source = dirname(__DIR__).'/'.$relative;
        if (!is_file($source) || is_link($source)) { throw new RuntimeException('Missing reviewed fixture source'); }
        $bytes = file_get_contents($source);
        if (!is_string($bytes)) { throw new RuntimeException('Fixture read failed'); }
        $this->write($relative,$bytes);
    }
    public function resetLog() {
        if (file_put_contents($this->log,'') !== 0) { throw new RuntimeException('Fixture log reset failed'); }
    }
    public function events(array $expected, array $private = array()) {
        $raw = file_get_contents($this->log);
        $this->check(is_string($raw),'read disposable log');
        $lines = $raw === '' ? array() : preg_split('/\r?\n/',rtrim($raw,"\r\n"));
        $this->check(count($lines) === count($expected),'exact number of log lines');
        foreach ($lines as $i=>$line) {
            // PHP adds a timestamp; the payload itself must be exactly the bounded object.
            $this->check(preg_match('/^(?:\[[^\r\n]*\] )?NWD_DIAGNOSTIC (\{[^\r\n]*\})$/D',$line,$m) === 1,'structured line only');
            $this->check(json_decode($m[1],true,512,JSON_THROW_ON_ERROR) === $expected[$i],'exact event contract');
        }
        foreach (array_merge(array('NWD_SYNTHETIC_PRIVATE_84','Authorization:', 'private_field','@anonymous'),$private) as $value) {
            $this->check($value !== '' && strpos($raw,$value) === false,'synthetic private data excluded');
        }
    }
    public static function event($component,$operation,$kind='runtime',$status=null,$dbCode=null) {
        return array('v'=>1,'event'=>$status===null?'operation.failure':'http.failure','component'=>$component,
            'operation'=>$operation,'status'=>$status,'kind'=>$kind,'dbCode'=>$dbCode);
    }
    public function close() {
        if ($this->closed) { return; }
        $this->closed = true;
        ini_set('error_log',$this->previousLog === false ? '' : $this->previousLog);
        // Only the fresh randomly named directory owned by this process.
        if (is_dir($this->root) && !is_link($this->root)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root,FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isDir() && !$file->isLink()) { rmdir($file->getPathname()); }
                else { unlink($file->getPathname()); }
            }
            rmdir($this->root);
        }
    }
}
