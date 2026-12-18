<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }

require_once dirname(__DIR__).'/about-form.php';
if (!empty($result['text'])) {
    echo $result['text'];
    return;
}
$fields = nwdAboutFields($result['rows'] ?? array());
if (!$fields || (int)($result['site_id'] ?? 0) !== 27) {
    // Refuse to invent field IDs or omit required fields when CMS configuration changes.
    echo '<p class="nform-fallback">Для консультации свяжитесь с нами по телефону или электронной почте.</p>';
    return;
}
$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$instance = uniqid('nwd_about_', false);
$field = function ($type, $label, $placeholder, $autocomplete = '') use ($fields, $escape, $instance, $result) {
    $param = $fields[$type];
    $id = (int)$param['id'];
    $key = 'p'.$id;
    $required = $type === 'phone';
    $attrs = ' id="'.$instance.'_'.$key.'" name="'.$key.'" placeholder="'.$escape($placeholder).'"'
        .($required ? ' required' : '').($autocomplete !== '' ? ' autocomplete="'.$autocomplete.'"' : '');
    echo '<div class="nform-field"><label>'.$escape($label).($required ? ' *' : '');
    if ($type === 'textarea') {
        echo '<textarea'.$attrs.' rows="3" maxlength="4000"></textarea>';
    } else {
        $htmlType = $type === 'phone' ? 'tel' : $type;
        echo '<input'.$attrs.' type="'.$htmlType.'"'.($type === 'phone' ? ' inputmode="tel" maxlength="40"' : '').'>';
    }
    echo '</label><span class="errors error_'.$key.'" role="alert"'
        .(empty($result['error_'.$key]) ? ' style="display:none"></span>' : '>'.$escape($result['error_'.$key]).'</span>').'</div>';
};
?>
<form id="nwd-about-form" method="POST" enctype="multipart/form-data" action="" class="ajax">
    <h3>Получить коммерческое предложение</h3>
    <input type="hidden" name="module" value="feedback">
    <input type="hidden" name="action" value="add">
    <input type="hidden" name="form_tag" value="<?php echo $escape($result['form_tag']); ?>">
    <input type="hidden" name="site_id" value="27">
    <input type="hidden" name="add_c" value="4l">
    <input type="hidden" name="nwd_request_id" value="<?php echo bin2hex(random_bytes(16)); ?>">
    <input type="hidden" name="tmpcode" value="<?php echo md5(mt_rand(0, 9999)); ?>">
    <div class="nformrow">
        <?php $field('text', 'Имя', 'Как к вам обращаться', 'given-name'); ?>
        <?php $field('phone', 'Телефон', '+7 (___) ___-__-__', 'tel'); ?>
    </div>
    <?php $field('email', 'Электронная почта', 'mail@company.ru', 'email'); ?>
    <label>Интересующая услуга
        <select id="nwd-about-service" name="nwd_about_service">
            <option value="">Выберите направление</option>
            <?php foreach (nwdAboutServices() as $key => $label) { ?>
                <option value="<?php echo $escape($key); ?>"><?php echo $escape($label); ?></option>
            <?php } ?>
        </select>
    </label>
    <?php $field('textarea', 'Комментарий', 'Расскажите о вашем объекте и задаче'); ?>
    <?php if (!empty($result['captcha'])) { echo $result['captcha']; } ?>
    <label class="nconsent"><input type="checkbox" name="nwd_consent" value="1" required><span>Даю согласие на обработку персональных данных в соответствии с <a href="/privacy/" target="_blank" rel="noopener">политикой конфиденциальности</a>.</span></label>
    <button type="submit" class="nbtn nlight">Получить коммерческое предложение <span class="narr" aria-hidden="true">↗</span></button>
    <p class="errors error_nwd_consent" role="alert" style="display:none"></p>
    <p class="errors error" role="alert"<?php if (empty($result['error'])) { echo ' style="display:none"'; } ?>><?php echo $escape($result['error'] ?? ''); ?></p>
</form>
