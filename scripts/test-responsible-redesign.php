<?php
/** Presentation-only regression checks for the native responsible-electrician service. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('DIAFAN', true);
define('ABSOLUTE_PATH', dirname(__DIR__).'/');

class Custom
{
    public static function path($path) { return 'custom/energo/'.$path; }
}

require ABSOLUTE_PATH.'custom/energo/themes/responsible_service.php';

$checks = 0;
function responsibleCheck($ok, $label)
{
    global $checks;
    if (!$ok) { throw new RuntimeException($label); }
    $checks++;
}
function responsibleHas($html, $value)
{
    return strpos($html, $value) !== false;
}

$hero = '<div class="fscreen__text"><p>Исходное описание услуги.</p></div>'
    . '<div class="fscreen__advant"><div><div class="fscreen__advant__item__text">Преимущество</div></div></div>'
    . '<div class="fscreen__btnWrap"><a class="button" href="#tarify">Тарифы</a>'
    . '<button class="button" data-fancybox data-src="#modal">Заказать</button></div>';
$note = '<p class="gearText">Исходная ссылка: <a class="a-textlink-gear" href="/services/">Услуги</a></p>';
$scope = '<div class="textBlock"><h2>Аутсорсинг ответственного за энергохозяйство</h2>'
    . '<img src="/custom/energo/images/dist/otv-energo.jpg" alt="Исходный hero">'
    . '<p>Обслуживание любого объекта: магазин, офис или производство.</p>'
    . '<p>Требования к квалификации. <strong>Исходный перечень работ:</strong></p>'
    . '<ul class="listElectro"><li>Проверка оборудования.</li><li>Ведение документации.</li></ul></div>';
$tariffs = '<section class="tech-price" id="tarify"><h2>Стоимость услуги</h2><div class="tech-price__carousel">';
foreach (array('4200', '4200', '5500', '9500') as $i => $price) {
    $tariffs .= '<article class="tech-price-item'.($i === 0 ? ' tech-price-item--popular' : '').'">'
        . '<h3>Тариф '.$i.'</h3><span class="tech-price-item__price-value">'.$price.'</span>'
        . '<div class="tech-price-item__detail">Условие '.$i.'</div>'
        . '<a class="tech-price-item__link" data-fancybox data-src="#modal" href="#modal">Заказать обслуживание</a></article>';
}
$tariffs .= '</div></section>';
$promise = '<div class="textBlock"><h2>Ваше оборудование, ответственность наша</h2>'
    . '<img src="/promise.jpg"><p>Исходный текст обязательств.</p>'
    . '<ul><li>Первое обязательство.</li><li>Второе обязательство.</li></ul>'
    . '<p>Условия обслуживания.</p><p>Условия договора.</p></div>';
$advantages = '<div class="textBlock"><h2>Наши преимущества</h2>'
    . '<img src="/advantage.jpg"><p>Опыт инженеров. Успешные проекты.</p>'
    . '<p>Стоимость услуг определяется договором.</p></div>';
$trust = '<div class="textBlock"><h2>Почему именно мы?</h2>'
    . '<img src="/custom/energo/images/dist/nwd-electrooborudovanie.jpg"><p>Сведения о компании.</p>'
    . '<ul><li>Уставной капитал более ста тысяч рублей</li><li>Более шести лет на рынке</li>'
    . '<li>Сотрудники оформлены в штат.</li><li>Опыт госконтрактов.</li></ul></div>';
$document = '<div class="textBlock textBlock--wrap"><h2>ОБРАЗЕЦ ПРИКАЗА о назначении</h2>'
    . '<a href="/documents/example.pdf">Скачать</a></div>';
$extra = '<p>Дополнительный материал <a href="/more/">с сохраненной ссылкой</a>.</p>';
$cms = '<div class="gearText__wrap">'.$note.'</div>'.$scope.$tariffs.$promise.$advantages.$trust.$document.$extra;

$data = NwdResponsibleService::content($cms);
responsibleCheck(responsibleHas($data['photo'], 'otv-energo.jpg') && responsibleHas($data['photo'], 'fetchpriority="high"'), 'original hero photo and priority');
responsibleCheck(responsibleHas($data['note'], $note) && !responsibleHas($data['html'], $note), 'introductory link moved once');
responsibleCheck(responsibleHas($data['html'], $tariffs), 'native tariff HTML including all prices and links unchanged');
responsibleCheck(substr_count($data['html'], 'class="tech-price-item__price-value"') === 4, 'four tariff prices');
responsibleCheck(responsibleHas($data['html'], 'service-scope__diagram') && responsibleHas($data['html'], 'aria-hidden="true"'), 'decorative scope diagram');
responsibleCheck(responsibleHas($data['html'], 'Требования к квалификации.') && responsibleHas($data['html'], '<details'), 'qualification accessible in details');
responsibleCheck(responsibleHas($data['html'], 'Исходный перечень работ:') && responsibleHas($data['html'], '<li>Ведение документации.</li>'), 'work scope retained');
responsibleCheck(responsibleHas($data['html'], 'Условия обслуживания.') && responsibleHas($data['html'], 'Условия договора.'), 'obligations retained');
responsibleCheck(responsibleHas($data['html'], 'Успешные проекты.') && responsibleHas($data['html'], '<a href="#tarify">Стоимость услуг</a>'), 'advantages and tariff anchor');
responsibleCheck(responsibleHas($data['html'], 'responsible-trust-team.webp') && responsibleHas($data['html'], 'responsible-trust-team-w768.webp'), 'approved responsive trust photo');
responsibleCheck(!responsibleHas($data['html'], 'nwd-electrooborudovanie.jpg') && responsibleHas($data['html'], 'Сотрудники оформлены в штат.'), 'only old trust photo replaced');
responsibleCheck(responsibleHas($data['html'], 'более ста тысяч') && responsibleHas($data['html'], 'шести лет') && responsibleHas($data['html'], 'Опыт госконтрактов.'), 'existing trust facts retained');
responsibleCheck(responsibleHas($data['html'], '<a href="/documents/example.pdf">Скачать</a>') && responsibleHas($data['html'], $extra), 'document and unrecognized CMS content retained');
$updated = NwdResponsibleService::content(str_replace('/custom/energo/images/dist/nwd-electrooborudovanie.jpg', '/custom/current-photo.jpg', $cms));
responsibleCheck(responsibleHas($updated['html'], '/custom/current-photo.jpg') && !responsibleHas($updated['html'], 'responsible-trust-team.webp'), 'future CMS-selected photo stays authoritative');
$withoutImage = NwdResponsibleService::content(str_replace('<img src="/custom/energo/images/dist/nwd-electrooborudovanie.jpg">', '', $cms));
responsibleCheck(responsibleHas($withoutImage['html'], 'service-trust__main--text-only'), 'trust text-only fallback');
$changedLead = NwdResponsibleService::content(str_replace('магазин, офис или производство', 'другой объект', $cms));
responsibleCheck(!responsibleHas($changedLead['html'], 'service-scope__diagram'), 'no stale diagram for revised copy');
$missingHref = NwdResponsibleService::content(str_replace('data-src="#modal" href="#modal"', 'data-src="#modal"', $cms));
responsibleCheck(substr_count($missingHref['html'], 'data-src="#modal" href="#modal"') === 4, 'native modal target retained and links accessible');

class NwdResponsibleTestTemplate
{
    public $calls = array();
    public $hero;
    public function htmleditor($value)
    {
        $this->calls[] = $value;
        if ($value === '<insert name="show_dynamic" module="site" id="5">') { return $this->hero; }
        if ($value === '<insert name="show_dynamic" module="site" id="4">') { return '<p>Исходный дополнительный динамический блок.</p>'; }
        if ($value === '<insert name="show_dynamic" module="site" id="2">') { return 'Узнать точную стоимость'; }
        if ($value === '<insert name="show_dynamic" module="site" id="3">') { return '<ul class="find-cost__list"><li>Условия консультации.</li></ul>'; }
        if ($value === '<insert name="show_form" module="feedback" site_id="32" template="t2" data-btn="Получить консультацию" />') {
            return '<form class="form form--vertical ajax"><input name="site_id" value="32"></form>';
        }
        return $value;
    }
    public function get($view, $module, $result)
    {
        if ($view !== 'rows' || $module !== 'shop') { throw new RuntimeException('Unexpected native subcategory view'); }
        return '<li>Исходные ссылки подкатегорий.</li>';
    }
    public function render($result)
    {
        ob_start();
        require ABSOLUTE_PATH.'custom/energo/modules/shop/views/shop.view.responsible_editorial.php';
        return ob_get_clean();
    }
}
$template = new NwdResponsibleTestTemplate;
$template->hero = $hero;
$output = $template->render(array('name'=>'Ответственный за электрохозяйство', 'text'=>$cms, 'rows'=>array(1)));
responsibleCheck(substr_count($output, '<h1') === 1 && responsibleHas($output, 'Ответственный за <span class="service-hero__accent">электрохозяйство</span>'), 'native H1 preserved with accent');
responsibleCheck(responsibleHas($output, 'Исходное описание услуги.') && responsibleHas($output, '<li>Преимущество</li>'), 'dynamic hero retained');
responsibleCheck(responsibleHas($output, 'data-fancybox data-src="#modal"') && responsibleHas($output, 'href="#tarify"'), 'native hero actions');
responsibleCheck(responsibleHas($output, 'Москва, МО<br>и регионы') && responsibleHas($output, 'Выезд в другие регионы — по согласованию.'), 'region caption');
responsibleCheck(responsibleHas($output, 'Исходный дополнительный динамический блок.') && responsibleHas($output, 'Исходные ссылки подкатегорий.'), 'dynamic content and rows retained');
responsibleCheck(responsibleHas($output, 'Условия консультации.') && responsibleHas($output, 'href="tel:88002012069"'), 'consultation content and telephone');
responsibleCheck(preg_match('~<div class="find-cost__form">\s*<form class="form form--vertical ajax"><input name="site_id" value="32">~', $output) === 1, 'form inside sticky wrapper');
$formCall = '<insert name="show_form" module="feedback" site_id="32" template="t2" data-btn="Получить консультацию" />';
responsibleCheck(count(array_keys($template->calls, $formCall, true)) === 1, 'native form called exactly once without modifications');
$css = file_get_contents(ABSOLUTE_PATH.'custom/energo/css/responsible-editorial.css');
responsibleCheck(responsibleHas($css, '.page-responsible .find-cost__form { position: sticky;') && responsibleHas($css, '.page-responsible .find-cost__form { position: static;'), 'desktop bounded sticky and mobile fallback');
foreach (array('responsible-trust-team.webp', 'responsible-trust-team-w768.webp') as $image) {
    $path = ABSOLUTE_PATH.'custom/energo/images/'.$image;
    responsibleCheck(is_file($path) && filesize($path) > 0 && substr(file_get_contents($path, false, null, 8, 4), 0, 4) === 'WEBP', 'valid WebP asset '.$image);
}
echo 'RESPONSIBLE_REDESIGN_RENDER_OK='.$checks.PHP_EOL;
