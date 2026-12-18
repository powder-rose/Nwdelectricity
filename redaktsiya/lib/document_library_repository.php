<?php
if (!defined('NWD_PANEL')) {
	http_response_code(404);
	exit;
}
require_once __DIR__.'/db.php';
require_once __DIR__.'/article_visibility.php';

/**
 * Public catalog queries share one request-time visibility scope. The cache
 * decides which IDs need payloads; the repository always checks visibility.
 */
final class NwdDocumentLibraryRepository {
	private const FIELDS = 'a.id,a.slug,a.title,a.published_at,a.revision,a.updated_at';
	private $scope;

	public function __construct($now) {
		$this->scope = panelArticleDocumentScope($now);
	}

	private function source() {
		return $this->scope['from'].' WHERE '.$this->scope['where'];
	}

	public function metadata() {
		return panelRows(
			'SELECT '.self::FIELDS.' FROM '.$this->source().' ORDER BY a.published_at DESC,a.id',
			$this->scope['values']
		);
	}

	public function payloads(array $ids) {
		if (!$ids) {
			return array();
		}
		return panelRows(
			'SELECT '.self::FIELDS.',a.payload FROM '.$this->source().' AND a.id IN ('.
			implode(',',array_fill(0,count($ids),'?')).')',
			array_merge($this->scope['values'],$ids)
		);
	}
}
