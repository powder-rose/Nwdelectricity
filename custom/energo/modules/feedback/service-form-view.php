<?php
if (!defined('DIAFAN')) { http_response_code(404); exit; }
require_once __DIR__.'/service-registry.php';

/** Shared markup; the existing service adapters remain the source of form copy and field contracts. */
function nwdRenderServiceForm($result, $mode)
{
    $prefixes = array(
        'phase-neutral'=>'fn_',
        'rcd'=>'fn_',
        'power-tools'=>'fn_',
        'laboratory'=>'etl_',
        'insulation'=>'ins_',
        'grounding'=>'grd_',
        'breakers'=>'bkr_',
        'cables'=>'cbl_',
        'commissioning'=>'cmi_',
        'tehotchet'=>'trp_',
        'continuity'=>'ctn_',
        'lightning'=>'lgt_',
        'cablefault'=>'cfl_',
        'avr'=>'avr_',
        'relay'=>'relay_',
        'phasing'=>'phasing_',
        'thermal'=>'thermal_',
        'single-line'=>'sls_',
        'registration-etl'=>'reg_',
        'illumination'=>'ill_',
        'industrial'=>'ind_',
        'cable-repair'=>'cr_',
        'grounding-passport'=>'gp_',
        'soil-resistivity'=>'sr_',
        'protection-operation'=>'po_',
        'phasing-ru'=>'pru_',
        'occupational-safety'=>'os_',
        'fire-safety'=>'fs_',
        'grounding-loop'=>'gl_',
        'touch-step-voltage'=>'tsv_',
        'paper-insulated-cable'=>'bpi_',
        'xlpe-cable'=>'xlpe_',
        'mobile-hv-lab'=>'hv_',
        'hv-testing'=>'hvtest_',
        'power-transformer'=>'ptr_',
        'instrument-transformer'=>'it_',
        'hv-fuse'=>'hvf_',
        'oil-breaker'=>'ocb_',
        'capacitor-testing'=>'cap_',
        'tubular-arrester'=>'ta_',
        'power-quality'=>'pq_',
        'sks-testing'=>'sks_',
    );
    $service = nwdFeedbackResolveService($mode);
    if ($service === null || !isset($prefixes[$mode])) {
        throw new LogicException('Unknown service form');
    }
    $copy = nwdFeedbackServiceCopy($service);
    $fields = nwdFeedbackServiceFields($result['rows'] ?? array());
    $escape = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    if (count($fields)!==4 || (int)$result['site_id']!==27 || !empty($result['text'])) {
        echo '<p role="alert">'.$escape($copy['errors']['failure']).'</p>';
        return;
    }
    $instance = uniqid($prefixes[$mode]);
    $legacy = in_array($mode, array('phase-neutral','rcd','power-tools'), true);
?>
<form method="post" action="" class="fn-form ajax" novalidate data-fn-form>
<input type="hidden" name="module" value="feedback"><input type="hidden" name="action" value="add">
<input type="hidden" name="site_id" value="27"><input type="hidden" name="form_tag" value="<?= $escape($result['form_tag']) ?>">
<input type="hidden" name="add_c" value="4l"><input type="hidden" name="nwd_service" value="<?= $escape($mode) ?>">
<input type="hidden" name="nwd_request_id" value="<?= bin2hex(random_bytes(16)) ?>"><input type="hidden" name="nwd_attribution" value="{}">
<input type="hidden" name="tmpcode" value="<?= bin2hex(random_bytes(16)) ?>">
<?php foreach (array('name','phone','email','textarea') as $index=>$type) {
    if (in_array($mode, array('registration-etl','cable-repair','occupational-safety'), true) && $type==='textarea') {
        $taskId=$instance.'_task';
        $taskName=$mode==='occupational-safety'?'nwd_os_task':($mode==='cable-repair'?'nwd_cable_repair_task':'nwd_registration_task');
        $taskLabel=$mode==='cable-repair'?'Вид работ':'Ваша задача';
        $taskPrompt=$mode==='registration-etl'?'Выберите задачу':'Выберите вариант';
        echo '<div class="fn-form__field fn-form__field--task"><label for="'.$taskId.'">'.$taskLabel.'</label><select id="'.$taskId.'" name="'.$taskName.'" aria-describedby="'.$taskId.'_error"><option value="">'.$taskPrompt.'</option>';
        foreach ($copy['tasks'] as $task) { echo '<option value="'.$escape($task).'">'.$escape($task).'</option>'; }
        echo '</select><span id="'.$taskId.'_error" class="errors error_'.$taskName.'" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='grounding-loop' && $type==='textarea') {
        $addressId=$instance.'_address';
        echo '<div class="fn-form__field fn-form__field--address"><label for="'.$addressId.'">Адрес объекта</label><input id="'.$addressId.'" name="nwd_grounding_address" type="text" autocomplete="street-address" maxlength="250" placeholder="Город, адрес обследуемого объекта" aria-describedby="'.$addressId.'_error"><span id="'.$addressId.'_error" class="errors error_nwd_grounding_address" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='touch-step-voltage' && $type==='textarea') {
        $addressId=$instance.'_address';
        echo '<div class="fn-form__field fn-form__field--address"><label for="'.$addressId.'">Адрес объекта</label><input id="'.$addressId.'" name="nwd_touch_step_address" type="text" autocomplete="street-address" maxlength="250" placeholder="Город, адрес обследуемого объекта" aria-describedby="'.$addressId.'_error"><span id="'.$addressId.'_error" class="errors error_nwd_touch_step_address" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='paper-insulated-cable' && $type==='textarea') {
        $markId=$instance.'_mark';
        echo '<div class="fn-form__field fn-form__field--bpi-short"><label for="'.$markId.'">Марка кабеля</label><input id="'.$markId.'" name="nwd_bpi_mark" type="text" maxlength="120" placeholder="Например, АСБ 3×120" aria-describedby="'.$markId.'_error"><span id="'.$markId.'_error" class="errors error_nwd_bpi_mark" role="alert" style="display:none"></span></div>';
        foreach (array('nwd_bpi_voltage'=>array('voltages','Номинальное напряжение',' fn-form__field--bpi-short'),'nwd_bpi_purpose'=>array('purposes','Цель испытаний','')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='xlpe-cable' && $type==='textarea') {
        $markId=$instance.'_mark';
        echo '<div class="fn-form__field fn-form__field--xlpe-short"><label for="'.$markId.'">Марка кабеля</label><input id="'.$markId.'" name="nwd_xlpe_mark" type="text" maxlength="120" placeholder="Например, АПвПу 1×240/25" aria-describedby="'.$markId.'_error"><span id="'.$markId.'_error" class="errors error_nwd_xlpe_mark" role="alert" style="display:none"></span></div>';
        foreach (array('nwd_xlpe_voltage'=>array('voltages','Номинальное напряжение',' fn-form__field--xlpe-short'),'nwd_xlpe_purpose'=>array('purposes','Вид испытаний','')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='mobile-hv-lab' && $type==='textarea') {
        $markId=$instance.'_mark';
        echo '<div class="fn-form__field fn-form__field--hv-location"><label for="'.$markId.'">Местонахождение объекта</label><input id="'.$markId.'" name="nwd_hv_location" type="text" autocomplete="street-address" maxlength="250" placeholder="Город, адрес объекта" aria-describedby="'.$markId.'_error"><span id="'.$markId.'_error" class="errors error_nwd_hv_location" role="alert" style="display:none"></span></div>';
        foreach (array('nwd_hv_object'=>array('objects','Тип объекта',' fn-form__field--hv-short'),'nwd_hv_voltage'=>array('voltages','Номинальное напряжение',' fn-form__field--hv-short')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='hv-testing' && $type==='textarea') {
        foreach (array('nwd_hvtest_equipment'=>array('equipment','Тип оборудования',''),'nwd_hvtest_voltage'=>array('voltages','Номинальное напряжение',' fn-form__field--hvtest-short'),'nwd_hvtest_purpose'=>array('purposes','Цель испытаний',' fn-form__field--hvtest-short')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='power-transformer' && $type==='textarea') {
        foreach (array('nwd_ptr_type'=>array('types','Тип трансформатора',''),'nwd_ptr_power'=>array('powers','Мощность трансформатора',' fn-form__field--ptr-short'),'nwd_ptr_voltage'=>array('voltages','Номинальное напряжение',' fn-form__field--ptr-short')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='instrument-transformer' && $type==='textarea') {
        foreach (array('nwd_it_equipment'=>array('equipment','Тип оборудования',''),'nwd_it_voltage'=>array('voltages','Класс напряжения',' fn-form__field--it-short')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field'.$spec[2].'"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
        $quantityId=$instance.'_nwd_it_quantity';
        echo '<div class="fn-form__field fn-form__field--it-short"><label for="'.$quantityId.'">Количество трансформаторов</label><input id="'.$quantityId.'" name="nwd_it_quantity" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$quantityId.'_error"><span id="'.$quantityId.'_error" class="errors error_nwd_it_quantity" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='hv-fuse' && $type==='textarea') {
        $equipmentId=$instance.'_nwd_hvf_equipment';
        echo '<div class="fn-form__field"><label for="'.$equipmentId.'">Тип предохранителей</label><input id="'.$equipmentId.'" name="nwd_hvf_equipment" type="text" maxlength="250" placeholder="Например, ПКТ или ПКН" aria-describedby="'.$equipmentId.'_error"><span id="'.$equipmentId.'_error" class="errors error_nwd_hvf_equipment" role="alert" style="display:none"></span></div>';
        $voltageId=$instance.'_nwd_hvf_voltage';
        echo '<div class="fn-form__field fn-form__field--hvf-short"><label for="'.$voltageId.'">Класс напряжения</label><select id="'.$voltageId.'" name="nwd_hvf_voltage" aria-describedby="'.$voltageId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['voltages'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$voltageId.'_error" class="errors error_nwd_hvf_voltage" role="alert" style="display:none"></span></div>';
        $quantityId=$instance.'_nwd_hvf_quantity';
        echo '<div class="fn-form__field fn-form__field--hvf-short"><label for="'.$quantityId.'">Количество предохранителей</label><input id="'.$quantityId.'" name="nwd_hvf_quantity" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$quantityId.'_error"><span id="'.$quantityId.'_error" class="errors error_nwd_hvf_quantity" role="alert" style="display:none"></span></div>';
        $scopeId=$instance.'_nwd_hvf_scope';
        echo '<div class="fn-form__field"><label for="'.$scopeId.'">Состав работ</label><select id="'.$scopeId.'" name="nwd_hvf_scope" aria-describedby="'.$scopeId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['scopes'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$scopeId.'_error" class="errors error_nwd_hvf_scope" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='oil-breaker' && $type==='textarea') {
        $modelId=$instance.'_nwd_ocb_model';
        echo '<div class="fn-form__field"><label for="'.$modelId.'">Модель выключателя</label><input id="'.$modelId.'" name="nwd_ocb_model" type="text" maxlength="250" placeholder="Например, ВМП-10" aria-describedby="'.$modelId.'_error"><span id="'.$modelId.'_error" class="errors error_nwd_ocb_model" role="alert" style="display:none"></span></div>';
        $driveId=$instance.'_nwd_ocb_drive';
        echo '<div class="fn-form__field"><label for="'.$driveId.'">Тип привода</label><select id="'.$driveId.'" name="nwd_ocb_drive" aria-describedby="'.$driveId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['drives'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$driveId.'_error" class="errors error_nwd_ocb_drive" role="alert" style="display:none"></span></div>';
        $voltageId=$instance.'_nwd_ocb_voltage';
        echo '<div class="fn-form__field fn-form__field--ocb-short"><label for="'.$voltageId.'">Класс напряжения</label><select id="'.$voltageId.'" name="nwd_ocb_voltage" aria-describedby="'.$voltageId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['voltages'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$voltageId.'_error" class="errors error_nwd_ocb_voltage" role="alert" style="display:none"></span></div>';
        $quantityId=$instance.'_nwd_ocb_quantity';
        echo '<div class="fn-form__field fn-form__field--ocb-short"><label for="'.$quantityId.'">Количество выключателей</label><input id="'.$quantityId.'" name="nwd_ocb_quantity" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$quantityId.'_error"><span id="'.$quantityId.'_error" class="errors error_nwd_ocb_quantity" role="alert" style="display:none"></span></div>';
        $reasonId=$instance.'_nwd_ocb_reason';
        echo '<div class="fn-form__field"><label for="'.$reasonId.'">Основание для проведения испытаний</label><select id="'.$reasonId.'" name="nwd_ocb_reason" aria-describedby="'.$reasonId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['reasons'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$reasonId.'_error" class="errors error_nwd_ocb_reason" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='capacitor-testing' && $type==='textarea') {
        $equipmentId=$instance.'_nwd_cap_equipment';
        echo '<div class="fn-form__field"><label for="'.$equipmentId.'">Тип оборудования</label><select id="'.$equipmentId.'" name="nwd_cap_equipment" aria-describedby="'.$equipmentId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['equipment'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$equipmentId.'_error" class="errors error_nwd_cap_equipment" role="alert" style="display:none"></span></div>';
        $voltageId=$instance.'_nwd_cap_voltage';
        echo '<div class="fn-form__field fn-form__field--cap-short"><label for="'.$voltageId.'">Номинальное напряжение</label><select id="'.$voltageId.'" name="nwd_cap_voltage" aria-describedby="'.$voltageId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['voltages'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$voltageId.'_error" class="errors error_nwd_cap_voltage" role="alert" style="display:none"></span></div>';
        $powerId=$instance.'_nwd_cap_power';
        echo '<div class="fn-form__field fn-form__field--cap-short"><label for="'.$powerId.'">Мощность установки, квар</label><input id="'.$powerId.'" name="nwd_cap_power" type="text" inputmode="decimal" maxlength="16" placeholder="Например, 300" aria-describedby="'.$powerId.'_error"><span id="'.$powerId.'_error" class="errors error_nwd_cap_power" role="alert" style="display:none"></span></div>';
        $quantityId=$instance.'_nwd_cap_quantity';
        echo '<div class="fn-form__field fn-form__field--cap-short"><label for="'.$quantityId.'">Количество установок или конденсаторов</label><input id="'.$quantityId.'" name="nwd_cap_quantity" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$quantityId.'_error"><span id="'.$quantityId.'_error" class="errors error_nwd_cap_quantity" role="alert" style="display:none"></span></div>';
        $stagesId=$instance.'_nwd_cap_stages';
        echo '<div class="fn-form__field fn-form__field--cap-short"><label for="'.$stagesId.'">Количество ступеней</label><input id="'.$stagesId.'" name="nwd_cap_stages" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$stagesId.'_error"><span id="'.$stagesId.'_error" class="errors error_nwd_cap_stages" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='tubular-arrester' && $type==='textarea') {
        $equipmentId=$instance.'_nwd_ta_equipment';
        echo '<div class="fn-form__field"><label for="'.$equipmentId.'">Тип разрядников</label><select id="'.$equipmentId.'" name="nwd_ta_equipment" aria-describedby="'.$equipmentId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['equipment'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$equipmentId.'_error" class="errors error_nwd_ta_equipment" role="alert" style="display:none"></span></div>';
        $voltageId=$instance.'_nwd_ta_voltage';
        echo '<div class="fn-form__field fn-form__field--ta-short"><label for="'.$voltageId.'">Класс напряжения</label><input id="'.$voltageId.'" name="nwd_ta_voltage" type="text" maxlength="250" placeholder="Например, 10 кВ" aria-describedby="'.$voltageId.'_error"><span id="'.$voltageId.'_error" class="errors error_nwd_ta_voltage" role="alert" style="display:none"></span></div>';
        $quantityId=$instance.'_nwd_ta_quantity';
        echo '<div class="fn-form__field fn-form__field--ta-short"><label for="'.$quantityId.'">Количество разрядников</label><input id="'.$quantityId.'" name="nwd_ta_quantity" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Не указано" aria-describedby="'.$quantityId.'_error"><span id="'.$quantityId.'_error" class="errors error_nwd_ta_quantity" role="alert" style="display:none"></span></div>';
        $locationId=$instance.'_nwd_ta_location';
        echo '<div class="fn-form__field"><label for="'.$locationId.'">Место установки</label><select id="'.$locationId.'" name="nwd_ta_location" aria-describedby="'.$locationId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['locations'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$locationId.'_error" class="errors error_nwd_ta_location" role="alert" style="display:none"></span></div>';
        $regionId=$instance.'_nwd_ta_region';
        echo '<div class="fn-form__field"><label for="'.$regionId.'">Регион расположения объекта</label><input id="'.$regionId.'" name="nwd_ta_region" type="text" maxlength="250" placeholder="Например, Московская область" aria-describedby="'.$regionId.'_error"><span id="'.$regionId.'_error" class="errors error_nwd_ta_region" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='sks-testing' && $type==='textarea') {
        $systemId=$instance.'_sks_type';
        echo '<div class="fn-form__field"><label for="'.$systemId.'">Тип кабельной системы</label><select id="'.$systemId.'" name="nwd_sks_type" aria-describedby="'.$systemId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['systemTypes'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$systemId.'_error" class="errors error_nwd_sks_type" role="alert" style="display:none"></span></div>';
        $countId=$instance.'_sks_count';
        echo '<div class="fn-form__field fn-form__field--sks-short"><label for="'.$countId.'">Количество линий</label><input id="'.$countId.'" name="nwd_sks_count" type="number" min="1" max="999999" step="1" inputmode="numeric" placeholder="Например, 240" aria-describedby="'.$countId.'_error"><span id="'.$countId.'_error" class="errors error_nwd_sks_count" role="alert" style="display:none"></span></div>';
        $goalId=$instance.'_sks_goal';
        echo '<div class="fn-form__field fn-form__field--sks-short"><label for="'.$goalId.'">Цель проверки</label><select id="'.$goalId.'" name="nwd_sks_goal" aria-describedby="'.$goalId.'_error"><option value="">Не выбрано</option>';
        foreach ($copy['goals'] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
        echo '</select><span id="'.$goalId.'_error" class="errors error_nwd_sks_goal" role="alert" style="display:none"></span></div>';
    }
    if ($mode==='power-quality' && $type==='textarea') {
        foreach (array('nwd_pq_object'=>array('Тип объекта','objectTypes'),'nwd_pq_problem'=>array('Наблюдаемая проблема','problems'),'nwd_pq_duration'=>array('Продолжительность мониторинга','durations')) as $field=>$spec) {
            $id=$instance.'_'.$field;
            echo '<div class="fn-form__field"><label for="'.$id.'">'.$escape($spec[0]).'</label><select id="'.$id.'" name="'.$field.'" aria-describedby="'.$id.'_error"><option value="">Не выбрано</option>';
            foreach ($copy[$spec[1]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$id.'_error" class="errors error_'.$field.'" role="alert" style="display:none"></span></div>';
        }
    }
    if ($mode==='phasing-ru' && $type==='textarea') {
        foreach (array('nwd_ru_equipment'=>array('equipment','Тип оборудования','Выберите тип'),'nwd_ru_voltage'=>array('voltages','Номинальное напряжение','Выберите')) as $name=>$spec) {
            $choiceId=$instance.'_'.$name;
            echo '<div class="fn-form__field fn-form__field--ru-choice"><label for="'.$choiceId.'">'.$spec[1].'</label><select id="'.$choiceId.'" name="'.$name.'" aria-describedby="'.$choiceId.'_error"><option value="">'.$spec[2].'</option>';
            foreach ($copy[$spec[0]] as $choice) { echo '<option value="'.$escape($choice).'">'.$escape($choice).'</option>'; }
            echo '</select><span id="'.$choiceId.'_error" class="errors error_'.$name.'" role="alert" style="display:none"></span></div>';
        }
    }
    $param=$fields[$type];$field=$copy['fields'][$index];$id=$instance.'_p'.(int)$param['id'];$key='p'.(int)$param['id'];
    $attrs=' id="'.$id.'" name="'.$key.'" data-fn-field="'.$type.'" aria-describedby="'.$id.'_error" placeholder="'.$escape($field[3]).'"';
    echo '<div class="fn-form__field fn-form__field--'.$type.'"><label for="'.$id.'">'.$escape($field[0]).($type==='phone' ? ' <span aria-hidden="true">*</span>' : '').'</label>';
    if ($type==='textarea') { echo '<textarea rows="3" maxlength="4000"'.$attrs.'></textarea>'; }
    else { echo '<input type="'.($type==='name' ? 'text' : ($type==='phone' ? 'tel' : 'email')).'" autocomplete="'.($type==='name' ? 'name' : ($type==='phone' ? 'tel' : 'email')).'" maxlength="'.($type==='name' ? 100 : ($type==='phone' ? 40 : 254)).'"'.($type==='phone' ? ' required inputmode="tel"' : '').$attrs.'>'; }
    echo '<span id="'.$id.'_error" class="errors error_'.$key.'" role="alert" style="display:none"></span></div>';
} ?>
<?php
// The current native model uses p_name as a hidden trap, rather than a CAPTCHA.
// Render our accessible-off trap once; preserve a genuine CAPTCHA if one is configured later.
if (!empty($result['captcha']) && !preg_match('/name=["\']p_name["\']/',$result['captcha'])) { echo $result['captcha']; }
?>
<?php if (!in_array($mode,array('power-transformer','instrument-transformer','hv-fuse','oil-breaker','capacitor-testing','tubular-arrester','power-quality','sks-testing'),true)) { ?><button type="submit" class="fn-button"><?= $escape($copy['submit']) ?><span aria-hidden="true"><?php if ($legacy) { ?>↗<?php } else { ?><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false"><path d="M4 16 16 4M4 4h12v12"/></svg><?php } ?></span></button><?php } ?>
<div class="fn-form__consent"><input id="<?= $instance ?>_consent" type="checkbox" name="nwd_consent" value="1" required aria-describedby="<?= $instance ?>_consent_error"><label for="<?= $instance ?>_consent"><?php if ($legacy) { ?>Я даю согласие на обработку персональных данных в соответствии с <a href="/privacy/" target="_blank" rel="noopener">политикой конфиденциальности</a><?php } else { ?><?= str_replace('политикой конфиденциальности','<a href="/privacy/" target="_blank" rel="noopener">политикой конфиденциальности</a>',$escape($copy['consent'])) ?><?php } ?></label></div>
<span id="<?= $instance ?>_consent_error" class="errors error_nwd_consent" role="alert" style="display:none"></span>
<?php if (in_array($mode,array('power-transformer','instrument-transformer','hv-fuse','oil-breaker','capacitor-testing','tubular-arrester','power-quality','sks-testing'),true)) { ?><button type="submit" class="fn-button"><?= $escape($copy['submit']) ?><span aria-hidden="true"><?php if ($legacy) { ?>↗<?php } else { ?><svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false"><path d="M4 16 16 4M4 4h12v12"/></svg><?php } ?></span></button><?php } ?>
<div class="error" role="alert" style="display:none"></div><div data-lead-error aria-live="polite"></div>
<div class="fn-form__trap" aria-hidden="true"><label>Имя<input type="text" name="p_name" tabindex="-1" autocomplete="off"></label></div>
</form>
<?php
}
