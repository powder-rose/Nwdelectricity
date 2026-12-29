<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once ABSOLUTE_PATH.'custom/energo/modules/feedback/service-form-view.php';
nwdRenderServiceForm($result, 'instrument-transformer');
