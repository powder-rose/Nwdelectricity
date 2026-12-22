<?php
declare(strict_types=1);

require __DIR__ . '/../tools/nwd-indexnow.php';

$count = 0;
function check(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$count;
}
function rejects(callable $run, string $message): void
{
    try {
        $run();
    } catch (Throwable $e) {
        check(strpos($e->getMessage(), $message) !== false, 'Unexpected rejection: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function xml(array $pages): string
{
    $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($pages as $url => $date) {
        $xml .= '<url><loc>' . htmlspecialchars($url, ENT_XML1, 'UTF-8') . '</loc>'
            . ($date !== '' ? '<lastmod>' . htmlspecialchars($date, ENT_XML1, 'UTF-8') . '</lastmod>' : '') . '</url>';
    }
    return $xml . '</urlset>';
}
function removeFixture(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
    } elseif (is_dir($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            removeFixture($path . '/' . $name);
        }
        rmdir($path);
    }
}

$source = realpath(__DIR__ . '/../tools/nwd-indexnow.php');
$dir = sys_get_temp_dir() . '/nwd-indexnow-' . bin2hex(random_bytes(8));
$root = $dir . '/public_html';
$private = $dir . '/private';
$state = $private . '/sitemap-state.json';
$pages = [];
for ($i = 1; $i <= 32; ++$i) {
    $pages[NwdIndexNow::ORIGIN . '/article-' . $i . '/'] = '2026-12-01';
}
$original = $pages;
$body = xml($pages);
$status = 200;
$keyStatus = 200;
$submitStatus = 202;
$submitted = [];
$keyReads = 0;
$transport = static function (string $url, ?array $payload) use ($root, &$body, &$status, &$keyStatus, &$submitStatus, &$submitted, &$keyReads): array {
    if ($url === NwdIndexNow::ORIGIN . '/sitemap.xml') {
        check($payload === null, 'Sitemap must be GET');
        return [$status, $body];
    }
    if ($url === NwdIndexNow::ENDPOINT) {
        check($payload['host'] === NwdIndexNow::HOST && preg_match('/^[a-f0-9]{32}$/D', $payload['key']) === 1, 'Submission contract');
        $submitted[] = $payload['urlList'];
        return [$submitStatus, ''];
    }
    ++$keyReads;
    $path = $root . '/' . basename($url);
    return [$keyStatus, is_file($path) ? file_get_contents($path) : 'missing'];
};
$worker = new NwdIndexNow($root, $private, $transport);
try {
    mkdir($root, 0700, true);
    file_put_contents($root . '/index.php', '<?php');
    file_put_contents($root . '/robots.txt', "User-agent: *\n");
    $info = $worker->run('preview', $source);
    check($info === ['pages' => 32, 'changes' => 0, 'baseline' => true, 'preview' => true], 'Read-only baseline preview');
    check(!file_exists($private) && $keyReads === 0 && $submitted === [], 'Preview cannot create files or submit');
    $info = $worker->run('install', $source);
    check($info['baseline'] && $info['key_verified'] && $submitted === [], 'Initial historical baseline is not sent');
    $key = file_get_contents($private . '/public-key');
    check(file_get_contents($root . '/' . $key . '.txt') === $key, 'Public key published');
    check(hash_file('sha256', $source) === hash_file('sha256', $private . '/nwd-indexnow.php'), 'Exact runner installed');
    check(json_decode(file_get_contents($state), true) == $original, 'Original baseline saved');

    foreach ($pages as &$date) {
        $date = '2026-12-02';
    }
    unset($date);
    $removed = NwdIndexNow::ORIGIN . '/article-32/';
    unset($pages[$removed]);
    $added = NwdIndexNow::ORIGIN . '/new-article/';
    $pages[$added] = '2026-12-02';
    $body = xml($pages);
    $before = file_get_contents($state);
    $info = $worker->run('preview', $source);
    check($info['changes'] === 32 && file_get_contents($state) === $before && $submitted === [], 'Preview changes without submission');
    $info = $worker->run('install', $source);
    check(!$info['baseline'] && $submitted === [] && file_get_contents($state) === $before, 'Reinstall preserves existing baseline');

    $keyStatus = 404;
    rejects(static function () use ($worker, $source): void { $worker->run('sync', $source); }, 'Public key');
    check($submitted === [] && file_get_contents($state) === $before, 'Bad key cannot submit or consume pending URLs');
    $keyStatus = 200;
    $submitStatus = 429;
    rejects(static function () use ($worker, $source): void { $worker->run('sync', $source); }, 'HTTP 429');
    check(count($submitted) === 1 && file_get_contents($state) === $before, 'Failed request retains baseline');
    $submitStatus = 202;
    $info = $worker->run('sync', $source);
    check($info['submitted'] === 25 && $info['validation_pending'] === true && count($submitted[1]) === 25, 'Bounded 202 batch');
    $partial = json_decode(file_get_contents($state), true);
    check(!isset($partial[$added]) && !isset($partial[$removed]), 'Unsent new and removed URLs absent from partial state');
    $submitStatus = 200;
    $info = $worker->run('sync', $source);
    check($info['submitted'] === 7 && $info['validation_pending'] === false, 'Pending URLs resume');
    check(in_array($added, $submitted[2], true) && !in_array($removed, array_merge(...$submitted), true), 'Send additions but never removals');
    $info = $worker->run('sync', $source);
    check($info['changes'] === 0 && count($submitted) === 3, 'Unchanged snapshot is silent');
    check($pages == json_decode(file_get_contents($state), true), 'All accepted dates committed');

    // Empty lastmod is not itself an edit and must not manufacture a repeat submission.
    $first = array_key_first($pages);
    $pages[$first] = '';
    $body = xml($pages);
    check($worker->run('sync', $source)['changes'] === 0, 'Missing lastmod ignored');
    $pages[$first] = '2026-12-02';
    $body = xml($pages);
    check($worker->run('sync', $source)['changes'] === 0, 'Restored date ignored');
    $before = file_get_contents($state);
    $body = xml(array_slice($pages, 0, 10, true));
    rejects(static function () use ($worker, $source): void { $worker->run('sync', $source); }, 'Large sitemap drop');
    check(file_get_contents($state) === $before && count($submitted) === 3, 'Drop retains state');
    $body = xml($pages);
    $status = 301;
    rejects(static function () use ($worker, $source): void { $worker->run('preview', $source); }, 'Sitemap HTTP 301');
    $status = 200;
    foreach ([
        'https://other.invalid/new/' => 'Unexpected sitemap host',
        NwdIndexNow::ORIGIN . '/Redaktsiya/' => 'Unsafe sitemap path',
        NwdIndexNow::ORIGIN . '/foo/../bar/' => 'Unsafe sitemap path',
        NwdIndexNow::ORIGIN . '/foo?query=1' => 'Unsafe sitemap path',
    ] as $unsafe => $message) {
        rejects(static function () use ($pages, $unsafe): void {
            NwdIndexNow::parse(xml($pages + [$unsafe => '2026-12-02']));
        }, $message);
    }
    rejects(static function () use ($pages): void {
        NwdIndexNow::parse(xml($pages + [NwdIndexNow::ORIGIN . '/bad-date/' => '2026-02-30']));
    }, 'Invalid sitemap lastmod');
    rejects(static function () use ($body): void {
        NwdIndexNow::parse('<!DOCTYPE urlset>' . $body);
    }, 'Invalid sitemap response');
    rejects(static function (): void { NwdIndexNow::parse('<broken>'); }, 'Expected sitemap urlset');
    file_put_contents($state, '[]');
    rejects(static function () use ($worker, $source): void { $worker->run('sync', $source); }, 'Invalid sitemap state');
    check(file_get_contents($state) === '[]' && count($submitted) === 3, 'Corrupt state refuses submission');
    file_put_contents($state, $before);

    $unsafe = new NwdIndexNow($root, $root . '/private', $transport);
    rejects(static function () use ($unsafe, $source): void { $unsafe->run('install', $source); }, 'Invalid private directory');
    check(!is_dir($root . '/private'), 'Refuses private state inside web root');
    file_put_contents($private . '/nwd-indexnow.php', 'modified');
    rejects(static function () use ($worker, $source): void { $worker->run('install', $source); }, 'Existing file differs');
    check(file_get_contents($private . '/nwd-indexnow.php') === 'modified', 'Existing runner never overwritten');
    echo "INDEXNOW_OK=$count\n";
} finally {
    removeFixture($dir);
}
