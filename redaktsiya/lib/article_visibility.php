<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// The blog uses the existing CMS publication scope (aliases a and s).
function panelArticleCmsTables() {
	return panelTable('panel_article').' a JOIN '.panelTable('site').' s ON s.id=a.site_id';
}

function panelArticleCmsWhere($language) {
	return "a.status='published' AND a.deleted=0 AND s.trash='0' AND s.act".(int)$language."='1'";
}

// Anonymous document access additionally needs a canonical route, no access
// restriction, and a publication interval containing the same request time.
function panelArticleDocumentScope($now) {
	panelDb();
	return array(
		'from' => panelArticleCmsTables().' JOIN '.panelTable('rewrite')." r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' AND r.rewrite=CONCAT('articles/',a.slug)",
		'where' => panelArticleCmsWhere(panelLanguage())." AND s.access='0' AND (s.date_start=0 OR s.date_start<=?) AND (s.date_finish=0 OR s.date_finish>=?) AND a.published_at<=?",
		'values' => array($now,$now,$now)
	);
}
