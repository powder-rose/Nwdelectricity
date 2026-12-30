<?php
/** Offline contract for the native services directory. No DB or external requests. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DIAFAN', true);
define('BASE_PATH', '/');
class Custom
{
    public static function path($path) { return 'custom/energo/' . $path; }
}
require dirname(__DIR__) . '/custom/energo/themes/services_directory.php';

function directoryCheck($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function directoryXPath($html)
{
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    directoryCheck($loaded, 'HTML parse failed');
    return new DOMXPath($document);
}
function directoryPairs($nodes)
{
    $pairs = array();
    foreach ($nodes as $node) {
        $pairs[] = array($node->getAttribute('href'), trim($node->textContent), $node->getAttribute('data-native'));
    }
    return $pairs;
}
$groups = array(
    'maintenance' => array('Обслуживание', array(
        array('/services/otvetstvennyy-za-elektrokhozyaystvo/', 'Ответственный за электрохозяйство', 'first'),
        array('/services/obsluzhivanie-elektroustanovok/?ref=local', 'Обслуживание электроустановок', 'second'),
        array('/services/custom/?x=1&y=2', 'Другая услуга & документация', 'third')
    )),
    'testing' => array('Тестирование', array(
        array('/services/test/', 'Проверка заземления', 'fourth'),
        array('/services/ispytanie-kondensatorov/', 'Испытания конденсаторов', 'fifth'),
        array('/services/custom/?x=1&y=2', 'Повтор в другой категории', 'sixth')
    )),
    'documents' => array('Разработка документов', array(
        array('/services/doc/', 'Разработка документов', 'seventh')
    ))
);
$source = '<div id="outside-before">До каталога</div><section class="services"><h1>Услуги</h1><ul class="global-cats">';
foreach ($groups as $id => $group) {
    $source .= '<li><a href="#' . $id . '" data-tab="' . $id . '">' . $group[0] . '</a></li>';
}
$source .= '</ul>';
$expected = array();
foreach ($groups as $id => $group) {
    $source .= '<ul id="' . $id . '">';
    foreach ($group[1] as $entry) {
        $source .= '<li><a class="sub-gl-cats__link" href="' . htmlspecialchars($entry[0], ENT_QUOTES, 'UTF-8') . '" data-native="' . $entry[2] . '">' . htmlspecialchars($entry[1], ENT_QUOTES, 'UTF-8') . '</a></li>';
        if ($entry[0] === '/services/ispytanie-kondensatorov/') {
            $entry[1] = 'Испытания конденсаторов и конденсаторных установок';
        }
        $expected[] = $entry;
    }
    $source .= '</ul>';
}
$source .= '<p id="native-extra">Дополнительный текст CMS</p></section><div id="outside-after">После каталога</div>';
$xpath = directoryXPath(NwdServicesDirectory::render($source));
directoryCheck(directoryPairs($xpath->query('//*[@data-service-group]//ul/li/a')) === $expected, 'All group links, labels, attributes and order must be preserved');
directoryCheck($xpath->query('//h1')->length === 1 && $xpath->query('//h1')->item(0)->textContent === 'Услуги', 'Single original H1');
directoryCheck($xpath->query('//*[@data-service-group and not(@hidden)]')->length === 3, 'All sections visible without JS');
directoryCheck($xpath->query('//*[@data-service-tools and @hidden]')->length === 1 && $xpath->query('//*[@data-service-toolbar and @hidden]')->length === 1, 'Progressive enhancement');
directoryCheck($xpath->query('//*[@data-service-tab and @role="tab"]')->length === 3 && $xpath->query('//nav[@aria-label="Направления услуг"]/a')->length === 3, 'Tabs and fallback anchors');
foreach ($groups as $id => $group) {
    $tab = $xpath->query('//*[@data-service-tab="' . $id . '"]')->item(0);
    $panel = $xpath->query('//*[@data-service-group="' . $id . '"]')->item(0);
    directoryCheck($tab->getAttribute('aria-controls') === $panel->getAttribute('id'), 'Tab target preserved: ' . $id);
    directoryCheck($xpath->query('.//*[@class="service-directory-tab-count"]', $tab)->item(0)->textContent === (string) count($group[1]), 'Tab count: ' . $id);
    directoryCheck($xpath->query('.//*[@data-service-group-title]', $panel)->item(0)->textContent === $group[0], 'Heading: ' . $id);
}
$hero = $xpath->query('//*[@class="service-directory-hero"]')->item(0);
directoryCheck($hero !== null, 'Hero section');
$featured = $xpath->query('.//a[@class="service-directory-featured__link"]', $hero);
directoryCheck($featured->length === 2, 'Featured links come from CMS');
directoryCheck($featured->item(0)->getAttribute('href') === $expected[0][0] && $featured->item(1)->getAttribute('href') === $expected[1][0], 'Featured href including query string is preserved');
directoryCheck($xpath->query('.//img[contains(@src,"electrical-maintenance.webp")]', $hero)->length === 1, 'Existing original hero photo');
directoryCheck($xpath->query('//a[@href="#modal" and @data-fancybox and @data-src="#modal"]')->length === 2 && $xpath->query('//a[@href="tel:+78002012069"]')->length === 1, 'Native modal and phone');
foreach (array('outside-before', 'native-extra', 'outside-after') as $id) {
    directoryCheck($xpath->query('//*[@id="' . $id . '"]')->length === 1, 'CMS extras preserved: ' . $id);
}
$fallback = '<p>Страница без каталога</p>';
directoryCheck(NwdServicesDirectory::render($fallback) === $fallback, 'Unrelated content unchanged');
echo "SERVICES_DIRECTORY_RENDER_OK=7\n";
