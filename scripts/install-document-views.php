<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$opts=getopt('',array('root:','install','check'));
$root=realpath($opts['root'] ?? dirname(__DIR__));
if (!$root || !is_file($root.'/config.php') || (isset($opts['install'])===isset($opts['check']))) {
    fwrite(STDERR,"Usage: php scripts/install-document-views.php --install|--check [--root=/path/to/site]\n");exit(1);
}
define('NWD_PANEL',true);define('ABSOLUTE_PATH',$root.'/');
require __DIR__.'/../redaktsiya/lib/db.php';
require __DIR__.'/../redaktsiya/lib/document_views.php';
try {
    if (isset($opts['install'])) { panelDocumentViewsInstall(); }
    panelDocumentViewsCheck();
    echo "DOCUMENT_VIEWS_DATABASE_OK\n";
} catch (Throwable $e) {
    fwrite(STDERR,'DOCUMENT_VIEWS_DATABASE_FAILED='.get_class($e).' ('.(int)$e->getCode().")\n");exit(1);
}
