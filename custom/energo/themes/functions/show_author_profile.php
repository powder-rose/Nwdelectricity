<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once ABSOLUTE_PATH.Custom::path('themes/editorial_pages.php');
if (!NwdEditorialPages::isAuthorProfile($this->diafan)) {
    return;
}
require_once ABSOLUTE_PATH.Custom::path('themes/author_blog.php');
require_once ABSOLUTE_PATH.Custom::path('themes/author_profile.php');
nwdAuthorProfileRender();
