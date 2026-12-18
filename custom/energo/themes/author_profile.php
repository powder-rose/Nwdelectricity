<?php
/** The approved author page shares the journal's publication and escaping helpers. */
if (!defined('DIAFAN')) { http_response_code(404); exit; }

function nwdAuthorProfileCard(array $item) {
    $title=NwdAuthorBlog::h($item['title']);
    $url=NwdAuthorBlog::h(NwdAuthorBlog::url($item['slug']));
    $category=NwdAuthorBlog::h($item['category'] ?: 'Практика');
    $image=NwdAuthorBlog::image($item['image'] ?? '');
    $summary=NwdAuthorBlog::summary($item['intro'] ?? '');
    ?>
    <article class="article-card">
        <a class="article-photo" href="<?=$url?>" tabindex="-1" aria-hidden="true">
            <?php if ($image): ?>
                <img class="graded" src="<?=NwdAuthorBlog::h($image)?>" alt="" loading="lazy" decoding="async">
            <?php else: ?>
                <div class="article-fallback"><?=$category?></div>
            <?php endif; ?>
            <span aria-hidden="true">↗</span>
        </a>
        <div class="article-copy">
            <div class="article-meta"><span><?=$category?></span><time datetime="<?=NwdAuthorBlog::h(NwdAuthorBlog::date($item['published_at'],'iso'))?>"><?=NwdAuthorBlog::h(NwdAuthorBlog::date($item['published_at']))?></time></div>
            <h3><a href="<?=$url?>"><?=$title?></a></h3>
            <?php if ($summary !== ''): ?><p><?=NwdAuthorBlog::h($summary)?></p><?php endif; ?>
            <a class="article-more" href="<?=$url?>" aria-label="Читать: <?=$title?>">Читать статью <span aria-hidden="true">↗</span></a>
        </div>
    </article>
    <?php
}

function nwdAuthorProfileRender() {
    $profileArticles=array();
    try {
        $profileArticles=NwdAuthorBlog::recentForProfile();
    } catch (Throwable $e) {
        // The approved biography remains available if the journal is unavailable.
        nwdComponentDiagnosticReport('journal.profile_recent', null, $e);
    }
    nwdAuthorProfileRenderContent($profileArticles);
}

/** Pure render seam for the offline profile regression. */
function nwdAuthorProfileRenderContent(array $profileArticles) {
    require __DIR__.'/author_profile_content.php';
    $url='https://nwdelectricity.ru'.NwdAuthorBlog::PROFILE_URL;
    NwdAuthorBlog::jsonld(array(
        '@context'=>'https://schema.org',
        '@type'=>'ProfilePage',
        'url'=>$url,
        'mainEntity'=>array(
            '@type'=>'Person',
            '@id'=>$url.'#person',
            'name'=>'Бойков Николай Александрович',
            'alternateName'=>'Николай Бойков',
            'url'=>$url,
            'image'=>'https://nwdelectricity.ru/custom/energo/images/author-profile-portrait.webp',
            'jobTitle'=>'Директор ООО «Спецэнергоразвитие»',
            'worksFor'=>array('@type'=>'Organization','name'=>'ООО «Спецэнергоразвитие»','url'=>'https://nwdelectricity.ru/'),
            'alumniOf'=>array('@type'=>'CollegeOrUniversity','name'=>'Московский государственный строительный университет'),
            'sameAs'=>array('https://dzen.ru/nikolay_boykov')
        )
    ));
}
