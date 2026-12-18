<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// Article form validation and normalized save/preview payload.
function panelForm(array $raw, array &$images, $preview = false) {
    $form=array();
    foreach (array('title'=>240,'slug'=>72,'category'=>80,'seoTitle'=>240,'seoDescription'=>500,'imageAlt'=>500,'image'=>200,'status'=>12,'content'=>300000) as $key=>$max) {
        if (!isset($raw[$key]) || !is_string($raw[$key]) || mb_strlen($raw[$key],'UTF-8')>$max) { panelFail('Проверьте поле «'.$key.'».'); }
        $form[$key]=trim($raw[$key]);
    }
    if (!in_array($form['status'],array('draft','published','scheduled'),true)) { panelFail('Неизвестный статус.'); }
    $form['scheduledAt'] = null;
    if ($form['status'] === 'scheduled') {
        $stamp = panelScheduleInstant($raw['scheduledAt'] ?? null);
        if (!$stamp && !$preview) { panelFail('Выберите дату и время публикации по Москве.'); }
        $form['scheduledAt'] = $stamp ? gmdate('c',$stamp) : null;
    }
    if ($form['slug'] !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$form['slug'])) { panelFail('Проверьте адрес статьи.'); }
    $images=array();
    if ($form['image'] !== '') {
        $id=panelImageId($form['image']);
        if (!$id) { panelFail('Выберите загруженную обложку.'); }
        $images[$id]=true;
    }
    $doc=panelUtf8Document($form['content']);
    // Do not change the digest of a save retry originating from a pre-library editor.
    if(strpos($form['content'],'data-nwd-id')!==false){panelDocumentIds($doc);}
    $html='';
    foreach ($doc->getElementsByTagName('body')->item(0)->childNodes as $node) { $html.=panelCleanNode($node,$images); }
    $form['content']=$html;
    if (!$preview && in_array($form['status'],array('published','scheduled'),true)) {
        if ($form['title']==='' || trim(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8')," \t\r\n\xc2\xa0")==='' || $form['seoTitle']==='' || $form['seoDescription']==='') { panelFail('Заполните заголовок, текст, SEO Title и SEO Description.'); }
        if ($form['image'] && !$form['imageAlt']) { panelFail('Добавьте описание обложки (Alt).'); }
    }
    return $form;
}

function panelSlug($title) {
    $ru=preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY);
    $en=explode(' ','a b v g d e e zh z i y k l m n o p r s t u f h c ch sh shch  y  e yu ya');
    $value=strtr(mb_strtolower($title,'UTF-8'),array_combine($ru,$en));
    return rtrim(substr(trim(preg_replace('/[^a-z0-9]+/','-',$value),'-'),0,72),'-') ?: 'statya';
}
