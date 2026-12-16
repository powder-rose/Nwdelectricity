<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once ABSOLUTE_PATH.Custom::path('themes/document_library.php');
try {
    $library=NwdDocumentLibrary::listing(NwdDocumentLibrary::all(),$_GET);
    include ABSOLUTE_PATH.Custom::path('themes/library_content.php');
} catch (Throwable $e) {
    error_log('NWD library: '.get_class($e).' '.(int)$e->getCode());
    http_response_code(503);
    echo '<section class="container nwd-library-error"><h1>'.NwdDocumentLibrary::h(NwdDocumentLibrary::TITLE).'</h1><p>Не удалось загрузить библиотеку. Попробуйте обновить страницу.</p></section>';
}
