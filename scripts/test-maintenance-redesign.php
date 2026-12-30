<?php
/** Offline render regression: no CMS database or delivery integrations. */
if (PHP_SAPI !== 'cli') { exit(1); }
define('DIAFAN', true);
define('ABSOLUTE_PATH', dirname(__DIR__) . '/');
define('BASE_PATH', '/');
class Custom
{
    public static function path($path) { return 'custom/energo/' . $path; }
}
require ABSOLUTE_PATH . 'custom/energo/themes/maintenance_service.php';
$checks = 0;
function maintenanceCheck($condition, $message)
{
    global $checks;
    if (!$condition) {
        fwrite(STDERR, "MAINTENANCE_REDESIGN_FAILED: " . $message . PHP_EOL);
        exit(1);
    }
    $checks++;
}
function maintenanceHas($haystack, $needle)
{
    return strpos($haystack, $needle) !== false;
}
$items = array(
    '<li>Щитовые помещения;</li>', '<li>Вторичные цепи;</li>', '<li>Электропроводки;</li>',
    '<li><a href="/equipment/">Распределительные устройства</a>;</li>', '<li>Системы молниезащиты;</li>',
    '<li>Заземляющие устройства;</li>', '<li>Приборы учета электроэнергии;</li>',
    '<li>Кабельные линии внутри зданий;</li>', '<li>Рекламное и внутреннее освещение;</li>',
    '<li>АВР (устройства автоматического включения резервного питания).</li>'
);
$list = '<ul class="listElectro">' . implode('', $items) . '</ul>';
$rates = '<table><tr><th>Обслуживание электроустановок</th><th>Ед.изм.</th><th>Стоимость, НДС не облагается</th></tr>'
    . '<tr><td>Тариф «Базовый»</td><td>компл. (ежемесячно)</td><td>3 900</td></tr>'
    . '<tr><td>Тариф «Стандартный»</td><td>компл. (ежемесячно)</td><td>5 500</td></tr>'
    . '<tr><td>Тариф «Профессиональный» <a href="/services/otvetstvennyy-za-elektrokhozyaystvo/">Описание</a></td><td>компл. (ежемесячно)</td><td>9 500</td></tr>'
    . '<tr><td>Представление интересов очно</td><td>компл.</td><td>5 000</td></tr>'
    . '<tr><td>Представление интересов заочно</td><td>компл.</td><td>5 000</td></tr></table>';
$cms = '<p>Компания оказывает услуги в Москве и МО. Оригинальный вводный текст.</p><p>Исходный второй абзац.</p>'
    . '<h2>Виды обслуживания электроустановок</h2><p>Плановое и аварийное обслуживание.</p><p>Исходные условия.</p>'
    . '<h2>Что входит в обслуживание действующих электроустановок</h2><p>В комплекс наших услуг входит:</p>' . $list
    . '<p>Важное дополнительное описание.</p><p>Виды осмотра:</p><ul><li>Плановый осмотр. Текст плана.</li><ol><li>Первый этап.</li><li>Второй этап.</li></ol><li>Аварийное обслуживание и ремонт. Исходный текст.</li><li>Капитальный ремонт. Исходный текст.</li></ul>'
    . '<h2>Категории сложности ТО электроустановки</h2><div class="serv-description__item"><h3>1 категория</h3><ul><li>Описание категории.</li></ul></div>'
    . '<h2>Периодичность испытаний зависит от нескольких факторов:</h2><ul><li>Мощность оборудования.</li></ul>'
    . '<h2>Техобслуживание электроустановок предприятий</h2><p>Первоначальный текст.</p><p>Требования к эксплуатации.</p><p>Мы оформляем документы.</p><p>Подробности испытаний.</p>'
    . '<h2>Цена обслуживания электроустановок</h2>' . $rates
    . '<p><a href="/prices/">Дополнительная ссылка на цены</a></p><h2>Другой раздел</h2><p>Новый текст из CMS.</p>';
$data = NwdMaintenanceService::content($cms);
maintenanceCheck(maintenanceHas($data['lead'], 'Москве и МО.'), 'source lead retained');
maintenanceCheck(maintenanceHas($data['intro'], 'Оригинальный вводный текст.') && maintenanceHas($data['intro'], 'Исходный второй абзац.'), 'all introductory copy retained');
maintenanceCheck(substr_count($data['html'], 'class="maintenance-scope-group') === 4, 'scope groups container and three cards');
foreach ($items as $item) {
    maintenanceCheck(substr_count($data['html'], $item) === 1, 'source equipment item preserved exactly once: ' . $item);
}
maintenanceCheck(maintenanceHas($data['html'], 'Важное дополнительное описание.'), 'scope extra copy retained');
maintenanceCheck(maintenanceHas($data['html'], 'maintenance-diagram-canvas'), 'approved scope illustration');
maintenanceCheck(strpos($data['html'], 'id="maintenance-scope"') < strpos($data['html'], 'id="maintenance-types"'), 'approved section order');
foreach (array('Текст плана.', 'Первый этап.', 'Второй этап.', 'Аварийное обслуживание и ремонт.', 'Капитальный ремонт.', 'Описание категории.', 'Мощность оборудования.', 'Требования к эксплуатации.', 'Мы оформляем документы.', 'Подробности испытаний.', 'Новый текст из CMS.') as $fragment) {
    maintenanceCheck(maintenanceHas($data['html'], $fragment), 'source section content retained: ' . $fragment);
}
maintenanceCheck(substr_count($data['html'], 'class="maintenance-plan') >= 3, 'all source plan rows presented');
foreach (array('3 900', '5 500', '9 500', '5 000', 'компл. (ежемесячно)', 'Представление интересов очно', 'Представление интересов заочно', '/services/otvetstvennyy-za-elektrokhozyaystvo/', '/prices/') as $fragment) {
    maintenanceCheck(maintenanceHas($data['html'], $fragment), 'tariff value or link retained: ' . $fragment);
}
$updated = NwdMaintenanceService::content(str_replace('5 500', '6 123', $cms));
maintenanceCheck(maintenanceHas($updated['html'], '6 123') && !maintenanceHas($updated['html'], '5 500'), 'CMS price changes automatically flow through');
$unknown = NwdMaintenanceService::content(str_replace('Щитовые помещения;', 'Новый объект;', $cms));
maintenanceCheck(maintenanceHas($unknown['html'], 'maintenance-scope__fallback') && maintenanceHas($unknown['html'], 'Новый объект;') && !maintenanceHas($unknown['html'], 'maintenance-diagram-canvas'), 'unknown equipment content is preserved without stale grouping');
$withId = NwdMaintenanceService::content(str_replace('<ul class="listElectro">', '<ul id="existing-equipment" class="listElectro">', $cms));
maintenanceCheck(maintenanceHas($withId['html'], 'id="existing-equipment"'), 'unexpected source list attributes are preserved');
$oddTable = NwdMaintenanceService::content(str_replace('<td>5 500</td>', '<td>5 500</td><td>Новая колонка</td>', $cms));
maintenanceCheck(maintenanceHas($oddTable['html'], 'maintenance-table-scroll') && maintenanceHas($oddTable['html'], 'Новая колонка'), 'changed tariff structure remains available as table');

class MaintenanceTemplateFixture
{
    public $calls = array();
    public function htmleditor($value)
    {
        $this->calls[] = $value;
        if ($value === '<insert name="show_form" module="feedback" site_id="32" template="t2" data-btn="Получить консультацию" />') {
            return '<form class="form form--vertical ajax"><input name="site_id" value="32"></form>';
        }
        if ($value === '<insert name="show_dynamic" module="site" id="2">') { return 'Узнать точную стоимость'; }
        if ($value === '<insert name="show_dynamic" module="site" id="3">') { return '<ul class="find-cost__list"><li>Исходное преимущество.</li></ul>'; }
        if ($value === '<insert name="show_dynamic" module="site" id="4">') { return '<p>Исходный блок 4.</p>'; }
        if ($value === '<insert name="show_dynamic" module="site" id="5">') { return '<p>Исходный блок 5.</p>'; }
        if (strpos($value, 'show_block_rel') !== false) { return '<p>Исходные связанные услуги.</p>'; }
        return $value;
    }
    public function get($view, $module, $result)
    {
        if ($view !== 'rows' || $module !== 'shop') { throw new RuntimeException('Unexpected rows view'); }
        return '<li>Исходная подкатегория.</li>';
    }
    public function render($result)
    {
        $nwdMaintenanceRelated = true;
        ob_start();
        require ABSOLUTE_PATH . 'custom/energo/modules/shop/views/shop.view.maintenance_editorial.php';
        return ob_get_clean();
    }
}
$fixture = new MaintenanceTemplateFixture();
$page = $fixture->render(array('name' => 'Обслуживание электроустановок', 'text' => $cms, 'rows' => array(1)));
maintenanceCheck(!maintenanceHas($page, 'maintenance-navigation'), 'no contents strip');
maintenanceCheck(maintenanceHas($page, 'maintenance-hero__intro') && maintenanceHas($page, 'maintenance-hero__region'), 'approved hero content and region');
maintenanceCheck(maintenanceHas($page, 'electrical-maintenance.webp') && maintenanceHas($page, 'electrical-maintenance-small.webp'), 'existing responsive asset');
maintenanceCheck(substr_count($page, 'class="home-callback"') === 1 && maintenanceHas($page, 'data-src="#modal"'), 'native modal and standard callback');
maintenanceCheck(substr_count($page, '<form ') === 1 && maintenanceHas($page, 'name="site_id" value="32"'), 'exact existing native feedback form in its section');
maintenanceCheck(maintenanceHas($page, 'Исходное преимущество.') && maintenanceHas($page, 'Исходный блок 4.') && maintenanceHas($page, 'Исходный блок 5.') && maintenanceHas($page, 'Исходная подкатегория.') && maintenanceHas($page, 'Исходные связанные услуги.'), 'dynamic content, subcategory and associated services preserved');
maintenanceCheck(maintenanceHas($page, 'href="tel:88002012069"'), 'office phone link retained');
echo "MAINTENANCE_REDESIGN_RENDER_OK=" . $checks . PHP_EOL;
