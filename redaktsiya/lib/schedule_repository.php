<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }
require_once __DIR__.'/article_repository.php';

// Schedule persistence only. The caller owns transaction boundaries,
// status/token validation, publication, cache invalidation and diagnostics.
function panelScheduleRow($id) {
    return panelRow('SELECT * FROM '.panelTable('panel_schedule').' WHERE article_id=?', array($id));
}

function panelScheduleStore($id, $schedule) {
    if (!$schedule) { return; }
    panelQuery('INSERT INTO '.panelTable('panel_schedule').' (article_id,token,scheduled_at,state,created_at,started_at,finished_at,error) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE token=VALUES(token),scheduled_at=VALUES(scheduled_at),state=VALUES(state),created_at=VALUES(created_at),started_at=VALUES(started_at),finished_at=VALUES(finished_at),error=VALUES(error)',
        array($id,$schedule['token'],$schedule['scheduled_at'],$schedule['state'],$schedule['created_at'],$schedule['started_at'],$schedule['finished_at'],$schedule['error']));
}

function panelSchedulePendingRows($id = null) {
	$where = $id ? ' AND s.article_id=?' : '';
	return panelRows('SELECT s.article_id,s.token FROM '.panelTable('panel_schedule').' s JOIN '.panelTable('panel_article')." a ON a.id=s.article_id WHERE s.state='publishing' AND a.status='published' AND a.deleted=0".$where,$id ? array($id) : array());
}

function panelScheduleListRows() {
	return panelRows('SELECT a.id,a.title,a.slug,a.category,a.status,a.revision,a.updated_at,s.token,s.state,s.scheduled_at,s.created_at,s.started_at,s.finished_at,s.error FROM '.panelTable('panel_schedule').' s JOIN '.panelTable('panel_article').' a ON a.id=s.article_id WHERE a.deleted=0 ORDER BY s.scheduled_at,a.id');
}

function panelScheduleWorkerRow() {
	return panelRow('SELECT checked_at,error FROM '.panelTable('panel_schedule_worker').' WHERE id=1');
}

function panelScheduleDueRows($now) {
	return panelRows('SELECT s.article_id,s.token FROM '.panelTable('panel_schedule').' s JOIN '.panelTable('panel_article')." a ON a.id=s.article_id WHERE s.state='scheduled' AND a.status='scheduled' AND a.deleted=0 AND s.scheduled_at<=? ORDER BY s.scheduled_at,s.article_id LIMIT 100",array($now));
}

// Keep the original panel_state -> panel_article lock order and projections.
// These helpers must only be called inside the service transaction.
function panelScheduleLockForSettle($id) {
	panelRow('SELECT id FROM '.panelTable('panel_state').' WHERE id=1 FOR UPDATE');
	$row = panelRow('SELECT status,deleted FROM '.panelTable('panel_article').' WHERE id=? FOR UPDATE',array($id));
	return array($row,panelScheduleRow($id));
}

function panelScheduleLockForPublish($id) {
	$state = panelArticleLockState();
	$row = panelRow('SELECT * FROM '.panelTable('panel_article').' WHERE id=? FOR UPDATE',array($id));
	return array($state,$row,panelScheduleRow($id));
}

function panelScheduleLockForFailure($id) {
	panelRow('SELECT id FROM '.panelTable('panel_state').' WHERE id=1 FOR UPDATE');
	panelRow('SELECT id FROM '.panelTable('panel_article').' WHERE id=? FOR UPDATE',array($id));
}

function panelScheduleUpdateResult($id,$token,$state,$now,$error) {
	panelQuery('UPDATE '.panelTable('panel_schedule').' SET state=?,finished_at=?,error=? WHERE article_id=? AND token=?',array($state,$now,$error,$id,$token));
}

function panelScheduleUpdatePublishedArticle($id,$payload,$siteId,$date,$now) {
	panelQuery('UPDATE '.panelTable('panel_article')." SET payload=?,status='published',site_id=?,published_at=?,updated_at=?,revision=revision+1 WHERE id=?",array($payload,$siteId,$date,$now,$id));
}

function panelScheduleMarkPublishing($id,$token,$now) {
	panelQuery('UPDATE '.panelTable('panel_schedule')." SET state='publishing',started_at=?,finished_at=NULL,error='' WHERE article_id=? AND token=?",array($now,$id,$token));
}

function panelScheduleMarkError($id,$token,$now,$message) {
	panelQuery('UPDATE '.panelTable('panel_schedule')." SET state='error',finished_at=?,error=? WHERE article_id=? AND token=? AND state IN ('scheduled','publishing')",array($now,$message,$id,$token));
}
