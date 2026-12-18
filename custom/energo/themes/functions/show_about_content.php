<?php
/** Render only the native About route using the approved content template. */
if (!defined('DIAFAN')) { exit; }

require_once ABSOLUTE_PATH . Custom::path('themes/editorial_pages.php');
if (NwdEditorialPages::isAbout($this->diafan)) {
    require ABSOLUTE_PATH . Custom::path('themes/about_content.php');
} else {
    echo $this->get_function_in_theme('<insert name="show_text">');
}
