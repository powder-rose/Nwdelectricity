<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

/** Output raw insert tags; DIAFAN's outer parser processes them once after evaluation. */
function nwdRenderServicePageShell($mode)
{
    // Null means the service content already owns its breadcrumbs.
    $breadcrumbs = array(
        'phase-neutral'=>null,
        'rcd'=>null,
        'power-tools'=>null,
        'laboratory'=>array('etl','Электроизмерительная лаборатория'),
        'insulation'=>array('ins','Измерение сопротивления изоляции'),
        'grounding'=>array('grd','Измерение сопротивления заземляющих устройств'),
        'breakers'=>array('bkr','Проверка автоматических выключателей'),
        'cables'=>array('cbl','Испытания силовых кабельных линий'),
        'commissioning'=>array('cmi','Приёмо-сдаточные и эксплуатационные испытания'),
        'tehotchet'=>array('trp','Технический отчёт по электроизмерениям'),
        'continuity'=>array('ctn','Проверка металлосвязи'),
        'lightning'=>array('lgt','Проверка систем молниезащиты'),
        'cablefault'=>array('cfl','Поиск места повреждения кабеля'),
        'avr'=>array('avr','Испытания устройств АВР'),
        'relay'=>array('relay','Проверка релейной аппаратуры'),
        'phasing'=>array('phasing','Проверка фазировки'),
        'thermal'=>array('thermal','Тепловизионное обследование электрооборудования'),
        'single-line'=>array('sls','Разработка однолинейной схемы'),
        'registration-etl'=>array('reg','Регистрация электролаборатории'),
        'illumination'=>array('ill','Замер освещённости'),
        'industrial'=>array('ind','Электроизмерения на производстве'),
        'cable-repair'=>array('cr','Ремонт кабельных линий'),
        'grounding-passport'=>array('gp','Паспорт заземляющего устройства'),
        'soil-resistivity'=>array('sr','Измерение удельного сопротивления грунта'),
        'protection-operation'=>array('po','Проверка срабатывания защиты'),
        'phasing-ru'=>array('pru','Проверка фазировки РУ и их присоединений'),
        'occupational-safety'=>array('os','Разработка документов по охране труда'),
        'fire-safety'=>array('fs','Разработка документов по пожарной безопасности'),
        'grounding-loop'=>array('gl','Проверка контура заземления'),
        'touch-step-voltage'=>array('tsv','Измерение напряжения прикосновения и шага'),
        'emergency-touch-voltage'=>array('etv','Напряжение прикосновения в аварийном режиме'),
        'paper-insulated-cable'=>array('bpi','Испытания кабелей с бумажной изоляцией'),
        'xlpe-cable'=>array('xlpe','Испытания кабелей СПЭ'),
        'mobile-hv-lab'=>array('hv','Передвижная высоковольтная лаборатория'),
        'hv-testing'=>array('hvtest','Высоковольтные испытания электрооборудования 6–10 кВ'),
        'power-transformer'=>array('ptr','Испытания силовых трансформаторов'),
        'instrument-transformer'=>array('it','Испытания измерительных трансформаторов тока и напряжения'),
        'hv-fuse'=>array('hvf','Испытания высоковольтных предохранителей'),
        'oil-breaker'=>array('ocb','Испытания масляных выключателей'),
        'capacitor-testing'=>array('cap','Испытания силовых конденсаторов и конденсаторных установок'),
        'power-quality'=>array('pq','Измерение качества электроэнергии'),
        'sks-testing'=>array('sks','Тестирование СКС'),
        'current-distribution'=>array('cd','Распределение тока по одножильным кабелям'),
        'tubular-arrester'=>array('ta','Проверка трубчатых разрядников'),
    );
    if (!is_string($mode) || !array_key_exists($mode, $breadcrumbs)) {
        throw new LogicException('Unknown service page');
    }
    $crumb = $breadcrumbs[$mode];
    $bodyClass = 'page-inn page-editorial page-phase-neutral'.($mode === 'phase-neutral' ? '' : ' page-'.$mode);
    $content = 'show_'.str_replace('-', '_', $mode).'_content';
?>
<!doctype html><html lang="ru">
<insert name="show_include" file="head" />
<?php if ($mode === 'rcd') { ?>
<link rel="stylesheet" href="/custom/energo/css/rcd-service.css?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/css/rcd-service.css'); ?>">
<?php } ?>
<body class="<?= $bodyClass ?>"><div class="page-wrapper">
<insert name="show_include" file="header" />
<main class="page-main"><?php if ($crumb !== null) { ?><nav class="<?= $crumb[0] ?>-breadcrumbs fn-breadcrumbs" aria-label="Хлебные крошки"><div class="container"><ol><li><a href="/">Главная</a></li><li><a href="/services/">Услуги</a></li><?php if (!in_array($mode, array('laboratory','single-line','registration-etl','cable-repair','grounding-passport','occupational-safety','fire-safety','grounding-loop','touch-step-voltage','emergency-touch-voltage','paper-insulated-cable','xlpe-cable','mobile-hv-lab','hv-testing','power-transformer','instrument-transformer','hv-fuse','oil-breaker','capacitor-testing','tubular-arrester','power-quality','current-distribution','sks-testing'), true)) { ?><li><a href="/services/elektroizmeritelnaya-laboratoriya/">Электроизмерительная лаборатория</a></li><?php } ?><li><span aria-current="page"><?= htmlspecialchars($crumb[1], ENT_QUOTES, 'UTF-8') ?></span></li></ol></div></nav><?php } ?><insert name="<?= $content ?>" /></main>
<insert name="show_include" file="footer" />
</div><?php if ($crumb === null) { echo "\n"; } ?><?php if (!in_array($mode, array('emergency-touch-voltage','current-distribution'), true)) { ?><insert name="show_include" file="modal" /><?php } ?><insert name="show_include" file="scripts" />
<?php if (!in_array($mode, array('emergency-touch-voltage','current-distribution'), true)) { ?><script src="/custom/energo/js/service-page.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/service-page.js'); ?>" data-nwd-service="<?= $mode ?>"></script><?php } ?>
<?php if ($mode === 'industrial') { ?><script src="/custom/energo/js/industrial-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/industrial-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'cable-repair') { ?><script src="/custom/energo/js/cable-repair-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/cable-repair-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'grounding-passport') { ?><script src="/custom/energo/js/grounding-passport-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/grounding-passport-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'soil-resistivity') { ?><script src="/custom/energo/js/soil-resistivity-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/soil-resistivity-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'protection-operation') { ?><script src="/custom/energo/js/protection-operation-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/protection-operation-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'phasing-ru') { ?><script src="/custom/energo/js/phasing-ru-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/phasing-ru-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'occupational-safety') { ?><script src="/custom/energo/js/occupational-safety-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/occupational-safety-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'fire-safety') { ?><script src="/custom/energo/js/fire-safety-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/fire-safety-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'grounding-loop') { ?><script src="/custom/energo/js/grounding-loop-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/grounding-loop-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'touch-step-voltage') { ?><script src="/custom/energo/js/touch-step-voltage-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/touch-step-voltage-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'paper-insulated-cable') { ?><script src="/custom/energo/js/paper-insulated-cable-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/paper-insulated-cable-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'xlpe-cable') { ?><script src="/custom/energo/js/xlpe-cable-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/xlpe-cable-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'mobile-hv-lab') { ?><script src="/custom/energo/js/mobile-hv-lab-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/mobile-hv-lab-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'hv-testing') { ?><script src="/custom/energo/js/hv-testing-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/hv-testing-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'power-transformer') { ?><script src="/custom/energo/js/power-transformer-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/power-transformer-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'instrument-transformer') { ?><script src="/custom/energo/js/instrument-transformer-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/instrument-transformer-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'hv-fuse') { ?><script src="/custom/energo/js/hv-fuse-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/hv-fuse-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'oil-breaker') { ?><script src="/custom/energo/js/oil-breaker-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/oil-breaker-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'capacitor-testing') { ?><script src="/custom/energo/js/capacitor-testing-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/capacitor-testing-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'power-quality') { ?><script src="/custom/energo/js/power-quality-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/power-quality-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'sks-testing') { ?><script src="/custom/energo/js/sks-testing-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/sks-testing-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'tubular-arrester') { ?><script src="/custom/energo/js/tubular-arrester-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/tubular-arrester-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'emergency-touch-voltage') { ?><script src="/custom/energo/js/emergency-touch-voltage-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/emergency-touch-voltage-interactions.js'); ?>"></script><?php } ?>
<?php if ($mode === 'current-distribution') { ?><script src="/custom/energo/js/current-distribution-interactions.js?v=<?php echo filemtime(ABSOLUTE_PATH.'custom/energo/js/current-distribution-interactions.js'); ?>"></script><?php } ?>
</body></html>
<?php
}
