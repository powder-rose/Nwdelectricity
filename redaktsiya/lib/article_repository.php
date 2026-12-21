<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }

// Persistence only. The caller owns authorization and transaction boundaries.
function panelArticleFind($id, $lock = false) {
	return panelRow('SELECT * FROM '.panelTable('panel_article').' WHERE id=? AND deleted=0'.($lock ? ' FOR UPDATE' : ''), array($id));
}

// Creation retries must also see deleted records; public recovery must not.
function panelArticleFindByRequest($requestId, $includeDeleted = false) {
	return panelRow('SELECT * FROM '.panelTable('panel_article').' WHERE request_id=?'.($includeDeleted ? '' : ' AND deleted=0'), array($requestId));
}

function panelCategories() {
	return array_column(panelRows('SELECT DISTINCT category FROM '.panelTable('panel_article')." WHERE deleted=0 AND category<>'' ORDER BY category"), 'category');
}

function panelArticleListPage($status, $sort, $search, $category, $requestedPage) {
	$table = panelTable('panel_article');
	$schedule = panelTable('panel_schedule');
	$where = 'a.deleted=0';
	$params = array();
	if (in_array($status, array('draft','published','scheduled'), true)) {
		$where .= ' AND a.status=?';
		$params[] = $status;
	}
	if ($search !== '') {
		$where .= " AND (LOCATE(?,a.title)>0 OR LOCATE(?,a.category)>0)";
		$params[] = $search;
		$params[] = $search;
	}
	if (!empty($category)) {
		$where .= ' AND a.category=?';
		$params[] = $category;
	}
	$total = (int)panelRow("SELECT COUNT(*) AS n FROM $table a WHERE $where", $params)['n'];
	$pages = max(1, (int)ceil($total/25));
	$page = max(1, min($pages, (int)$requestedPage));
	$direction = $sort === 'publication-asc' ? 'ASC' : 'DESC';
	$sortDate = $status === 'draft'
		? 'NULLIF(a.created_at,0)'
		: "CASE WHEN a.status='scheduled' THEN NULLIF(s.scheduled_at,0) WHEN a.status='published' THEN NULLIF(a.published_at,0) ELSE NULL END";
	// The schedule is already joined for sorting. Fetch its display fields in
	// the same query instead of loading each article's schedule separately.
	$scheduleFields = array('token','state','scheduled_at','created_at','started_at','finished_at','error');
	$scheduleColumns = implode(',', array_map(function ($field) {
		return 's.'.$field.' AS schedule_'.$field;
	}, $scheduleFields));
	$sql = "SELECT a.id,a.title,a.slug,a.category,a.status,a.revision,a.created_at,a.updated_at,a.published_at,
		JSON_UNQUOTE(JSON_EXTRACT(a.payload,'$.image')) AS image,
		JSON_UNQUOTE(JSON_EXTRACT(a.payload,'$.imageAlt')) AS imageAlt,
		$sortDate AS sort_date, $scheduleColumns
		FROM $table a LEFT JOIN $schedule s ON s.article_id=a.id
		WHERE $where ORDER BY sort_date IS NULL,sort_date $direction,a.created_at DESC,a.id
		LIMIT 25 OFFSET ".(($page-1)*25);
	$rows = panelRows($sql, $params);
	$schedules = array();
	foreach ($rows as &$row) {
		$record = array();
		foreach ($scheduleFields as $field) {
			$record[$field] = $row['schedule_'.$field];
			unset($row['schedule_'.$field]);
		}
		// A missing joined row has a NULL token; real schedule tokens are NOT NULL.
		if ($record['token'] !== null) {
			$schedules[$row['id']] = $record;
		}
	}
	unset($row);
	return array('rows'=>$rows, 'total'=>$total, 'pages'=>$pages, 'page'=>$page, 'schedules'=>$schedules);
}

function panelArticleLockState() {
	return panelRow('SELECT journal_id FROM '.panelTable('panel_state').' WHERE id=1 FOR UPDATE');
}

function panelArticleJournalId() {
	return panelRow('SELECT journal_id FROM '.panelTable('panel_state').' WHERE id=1')['journal_id'];
}

// Claim only the requested address, under the caller's panel_state lock and
// transaction. Never reclaim a live article or an address of a page that
// was published (or is linked to DIAFAN), even if it is now soft-deleted.
function panelArticleClaimSlug($slug, $id) {
	$aliases = panelTable('panel_slug');
	$articles = panelTable('panel_article');
	$fields = 'id,slug,status,deleted,site_id,published_at';
	$alias = panelRow("SELECT article_id FROM $aliases WHERE slug=? FOR UPDATE",array($slug));
	$current = panelRow("SELECT $fields FROM $articles WHERE slug=? FOR UPDATE",array($slug));
	// Inconsistent ownership is not proof that the address is safe to reuse.
	if ($alias && $current && $alias['article_id'] !== $current['id']) {
		return false;
	}
	$ownerId = $alias ? $alias['article_id'] : ($current['id'] ?? null);
	if ($ownerId === null || $ownerId === $id) {
		return true;
	}
	$owner = $current ?: panelRow("SELECT $fields FROM $articles WHERE id=? FOR UPDATE",array($ownerId));
	if (!$owner || (int)$owner['deleted'] !== 1 || $owner['status'] !== 'draft'
		|| $owner['site_id'] !== null || $owner['published_at'] !== null) {
		return false;
	}

	if ($current) {
		// Preserve the deleted row and its request identity/payload. The
		// technical slug cannot be entered through the article form.
		$archive = '~deleted-'.$ownerId;
		panelQuery("UPDATE $articles SET slug=? WHERE id=? AND slug=?",array($archive,$ownerId,$slug));
	}
	if ($alias) {
		panelQuery("DELETE FROM $aliases WHERE slug=? AND article_id=?",array($slug,$ownerId));
	}
	// The caller will store the new owner and remember the address before
	// committing. Any subsequent failure rolls back both operations above.
	return true;
}

function panelArticleImageExists($id) {
	return (bool)panelRow('SELECT id FROM '.panelTable('panel_image').' WHERE id=?', array($id));
}

// A successful insert records the original request hash before slug resolution.
// Updates must never change creation identity or request identity.
function panelArticleStore($id, array $form, array $meta, $isNew) {
	$table = panelTable('panel_article');
	$fields = 'payload=?,title=?,category=?,slug=?,status=?,site_id=?,updated_at=?,published_at=?';
	$values = array(panelJson($form), $form['title'], $form['category'], $form['slug'], $form['status'], $meta['siteId'], $meta['updatedAt'], $meta['publishedAt']);
	if ($isNew) {
		panelQuery("INSERT INTO $table SET $fields,revision=1,id=?,request_id=?,request_hash=?,created_at=?",
			array_merge($values, array($id,$meta['requestId'],$meta['requestHash'],$meta['updatedAt'])));
	} else {
		panelQuery("UPDATE $table SET $fields,revision=revision+1,deleted=? WHERE id=?",
			array_merge($values, array((int)$meta['deleted'],$id)));
	}
}

function panelArticleRememberSlug($slug, $id) {
	$table = panelTable('panel_slug');
	if (!panelRow("SELECT 1 FROM $table WHERE slug=?", array($slug))) {
		panelQuery("INSERT INTO $table (slug,article_id) VALUES (?,?)", array($slug,$id));
	}
}

function panelArticleReplaceImages($id, array $imageIds) {
	$table = panelTable('panel_image_ref');
	panelQuery("DELETE FROM $table WHERE article_id=?", array($id));
	foreach ($imageIds as $image) {
		panelQuery("INSERT INTO $table VALUES (?,?)", array($image,$id));
	}
}

// Deliberately includes a soft-deleted article: deleting a published page
// still requires cache invalidation after commit.
function panelArticleHasSitePage($id) {
	$row = panelRow('SELECT site_id FROM '.panelTable('panel_article').' WHERE id=?', array($id));
	return $row && $row['site_id'];
}
