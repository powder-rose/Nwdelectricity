<?php
if (!defined('NWD_PANEL')) { http_response_code(404); exit; }
const NWD_DOCUMENT_VIEW_WINDOW_SECONDS=1800;

function panelDocumentViewsPair($value) {
    if (!is_array($value) || !is_string($value['article'] ?? null) || !is_string($value['document'] ?? null)
        || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$value['article'])
        || !preg_match('/^[a-f0-9]{32}$/D',$value['document'])) {
        panelFail('Invalid document identity',400);
    }
    return array('article'=>$value['article'],'document'=>$value['document']);
}
function panelDocumentViewsInput($value) {
    if (!is_array($value)) { panelFail('Invalid request',400); }
    if (($value['action'] ?? '')==='counts') {
        $items=$value['documents'] ?? null;
        if (!is_array($items) || count($items)<1 || count($items)>50) { panelFail('Invalid document batch',400); }
        $pairs=array();
        foreach ($items as $item) {
            $pair=panelDocumentViewsPair($item);
            $pairs[$pair['article'].':'.$pair['document']]=$pair;
        }
        return array('action'=>'counts','documents'=>$pairs);
    }
    if (($value['action'] ?? '')==='open') {
        $pair=panelDocumentViewsPair($value);
        if (!is_string($value['event'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D',$value['event'])) { panelFail('Invalid event',400); }
        if (!is_string($value['viewer'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D',$value['viewer'])) { panelFail('Invalid viewer',400); }
        return $pair+array('action'=>'open','event'=>$value['event'],'viewer'=>$value['viewer']);
    }
    panelFail('Invalid action',400);
}
function panelDocumentViewsDefinitions() {
    return array(
        'panel_document_view_total'=>'article_id CHAR(36) NOT NULL, document_id BINARY(16) NOT NULL, views BIGINT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(article_id,document_id)',
        'panel_document_view_event'=>'event_id BINARY(16) PRIMARY KEY, created_at INT UNSIGNED NOT NULL, KEY recent(created_at)',
        'panel_document_view_window'=>'viewer_document BINARY(32) PRIMARY KEY, counted_at INT UNSIGNED NOT NULL, KEY recent(counted_at)'
    );
}
function panelDocumentViewsInstall() {
    if (PHP_SAPI!=='cli') { panelFail('CLI only',403); }
    panelDb();
    foreach (panelDocumentViewsDefinitions() as $name=>$definition) {
        panelDb()->query('CREATE TABLE IF NOT EXISTS '.panelTable($name)." ($definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}
function panelDocumentViewsCheck() {
    panelDb();
    foreach (panelDocumentViewsDefinitions() as $name=>$definition) {
        $row=panelRow('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',array(DB_PREFIX.$name));
        if (!$row || strtoupper($row['engine'])!=='INNODB') { throw new RuntimeException('Missing InnoDB table: '.$name); }
        $indexes=panelRows("SELECT COLUMN_NAME AS name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",array(DB_PREFIX.$name));
        $expected=array(
            'panel_document_view_total'=>array('article_id','document_id'),
            'panel_document_view_event'=>array('event_id'),
            'panel_document_view_window'=>array('viewer_document')
        )[$name];
        if (array_column($indexes,'name')!==$expected) { throw new RuntimeException('Invalid primary key: '.$name); }
    }
    panelQuery('SELECT article_id,document_id,views FROM '.panelTable('panel_document_view_total').' LIMIT 0');
    panelQuery('SELECT event_id,created_at FROM '.panelTable('panel_document_view_event').' LIMIT 0');
    panelQuery('SELECT viewer_document,counted_at FROM '.panelTable('panel_document_view_window').' LIMIT 0');
}
function panelDocumentViewsPublicSource() {
    panelDb();
    require_once ABSOLUTE_PATH.'custom/energo/themes/author_blog.php';
    return NwdAuthorBlog::tables()." JOIN ".panelTable('rewrite')." r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' AND r.rewrite=CONCAT('articles/',a.slug)";
}
function panelDocumentViewsPublicWhere() {
    return NwdAuthorBlog::visible()." AND s.access='0' AND (s.date_start=0 OR s.date_start<=?) AND (s.date_finish=0 OR s.date_finish>=?) AND a.published_at<=?";
}
function panelDocumentViewsContains($html,$document) {
    foreach (panelDocumentIds(panelUtf8Document(panelRestoreUtf8Html($html))) as $node) {
        if ($node->getAttribute('data-nwd-id')===$document) { return true; }
    }
    return false;
}
function panelDocumentViewsIsPublic(array $pair,$now) {
    $source=panelDocumentViewsPublicSource();
    $row=panelRow('SELECT a.payload FROM '.$source.' WHERE '.panelDocumentViewsPublicWhere().' AND a.id=? LIMIT 1',array($now,$now,$now,$pair['article']));
    if (!$row) { return false; }
    $form=json_decode($row['payload'],true);
    return is_array($form) && is_string($form['content'] ?? null) && panelDocumentViewsContains($form['content'],$pair['document']);
}
function panelDocumentViewsCounts(array $pairs,$now) {
    $source=panelDocumentViewsPublicSource();
    $counts=array_fill_keys(array_keys($pairs),0);
    $conditions=array();$values=array($now,$now,$now);
    foreach ($pairs as $pair) {
        $conditions[]='(v.article_id=? AND v.document_id=UNHEX(?))';
        $values[]=$pair['article'];$values[]=$pair['document'];
    }
    $rows=panelRows('SELECT v.article_id,LOWER(HEX(v.document_id)) AS document_id,v.views FROM '.$source.' JOIN '.panelTable('panel_document_view_total').' v ON v.article_id=a.id WHERE '.panelDocumentViewsPublicWhere().' AND ('.implode(' OR ',$conditions).')',$values);
    foreach ($rows as $row) {
        $key=$row['article_id'].':'.$row['document_id'];
        if (isset($counts[$key])) { $counts[$key]=(int)$row['views']; }
    }
    return $counts;
}
// The token is only used for a document-scoped digest. Do not retain the raw
// browser ID, a cross-document visitor identifier, IP addresses or user agents.
function panelDocumentViewsWindowKey(array $event) {
    return hash('sha256',$event['article'].':'.$event['document'].':'.$event['viewer']);
}
// Both the transport event and a rolling viewer/document cooldown are claimed
// inside one InnoDB transaction, including concurrent requests from other tabs.
function panelDocumentViewsIncrement(array $event,$now) {
    panelDb();
    return panelTransaction(function() use ($event,$now) {
        $insert=panelQuery('INSERT IGNORE INTO '.panelTable('panel_document_view_event').' (event_id,created_at) VALUES (UNHEX(?),?)',array($event['event'],$now));
        if ($insert->affected_rows===1) {
            // MySQL reports 1 for the inserted row, 2 for a changed existing row,
            // and 0 for an unchanged existing row. panelDb uses default mysqli flags.
            // Suppressed openings leave counted_at untouched: no sliding extension.
            $claim=panelQuery('INSERT INTO '.panelTable('panel_document_view_window').' (viewer_document,counted_at) VALUES (UNHEX(?),?) ON DUPLICATE KEY UPDATE counted_at=IF(counted_at<=?,VALUES(counted_at),counted_at)',array(
                panelDocumentViewsWindowKey($event),$now,$now-NWD_DOCUMENT_VIEW_WINDOW_SECONDS
            ));
            if ($claim->affected_rows>0) {
                panelQuery('INSERT INTO '.panelTable('panel_document_view_total').' (article_id,document_id,views) VALUES (?,UNHEX(?),1) ON DUPLICATE KEY UPDATE views=views+1',array($event['article'],$event['document']));
            }
        }
        $row=panelRow('SELECT views FROM '.panelTable('panel_document_view_total').' WHERE article_id=? AND document_id=UNHEX(?)',array($event['article'],$event['document']));
        return (int)($row['views'] ?? 0);
    });
}
function panelDocumentViewsCleanup($now) {
    panelQuery('DELETE FROM '.panelTable('panel_document_view_event').' WHERE created_at<? ORDER BY created_at LIMIT 500',array($now-172800));
    panelQuery('DELETE FROM '.panelTable('panel_document_view_window').' WHERE counted_at<=? ORDER BY counted_at LIMIT 500',array($now-NWD_DOCUMENT_VIEW_WINDOW_SECONDS));
}
