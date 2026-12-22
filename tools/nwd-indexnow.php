<?php
declare(strict_types=1);

/**
 * Private CLI IndexNow worker for nwdelectricity.ru (PHP 8.4 on Beget).
 * --preview: read-only, no requests to IndexNow.
 * --install: install runner/key and initialize the historical baseline.
 * No arguments: verify key and submit at most 25 changed URLs.
 * State and key are compatible with the original Python runner.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class NwdIndexNow
{
    const HOST = 'nwdelectricity.ru';
    const ORIGIN = 'https://nwdelectricity.ru';
    const ENDPOINT = 'https://api.indexnow.org/indexnow';
    const RUNNER = 'nwd-indexnow.php';
    const STATE = 'sitemap-state.json';
    const KEY = 'public-key';
    const LIMIT = 25;
    const MAX_BYTES = 4000000;
    private $root;
    private $private;
    private $request;

    public function __construct(string $root, string $private, callable $request)
    {
        $this->root = $root;
        $this->private = $private;
        $this->request = $request;
    }

    /** Fixed HTTPS destinations, no redirects, strict TLS and bounded response. */
    public static function http(string $url, ?array $payload = null): array
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Cannot initialize HTTP transport');
        }
        $body = '';
        $headers = ['User-Agent: NWDE-Sitemap-Notifier/1.0'];
        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json; charset=utf-8';
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = self::json($payload);
        }
        $options[CURLOPT_HTTPHEADER] = $headers;
        try {
            if (!curl_setopt_array($curl, $options) || curl_exec($curl) === false) {
                throw new RuntimeException('IndexNow HTTP transport failed');
            }
            return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
        } finally {
            // PHP 8.4 handles are objects; PHP 7.3 handles are resources.
            if (is_resource($curl)) {
                curl_close($curl);
            }
        }
    }

    private static function json($value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private static function url(string $url): void
    {
        if (strlen($url) > 2048 || strpos($url, self::ORIGIN . '/') !== 0) {
            throw new RuntimeException('Unexpected sitemap host or URL');
        }
        $path = substr($url, strlen(self::ORIGIN));
        $parts = explode('/', $path);
        if (!preg_match('#\A/[A-Za-z0-9_./~\-]*\z#D', $path)
            || strpos($path, '//') !== false
            || in_array('.', $parts, true) || in_array('..', $parts, true)
            || in_array(strtolower($parts[1]), ['admin', 'adm', 'redaktsiya', 'api'], true)) {
            throw new RuntimeException('Unsafe sitemap path');
        }
    }

    private static function modified(string $value): void
    {
        if ($value !== '' && (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})/', $value, $date)
                || !checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
            throw new RuntimeException('Invalid sitemap lastmod');
        }
    }

    public static function parse(string $body): array
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES || stripos($body, '<!DOCTYPE') !== false
            || strpos($body, "\0") !== false) {
            throw new RuntimeException('Invalid sitemap response');
        }
        $doc = new DOMDocument();
        // The worker is a standalone CLI process. Report invalid XML with our
        // own error, without echoing parser warnings or changing global settings.
        $loaded = @$doc->loadXML($body, LIBXML_NONET);
        $ns = 'http://www.sitemaps.org/schemas/sitemap/0.9';
        $root = $doc->documentElement;
        if (!$loaded || $doc->doctype !== null || !$root
            || $root->localName !== 'urlset' || $root->namespaceURI !== $ns) {
            throw new RuntimeException('Expected sitemap urlset');
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('s', $ns);
        $pages = [];
        foreach ($xpath->query('/s:urlset/s:url') as $entry) {
            $locations = $xpath->query('s:loc', $entry);
            $dates = $xpath->query('s:lastmod', $entry);
            if ($locations->length !== 1 || $dates->length > 1) {
                throw new RuntimeException('Invalid sitemap entry');
            }
            $url = trim($locations->item(0)->textContent);
            $modified = $dates->length ? trim($dates->item(0)->textContent) : '';
            self::url($url);
            self::modified($modified);
            if (array_key_exists($url, $pages)) {
                throw new RuntimeException('Duplicate sitemap URL');
            }
            $pages[$url] = $modified;
        }
        if (count($pages) < 10) {
            throw new RuntimeException('Incomplete sitemap');
        }
        return $pages;
    }

    private function path(string $name): string
    {
        $path = $this->private . '/' . $name;
        if (is_link($path)) {
            throw new RuntimeException('Unexpected private symbolic link');
        }
        return $path;
    }

    private static function read(string $path): string
    {
        $value = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($value === false || strlen($value) > self::MAX_BYTES) {
            throw new RuntimeException('Cannot read expected file');
        }
        return $value;
    }

    private function guard(): void
    {
        // Check the nearest existing ancestor before any directory creation.
        $parent = $this->private;
        while (!file_exists($parent) && !is_link($parent)) {
            $parent = dirname($parent);
        }
        $resolved = realpath($parent);
        $root = realpath($this->root);
        if (is_link($this->private) || $resolved === false || $root === false
            || $resolved === $root || strpos($resolved, $root . DIRECTORY_SEPARATOR) === 0) {
            throw new RuntimeException('Invalid private directory or public_html');
        }
    }

    private function save(string $name, string $bytes): void
    {
        $path = $this->path($name);
        $tmp = tempnam($this->private, '.indexnow-');
        if ($tmp === false || dirname($tmp) !== realpath($this->private)) {
            if ($tmp !== false) {
                @unlink($tmp);
            }
            throw new RuntimeException('Cannot create private temporary file');
        }
        try {
            $handle = fopen($tmp, 'wb');
            if ($handle === false) {
                throw new RuntimeException('Cannot open private temporary file');
            }
            try {
                if (!chmod($tmp, 0600) || fwrite($handle, $bytes) !== strlen($bytes)
                    || !fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                    throw new RuntimeException('Cannot save private state');
                }
            } finally {
                fclose($handle);
            }
            if (!rename($tmp, $path)) {
                throw new RuntimeException('Cannot replace private state');
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    private static function publishOnce(string $path, string $bytes, int $mode): void
    {
        if (is_link($path)) {
            throw new RuntimeException('Unexpected symbolic link');
        }
        if (file_exists($path)) {
            if (!hash_equals(self::read($path), $bytes)) {
                throw new RuntimeException('Existing file differs; refusing to overwrite it');
            }
            return;
        }
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot publish new file');
        }
        $ok = false;
        try {
            $ok = fwrite($handle, $bytes) === strlen($bytes) && fflush($handle) && chmod($path, $mode);
        } finally {
            fclose($handle);
            if (!$ok) {
                @unlink($path);
            }
        }
        if (!$ok) {
            throw new RuntimeException('Cannot publish new file');
        }
    }

    private function key(): string
    {
        $key = self::read($this->path(self::KEY));
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $key)) {
            throw new RuntimeException('Invalid local key');
        }
        return $key;
    }

    private function install(string $source): void
    {
        if (!is_file($this->root . '/index.php') || !is_file($this->root . '/robots.txt')) {
            throw new RuntimeException('Unexpected public_html');
        }
        self::publishOnce($this->path(self::RUNNER), self::read($source), 0600);
        $keyfile = $this->path(self::KEY);
        if (!file_exists($keyfile)) {
            self::publishOnce($keyfile, bin2hex(random_bytes(16)), 0600);
        }
        $key = $this->key();
        self::publishOnce($this->root . '/' . $key . '.txt', $key, 0644);
    }

    private function state(): ?array
    {
        $path = $this->path(self::STATE);
        if (!file_exists($path)) {
            return null;
        }
        $old = json_decode(self::read($path), false, 512, JSON_THROW_ON_ERROR);
        if (!($old instanceof stdClass)) {
            throw new RuntimeException('Invalid sitemap state');
        }
        $result = [];
        foreach ($old as $url => $modified) {
            if (!is_string($modified)) {
                throw new RuntimeException('Invalid sitemap state');
            }
            self::url((string) $url);
            self::modified($modified);
            $result[$url] = $modified;
        }
        return $result;
    }

    private function snapshot(): array
    {
        [$status, $body] = ($this->request)(self::ORIGIN . '/sitemap.xml', null);
        if ($status !== 200) {
            throw new RuntimeException('Sitemap HTTP ' . $status);
        }
        return self::parse($body);
    }

    private function sync(array $pages, ?array $old, string $mode): array
    {
        if ($old !== null && count($pages) < count($old) * 0.75) {
            throw new RuntimeException('Large sitemap drop; review before resuming');
        }
        $changed = [];
        if ($old !== null) {
            foreach ($pages as $url => $modified) {
                if (!array_key_exists($url, $old) || ($modified !== '' && $modified !== $old[$url])) {
                    $changed[] = $url;
                }
            }
        }
        $info = ['pages' => count($pages), 'changes' => count($changed), 'baseline' => $old === null];
        if ($mode === 'preview') {
            return $info + ['preview' => true];
        }

        $key = $this->key();
        [$status, $body] = ($this->request)(self::ORIGIN . '/' . $key . '.txt', null);
        if ($status !== 200 || !hash_equals($key, $body)) {
            throw new RuntimeException('Public key file unavailable or modified; no URLs submitted');
        }
        $info['key_verified'] = true;

        // Installation is never a submission. Preserve an existing Python baseline.
        if ($mode === 'install' && $old !== null) {
            return $info;
        }
        if (count($changed) > 0) {
            $batch = array_slice($changed, 0, self::LIMIT);
            [$status] = ($this->request)(self::ENDPOINT, [
                'host' => self::HOST, 'key' => $key, 'urlList' => $batch,
            ]);
            if (!in_array($status, [200, 202], true)) {
                throw new RuntimeException('IndexNow submission refused: HTTP ' . $status);
            }
            $info += ['submitted' => count($batch), 'http' => $status, 'validation_pending' => $status === 202];
            foreach ($batch as $url) {
                $old[$url] = $pages[$url];
            }
            // Unsent additions/edits remain pending; removed URLs are not submitted.
            $next = array_intersect_key($old, $pages);
        } else {
            // Losing lastmod must not erase the last observed date and cause a false resubmission.
            $next = $pages;
            if ($old !== null) {
                foreach ($next as $url => $modified) {
                    if ($modified === '' && isset($old[$url])) {
                        $next[$url] = $old[$url];
                    }
                }
            }
        }
        ksort($next, SORT_STRING);
        $encoded = self::json((object) $next);
        $path = $this->path(self::STATE);
        if (!file_exists($path) || self::read($path) !== $encoded) {
            $this->save(self::STATE, $encoded);
        }
        return $info;
    }

    public function run(string $mode, string $source): array
    {
        if (!in_array($mode, ['preview', 'install', 'sync'], true)) {
            throw new RuntimeException('Unknown operating mode');
        }
        $this->guard();
        if ($mode === 'preview') {
            return $this->sync($this->snapshot(), $this->state(), 'preview');
        }
        $oldUmask = umask(0077);
        try {
            if (!is_dir($this->private) && !mkdir($this->private, 0700, true) && !is_dir($this->private)) {
                throw new RuntimeException('Cannot create private directory');
            }
            $this->guard();
            $lock = @fopen($this->path('lock'), 'c');
            if ($lock === false) {
                throw new RuntimeException('Cannot open private lock');
            }
            try {
                if (!flock($lock, LOCK_EX | LOCK_NB)) {
                    throw new RuntimeException('IndexNow worker already running');
                }
                $pages = $this->snapshot();
                $old = $this->state();
                if ($old !== null && count($pages) < count($old) * 0.75) {
                    throw new RuntimeException('Large sitemap drop; review before resuming');
                }
                if ($mode === 'install') {
                    $this->install($source);
                }
                $info = $this->sync($pages, $old, $mode);
                $info['utc'] = gmdate('Y-m-d\TH:i:s\Z');
                $this->save('last-run.json', self::json($info));
                return $info;
            } finally {
                fclose($lock);
            }
        } finally {
            umask($oldUmask);
        }
    }
}

function nwdIndexNowMain(array $argv): int
{
    $args = array_slice($argv, 1);
    $mode = $args === [] ? 'sync' : ($args === ['--preview'] ? 'preview' : ($args === ['--install'] ? 'install' : ''));
    if ($mode === '') {
        fwrite(STDERR, "Usage: php nwd-indexnow.php [--preview | --install]\n");
        return 2;
    }
    try {
        $home = getenv('HOME');
        if (!$home || !is_dir($home) || !extension_loaded('curl') || !extension_loaded('dom')) {
            throw new RuntimeException('HOME, cURL and DOM are required');
        }
        $worker = new NwdIndexNow(
            $home . '/' . NwdIndexNow::HOST . '/public_html',
            $home . '/.nwd-production/indexnow',
            [NwdIndexNow::class, 'http']
        );
        $info = $worker->run($mode, __FILE__);
        if ($mode !== 'sync' || $info['changes'] > 0) {
            echo json_encode($info, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
        }
        return 0;
    } catch (Throwable $error) {
        fwrite(STDERR, 'IndexNow stopped: ' . $error->getMessage() . PHP_EOL);
        return 1;
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(nwdIndexNowMain($argv));
}
