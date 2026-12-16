<?php if (!defined('DIAFAN')) { exit; }
$state=$library['state'];$h=array('NwdDocumentLibrary','h');$url=array('NwdDocumentLibrary','url');
?>
<section class="nwd-library-hero">
  <div class="container">
    <nav class="nwd-library-crumb" aria-label="Хлебные крошки"><a href="/">Главная</a><span aria-hidden="true">/</span><span aria-current="page">Библиотека</span></nav>
    <h1>Документы по электробезопасности<br class="nwd-library-break"> и <span>эксплуатации электроустановок</span></h1>
    <div class="nwd-library-hero__grid">
      <div class="nwd-library-intro">
        <p>В библиотеке собраны образцы документов по электробезопасности, организации электрохозяйства и эксплуатации электроустановок. В каталоге выделены разделы: инструкции по охране труда, должностные и производственные инструкции, протоколы, журналы и приказы.</p>
        <p>Материалы предназначены для ответственных за электрохозяйство, энергетиков, инженеров, специалистов по охране труда и электротехнического персонала. Образцы доступны для бесплатного просмотра. При необходимости можно запросить документ для последующей адаптации под условия конкретной организации.</p>
      </div>
      <form class="nwd-library-search" method="get" action="/biblioteka/" role="search">
        <label for="nwd-library-q">Поиск по документам</label>
        <div class="nwd-library-search__field"><span class="nwd-library-search__icon" aria-hidden="true"></span><input type="search" name="q" id="nwd-library-q" value="<?=$h($state['q'])?>" maxlength="120" placeholder="Например, электромонтёр"><button type="submit">Найти</button></div>
        <?php if($state['type']!==''): ?><input type="hidden" name="type" value="<?=$h($state['type'])?>"><?php endif ?>
        <?php if($state['sort']!==''): ?><input type="hidden" name="sort" value="<?=$h($state['sort'])?>"><?php endif ?>
        <div class="nwd-library-search__hint"><?php if($state['q']!==''): ?><a href="<?=$h($url($state,array('q'=>'','p'=>1)))?>">Очистить</a><?php endif ?></div>
        <div class="nwd-library-suggestions"><?php if($library['suggestions']): ?><span>Например:</span><?php foreach($library['suggestions'] as $term): ?><a href="<?=$h($url($state,array('q'=>$term,'p'=>1)))?>"><?=$h($term)?></a><?php endforeach ?><?php endif ?></div>
      </form>
    </div>
  </div>
</section>
<section class="container nwd-library-results" id="nwd-library-results" aria-label="Каталог документов">
  <aside class="nwd-library-sidebar">
    <details class="nwd-library-filters" open>
    <summary><span class="nwd-library-filter-desktop">Виды документов</span><span class="nwd-library-filter-mobile">Фильтры: <?=$h(NwdDocumentLibrary::TYPES[$state['type']] ?? 'Все документы')?></span><span class="nwd-library-filter-mobile" aria-hidden="true">⌄</span></summary>
    <nav aria-label="Виды документов">
    <?php foreach(array(''=>'Все документы')+NwdDocumentLibrary::TYPES as $key=>$name): ?>
      <a href="<?=$h($url($state,array('type'=>$key,'p'=>1)))?>"<?=$state['type']===$key?' aria-current="page"':''?>><span><?=$h($name)?></span><b><?=(int)($library['counts'][$key] ?? 0)?></b></a>
    <?php endforeach ?>
    </nav>
    </details>
  </aside>
  <div class="nwd-library-list">
    <div class="nwd-library-list__top">
      <div class="nwd-library-count"><h2 aria-live="polite"><?=$h(NwdDocumentLibrary::countLabel($library['total']))?></h2><?php if($state['q']!=='' || $state['type']!=='' || $state['sort']!==''): ?><a href="/biblioteka/">Сбросить всё</a><?php endif ?></div>
      <form method="get" action="/biblioteka/" class="nwd-library-sort">
        <?php if($state['q']!==''): ?><input type="hidden" name="q" value="<?=$h($state['q'])?>"><?php endif ?>
        <?php if($state['type']!==''): ?><input type="hidden" name="type" value="<?=$h($state['type'])?>"><?php endif ?>
        <label for="nwd-library-sort">Сортировка:</label>
        <select id="nwd-library-sort" name="sort">
          <?php foreach(array('new'=>'Сначала новые','alpha'=>'По алфавиту','relevance'=>'По релевантности') as $key=>$name): ?><option value="<?=$h($key)?>"<?=$library['sort']===$key?' selected':''?>><?=$h($name)?></option><?php endforeach ?>
        </select>
        <button type="submit">Применить</button>
      </form>
    </div>
    <?php if(!$library['items']): ?>
      <div class="nwd-library-empty"><h3><?=$state['q']!=='' || $state['type']!==''?'Документы не найдены':'В библиотеке пока нет опубликованных документов'?></h3>
      <?php if($state['q']!=='' || $state['type']!==''): ?><p>Попробуйте изменить запрос или выбрать другой вид документов.</p><a href="/biblioteka/">Показать все документы ↗</a><?php endif ?></div>
    <?php else:
    $duplicates=array_count_values(array_column($library['items'],'title')); ?>
    <ul class="nwd-library-documents">
      <?php foreach($library['items'] as $item): ?>
      <li><a class="nwd-library-document" data-library-document href="<?=$h($item['url'])?>">
        <span class="nwd-library-paper" aria-hidden="true"><span class="nwd-library-paper__sheet"><i></i><i></i><i></i></span></span>
        <span class="nwd-library-document__text"><strong><?=$h($item['title'])?></strong>
        <?php if($duplicates[$item['title']]>1): ?><small><?=$h($item['articleTitle'])?></small><?php endif ?>
        <?=panelDocumentViewMarkup($item['article'],substr((string)parse_url($item['url'],PHP_URL_FRAGMENT),4))?></span>
        <span class="nwd-library-document__action" aria-hidden="true"><span>Открыть</span><span class="nwd-library-document__arrow">↗</span></span>
      </a></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
    <?php if($library['pages']>1): ?><nav class="nwd-library-pages" aria-label="Страницы каталога">
      <?php if($state['p']>1): ?><a href="<?=$h($url($state,array('p'=>$state['p']-1)))?>">← Назад</a><?php endif ?>
      <span class="nwd-library-page-numbers"><?php for($page=max(1,$state['p']-2);$page<=min($library['pages'],$state['p']+2);$page++): ?><a href="<?=$h($url($state,array('p'=>$page)))?>"<?=$page===$state['p']?' aria-current="page"':''?>><?=$page?></a><?php endfor ?></span>
      <?php if($state['p']<$library['pages']): ?><a href="<?=$h($url($state,array('p'=>$state['p']+1)))?>">Далее →</a><?php endif ?>
    </nav><?php endif ?>
  </div>
</section>
<section class="container nwd-library-contact"><div><h2>Нужны документы для вашей организации?</h2><p>Обсудим вашу задачу и необходимые документы.</p></div><a href="#modal" data-fancybox data-src="#modal">Заказать разработку документов <span aria-hidden="true">↗</span></a></section>
<script defer src="/custom/energo/js/document-library.js?v=<?=filemtime(ABSOLUTE_PATH.'custom/energo/js/document-library.js')?>"></script>

<link rel="stylesheet" href="/redaktsiya/assets/document-views.css?v=<?=filemtime(ABSOLUTE_PATH.'redaktsiya/assets/document-views.css')?>">
<script defer src="/redaktsiya/assets/document-views.js?v=<?=filemtime(ABSOLUTE_PATH.'redaktsiya/assets/document-views.js')?>"></script>
