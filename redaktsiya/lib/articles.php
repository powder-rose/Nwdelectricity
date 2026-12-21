<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }
require_once __DIR__.'/article_repository.php';
require_once __DIR__.'/diagnostics.php';

// Existing article service entry points are shared by API, scheduler and CLI.
function panelUuid() {
	$hex = bin2hex(random_bytes(16));
	return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
}

function panelArticleIdentifierValid($value) {
	return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value);
}

function panelRecord($row) {
	$item = json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
	$item['content'] = panelDocumentEditorHtml($item['content'],true);
	foreach (array('created','updated','published') as $key) {
		$stamp = $row[$key.'_at'];
		$item[$key.'At'] = $stamp ? gmdate('c',(int)$stamp) : null;
	}
	$item['id'] = $row['id'];
	$item['revision'] = (int)$row['revision'];
	$item['publicationSchedule'] = panelScheduleRecord(panelScheduleRow($row['id']));
	$item['scheduledAt'] = $item['publicationSchedule']['at'] ?? null;
	return $item;
}

function panelLoad($id, $lock = false) {
	$row = panelArticleFind($id, $lock);
	if (!$row) {
		panelFail('Статья не найдена.',404);
	}
	return $row;
}

// Read-only reconciliation for a creation whose HTTP response was lost.
// Never lookup by title/slug: only the original idempotency key is authoritative.
function panelArticleByRequest($requestId) {
	if (!panelArticleIdentifierValid($requestId)) {
		panelFail('Не указан идентификатор сохранения.');
	}
	$row = panelArticleFindByRequest($requestId);
	return $row ? panelRecord($row) : null;
}

function panelArticleList(array $query) {
	$status = isset($query['status']) ? $query['status'] : 'all';
	$sort = ($query['sort'] ?? '') === 'publication-asc' ? 'publication-asc' : 'publication-desc';
	$search = mb_substr((string)($query['q'] ?? ''),0,100);
	$page = panelArticleListPage($status, $sort, $search, $query['category'] ?? null, $query['page'] ?? 1);
	$rows = $page['rows'];
	foreach ($rows as &$row) {
		unset($row['sort_date']);
		$row['revision'] = (int)$row['revision'];
		$row['publicationSchedule'] = panelScheduleRecord($page['schedules'][$row['id']] ?? null);
		$row['scheduledAt'] = $row['publicationSchedule']['at'] ?? null;
		foreach (array('created','updated','published') as $key) {
			$row[$key.'At'] = $row[$key.'_at'] ? gmdate('c',(int)$row[$key.'_at']) : null;
			unset($row[$key.'_at']);
		}
	}
	unset($row);
	return array('articles'=>$rows,'categories'=>panelCategories(),'total'=>$page['total'],'pages'=>$page['pages'],'page'=>$page['page'],'pageSize'=>25,'status'=>$status,'search'=>$search,'sort'=>$sort);
}

// Respect existing CMS routes and alias history. Reclaim addresses only
// from deleted, never-published drafts in the same save transaction.
// Only a new article with an implicit slug may get a numeric suffix.
function panelArticleResolveSlug(array $form, $old, $id) {
	$base = $form['slug'] ?: ($old['slug'] ?? panelSlug($form['title']));
	$slug = $base;
	$suffix = 1;
	while (panelRouteTaken('articles/'.$slug,(int)($old['site_id'] ?? 0)) || !panelArticleClaimSlug($slug,$id)) {
		if ($old || $form['slug']) {
			panelFail('Такой адрес уже занят. Выберите другой.',409);
		}
		$tail = '-'.(++$suffix);
		$slug = rtrim(substr($base,0,72-strlen($tail)),'-').$tail;
	}
	return $slug;
}

function panelSave(array $input, $id = null, $delete = false) {
	$images = array();
	$form = null;
	if (!$delete) {
		if (!isset($input['form']) || !is_array($input['form'])) {
			panelFail('Не переданы поля статьи.');
		}
		$form = panelForm($input['form'],$images);
	}
	$key = $input['requestId'] ?? '';
	if (!$id && !panelArticleIdentifierValid($key)) {
		panelFail('Не указан идентификатор сохранения.');
	}

	// Serialize mutations with the same locks and ordering as the scheduler.
	try {
		$result = panelTransaction(function() use ($input,$id,$delete,$form,$images,$key) {
			$state = panelArticleLockState();
			if (!$state) {
				panelFail('Панель ещё не установлена.',503);
			}
			$digest = hash('sha256',panelJson($form));
			$old = null;
			if ($id) {
				$old = panelLoad($id,true);
				if ((int)($input['revision'] ?? 0) !== (int)$old['revision']) {
					panelFail('Статья уже изменена. Откройте актуальную версию в другой вкладке.',409);
				}
			} else {
				$retry = panelArticleFindByRequest($key,true);
				if ($retry) {
					if ((int)$retry['deleted'] || !hash_equals($retry['request_hash'],$digest)) {
						panelFail('Данные повторного сохранения изменились.',409);
					}
					return panelRecord($retry);
				}
				$id = panelUuid();
			}
			if ($delete) {
				$form = json_decode($old['payload'],true);
				$form['status'] = 'draft';
			}
			$schedule = panelScheduleNext($form,$old,$delete,$input);
			$form['slug'] = panelArticleResolveSlug($form,$old,$id);
			$imageIds = array_keys($images);
			foreach ($imageIds as $image) {
				if (!panelArticleImageExists($image)) {
					panelFail('Загруженное изображение не найдено.');
				}
			}
			$now = time();
			$published = $old['published_at'] ?? ($form['status'] === 'published' ? $now : null);
			$siteId = panelPublish($form,$old['site_id'] ?? null,$published,$state);
			panelArticleStore($id,$form,array(
				'siteId'=>$siteId,
				'updatedAt'=>$now,
				'publishedAt'=>$published,
				'deleted'=>$delete,
				'requestId'=>$key,
				'requestHash'=>$digest,
			), !$old);
			if (!$old || $old['slug'] !== $form['slug']) {
				panelArticleRememberSlug($form['slug'],$id);
			}
			panelScheduleStore($id,$schedule);
			panelArticleReplaceImages($id,$imageIds);
			if ($siteId) {
				panelRefreshJournal(panelArticleJournalId());
			}
			return $delete ? null : panelRecord(panelLoad($id));
		});
	} catch (Throwable $error) {
		// A thrown commit does not prove that the database rolled back.
		if (!($error instanceof PanelError) || $error->getCode() >= 500) {
			nwdComponentDiagnosticReport('articles.transaction', null, $error);
		}
		throw $error;
	}

	// Keep cache invalidation and schedule completion outside the transaction.
	// An unconfirmed HTTP response can still mean the record was committed.
	$operation = 'articles.post_commit_cache';
	try {
		$affectedId = $id ?: ($result['id'] ?? null);
		if ($affectedId) {
			if (panelArticleHasSitePage($affectedId)) {
				panelScheduleCache();
			}
			$operation = 'articles.post_commit_schedule';
			panelScheduleFinish($affectedId);
		}
		$operation = 'articles.post_commit_read';
		return $delete ? null : panelRecord(panelLoad($affectedId));
	} catch (Throwable $error) {
		nwdComponentDiagnosticReport($operation, null, $error);
		throw $error;
	}
}
