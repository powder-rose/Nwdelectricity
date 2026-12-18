<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('NWD_PANEL', true);
require __DIR__.'/../redaktsiya/lib/db.php';
require __DIR__.'/../redaktsiya/lib/content.php';
require __DIR__.'/../redaktsiya/lib/scheduling.php';
require __DIR__.'/../redaktsiya/lib/api_routes.php';

// The actual form and HTML adapters, without database access or publication.
$checks = 0;
function formCheck($condition, $message) {
	global $checks;
	if (!$condition) { throw new RuntimeException($message); }
	$checks++;
}
function formReject(array $raw, $message) {
	try {
		$images = array();
		panelForm($raw,$images);
	} catch (PanelError $error) {
		formCheck($error->getCode() === 400 && $error->getMessage() === $message, 'validation error contract: '.$message);
		return;
	}
	throw new RuntimeException('Invalid form accepted: '.$message);
}

$legacy = '<section data-nwd-document="1" data-title="Инструкция"><p>Текст</p></section>';
$raw = array('title'=>' Черновик ','slug'=>'','category'=>'','seoTitle'=>'','seoDescription'=>'',
	'imageAlt'=>'','image'=>'','status'=>'draft','content'=>$legacy);
$images = array('stale'=>true);
$form = panelForm($raw,$images);
formCheck($form['title'] === 'Черновик' && $form['scheduledAt'] === null && $images === array(), 'draft normalization and image reset');
formCheck($form['content'] === $legacy, 'legacy creation without ID keeps its old payload');
// Fixed canonical legacy payload, not a hash calculated from a second call to panelForm.
formCheck(hash('sha256',panelJson($form)) === '2c57316a68440056f0a5c83cd410bd94620c0609248b5ec3fc376b3c6024cd96', 'existing request hash');
$stable = str_repeat('a',32);
$explicit = str_replace('data-nwd-document="1"','data-nwd-document="1" data-nwd-id="'.$stable.'"',$legacy);
$withId = panelForm(array_merge($raw,array('content'=>$explicit)),$images);
formCheck($withId['content'] === $explicit, 'explicit stable ID retained');
$repeated = panelForm(array_merge($raw,array('content'=>$explicit.$explicit)),$images);
$ids = panelDocumentNodes(panelUtf8Document($repeated['content']));
formCheck(count($ids) === 2 && $ids[0]->getAttribute('data-nwd-id') === $stable
	&& preg_match('/^[a-f0-9]{32}$/D',$ids[1]->getAttribute('data-nwd-id'))
	&& $ids[1]->getAttribute('data-nwd-id') !== $stable, 'duplicate explicit IDs stay distinct');
formCheck(panelForm(array_merge($raw,array('content'=>$explicit.$explicit)),$images) === $repeated, 'repeat normalization is deterministic');

$cover = str_repeat('1',32);
$body = str_repeat('2',32);
$coverUrl = '/redaktsiya/image.php?id='.$cover;
$bodyUrl = '/redaktsiya/image.php?id='.$body;
$html = '<h1>Заголовок</h1><p><a href="javascript:alert(1)">Текст</a></p><script>unsafe()</script>'
	.'<img src="'.$coverUrl.'" alt="Обложка"><img src="'.$bodyUrl.'" alt="Фото"><img src="https://example.invalid/x.png">';
$ready = array_merge($raw,array('status'=>'published','seoTitle'=>' SEO ','seoDescription'=>' Описание ',
	'image'=>$coverUrl,'imageAlt'=>' Обложка ','content'=>$html));
$published = panelForm($ready,$images);
formCheck($published['content'] === '<h2>Заголовок</h2><p>Текст</p><img src="'.$coverUrl.'" alt="Обложка" loading="lazy"><img src="'.$bodyUrl.'" alt="Фото" loading="lazy">', 'sanitized publication HTML');
formCheck(array_keys($images) === array($cover,$body) && $published['imageAlt'] === 'Обложка', 'deduplicated cover and inline images');
formCheck($published['seoTitle'] === 'SEO' && $published['seoDescription'] === 'Описание', 'SEO trimming');
formReject(array_merge($raw,array('title'=>array())), 'Проверьте поле «title».');
formReject(array_merge($raw,array('title'=>str_repeat('Я',241))), 'Проверьте поле «title».');
formReject(array_merge($raw,array('status'=>'unknown')), 'Неизвестный статус.');
formReject(array_merge($raw,array('slug'=>'Некорректный адрес')), 'Проверьте адрес статьи.');
formReject(array_merge($raw,array('image'=>'https://example.invalid/x.png')), 'Выберите загруженную обложку.');
formReject(array_merge($raw,array('status'=>'published')), 'Заполните заголовок, текст, SEO Title и SEO Description.');
formReject(array_merge($ready,array('imageAlt'=>'')), 'Добавьте описание обложки (Alt).');
formReject(array_merge($ready,array('content'=>'<p>&nbsp;</p>')), 'Заполните заголовок, текст, SEO Title и SEO Description.');
$scheduled = array_merge($ready,array('status'=>'scheduled','scheduledAt'=>'2030-01-02T03:04:05+03:00'));
formCheck(panelForm($scheduled,$images)['scheduledAt'] === '2030-01-02T00:04:05+00:00', 'scheduled time normalized to UTC');
formReject(array_merge($scheduled,array('scheduledAt'=>'2030-02-31T12:00:00+03:00')), 'Выберите дату и время публикации по Москве.');
$preview = array_merge($raw,array('title'=>'','status'=>'scheduled'));
formCheck(panelForm($preview,$images,true)['scheduledAt'] === null, 'preview does not require schedule or publication fields');
$response = panelApiDispatch('POST',array('resource'=>'articles','id'=>'preview'),$preview);
formCheck(array_keys($response) === array('html') && strpos($response['html'],'Статья без названия') !== false
	&& strpos($response['html'],'data-document-access="editor"') !== false, 'existing preview response and editor permission');
formCheck(panelSlug('Ёлка и щит') === 'elka-i-shchit' && panelSlug('!!!') === 'statya'
	&& panelSlug(str_repeat('а',80)) === str_repeat('a',72), 'implicit slug transliteration, fallback and length');

echo 'ARTICLE_FORM_OK='.$checks.PHP_EOL;
