<?php
/** Test-only expectations reviewed against main 67f38a19.
 * Not required by any runtime file; deliberately independent of page copy.
 */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }

function feedbackBaselineErrors($spec = null) {
    if (isset($spec[0]) && in_array($spec[0],array('nwdSingleLine','nwdRegistrationEtl','nwdIllumination','nwdIndustrial','nwdCableRepair','nwdGroundingPassport','nwdSoilResistivity','nwdProtectionOperation','nwdPhasingRu','nwdOccupationalSafety','nwdFireSafety','nwdGroundingLoop','nwdTouchStepVoltage','nwdPaperInsulatedCable','nwdXlpeCable','nwdMobileHvLab','nwdHvTesting','nwdPowerTransformer','nwdInstrumentTransformer','nwdHvFuse','nwdOilBreaker','nwdCapacitorTesting','nwdTubularArrester','nwdPowerQuality','nwdSksTesting'),true)) {
        return array('emptyPhone'=>'Укажите номер телефона для связи.','phone'=>'Проверьте правильность номера телефона.','email'=>'Проверьте адрес электронной почты.','failure'=>'Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.');
    }
    return array(
        'emptyPhone'=>'Укажите телефон для связи.',
        'phone'=>'Проверьте номер телефона.',
        'email'=>'Проверьте адрес электронной почты.',
        'failure'=>'Не удалось отправить заявку. Попробуйте ещё раз или свяжитесь с нами по телефону, указанному на сайте.',
    );
}

// prefix, canonical path without surrounding slash, exact native theme or
// empty (shared active-path lookup), lead name, textarea label, success copy.
function feedbackBaselineServices() {
    return array(
        'phase-neutral'=>array('nwdPhaseNeutral','services/izmerenie-petli-faza-nul','phase_neutral.php','Измерение петли фаза-нуль','Объект и объём работ','Спасибо! Заявка на измерение петли «фаза-нуль» отправлена. Специалист свяжется с вами по указанному телефону.'),
        'rcd'=>array('nwdRcd','services/proverka-uzo','rcd.php','Проверка УЗО','Объект и объём работ','Спасибо! Заявка на проверку УЗО отправлена. Специалист свяжется с вами по указанному телефону.'),
        'power-tools'=>array('nwdPowerTools','services/ispytanie-elektroinstrumenta','power_tools.php','Испытание переносного электроинструмента','Перечень электроинструмента','Спасибо! Заявка на испытание электроинструмента отправлена. Специалист свяжется с вами по указанному телефону.'),
        'laboratory'=>array('nwdLaboratory','services/elektroizmeritelnaya-laboratoriya','','Электроизмерительная лаборатория','Описание объекта','Спасибо! Ваша заявка на расчёт стоимости электроизмерений отправлена. Специалист свяжется с вами по указанному телефону.'),
        'insulation'=>array('nwdInsulation','services/zamer-soprotivleniya-izolyatsii','','Измерение сопротивления изоляции','Объект и объём работ','Спасибо! Заявка на измерение сопротивления изоляции отправлена. Специалист свяжется с вами по указанному телефону.'),
        'grounding'=>array('nwdGrounding','services/proverka-soprotivleniya-zazemliteley','','Измерение сопротивления заземляющих устройств','Объект и объём работ','Спасибо! Заявка на измерение сопротивления заземления отправлена. Специалист свяжется с вами по указанному телефону.'),
        'breakers'=>array('nwdBreakers','services/proverka-avtomaticheskikh-vyklyuchateley','','Проверка автоматических выключателей','Объект и перечень аппаратов','Спасибо! Заявка на проверку автоматических выключателей отправлена. Специалист свяжется с вами по указанному телефону.'),
        'cables'=>array('nwdCables','services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem','','Испытания силовых кабельных линий','Объект и данные о кабеле','Спасибо! Заявка на испытание кабельных линий отправлена. Специалист свяжется с вами по указанному телефону.'),
        'commissioning'=>array('nwdCommissioning','services/ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya','','Приёмо-сдаточные и эксплуатационные испытания электроустановок','Объект и объём работ','Спасибо! Заявка на испытания электроустановки отправлена. Специалист свяжется с вами по указанному телефону.'),
        'tehotchet'=>array('nwdTehotchet','services/tekhnicheskiy-otchet-po-elektroizmereniyam','','Электроизмерения и испытания с техническим отчётом','Объект и цель испытаний','Спасибо, заявка на испытания с оформлением технического отчёта отправлена. Специалист свяжется с вами по указанному телефону.'),
        'continuity'=>array('nwdContinuity','services/zamer-metallosvyazi','','Проверка металлосвязи','Объект и объём работ','Спасибо, заявка на проверку металлосвязи отправлена. Специалист свяжется с вами по указанному телефону.'),
        'lightning'=>array('nwdLightning','services/proverka-sistem-molniezaschity','','Проверка систем молниезащиты','Объект и причина проверки','Спасибо, заявка на проверку молниезащиты отправлена. Специалист свяжется с вами по указанному телефону.'),
        'cablefault'=>array('nwdCablefault','services/poisk-mesta-povrezhdeniya-kabelya','','Поиск места повреждения кабеля','Объект и данные о кабеле','Спасибо, заявка на поиск места повреждения кабеля отправлена. Специалист свяжется с вами по указанному телефону.'),
        'avr'=>array('nwdAvr','services/ispytanie-ustroystv-avr','','Испытания устройств АВР','Объект и данные об АВР','Спасибо, заявка на проверку АВР отправлена. Специалист свяжется с вами по указанному телефону.'),
        'relay'=>array('nwdRelay','services/proverka-releynoy-apparatury','','Проверка релейной аппаратуры','Объект и оборудование','Спасибо, заявка на проверку релейной аппаратуры отправлена. Специалист свяжется с вами по указанному телефону.'),
        'phasing'=>array('nwdPhasing','services/proverka-fazirovki','','Проверка фазировки электрооборудования','Объект и задача','Спасибо, заявка на проверку фазировки отправлена. Специалист свяжется с вами по указанному телефону.'),
        'thermal'=>array('nwdThermal','services/teplovizionnoe-obsledovanie-elektrooborudovaniya','','Тепловизионное обследование электрооборудования','Объект и объём работ','Спасибо! Заявка на тепловизионное обследование отправлена. Специалист свяжется с вами по указанному телефону.'),
        'single-line'=>array('nwdSingleLine','services/razrabotka-odnolineynoy-shemy','','Разработка однолинейной схемы электроснабжения','Объект и задача','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения исходных данных и расчёта стоимости.'),
        'registration-etl'=>array('nwdRegistrationEtl','services/registratsiya-elektrolaboratorii','','Регистрация электролаборатории в Ростехнадзоре','Дополнительная информация','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости регистрации электролаборатории.'),
        'illumination'=>array('nwdIllumination','services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov','','Измерение уровня освещённости и других светотехнических параметров','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости.'),
        'industrial'=>array('nwdIndustrial','services/ispytaniya-promyshlennykh-obektov','','Электроизмерения на промышленных предприятиях','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма электроизмерений и подготовки коммерческого предложения.'),
        'cable-repair'=>array('nwdCableRepair','services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft','','Ремонт силового кабеля и монтаж кабельных муфт','Адрес и описание повреждения','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения обстоятельств повреждения и условий проведения ремонта.'),
        'grounding-passport'=>array('nwdGroundingPassport','services/sostavlenie-pasporta-zazemlyayuschego-ustroystva','','Составление паспорта заземляющего устройства','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости оформления паспорта.'),
        'soil-resistivity'=>array('nwdSoilResistivity','services/izmerenie-udelnogo-soprotivleniya-grunta','','Измерение удельного сопротивления грунта','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости.'),
        'protection-operation'=>array('nwdProtectionOperation','services/proverka-srabatyvaniya-zaschity','','Проверка срабатывания защиты','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава испытаний и расчёта стоимости.'),
        'phasing-ru'=>array('nwdPhasingRu','services/proverka-fazirovki-ru-i-ikh-prisoedineniy','','Проверка фазировки РУ и их присоединений','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электроустановки и расчёта стоимости фазировки.'),
        'occupational-safety'=>array('nwdOccupationalSafety','services/razrabotka-dokumentov-po-ohrane-truda','','Разработка документации по охране труда','Вид деятельности и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости.'),
        'fire-safety'=>array('nwdFireSafety','services/komplekt-dokumentov-po-pozharnoy-bezopasnosti','','Разработка документации по пожарной безопасности','Объект и задача','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости.'),
        'grounding-loop'=>array('nwdGroundingLoop','services/kontur-zazemleniya','','Проверка контура заземления','Объект и задача','Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма работ и расчёта стоимости.'),
        'touch-step-voltage'=>array('nwdTouchStepVoltage','services/izmerenie-napryazheniya-prikosnoveniya-i-shaga','','Измерение напряжения прикосновения и шага','Объект и задача','Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма измерений и расчёта стоимости.'),
        'paper-insulated-cable'=>array('nwdPaperInsulatedCable','services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei','','Испытания силовых кабелей с пропитанной бумажной изоляцией','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний.'),
        'xlpe-cable'=>array('nwdXlpeCable','services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena','','Испытания силовых кабелей с изоляцией из сшитого полиэтилена (СПЭ)','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний.'),
        'mobile-hv-lab'=>array('nwdMobileHvLab','services/vysokovoltnaya-laboratoriya-10-kv','','Передвижная высоковольтная лаборатория','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик объекта, согласования условий выезда и расчёта стоимости работ.'),
        'hv-testing'=>array('nwdHvTesting','services/vysokovoltnye-ispytaniya-6-10-kv','','Высоковольтные испытания электрооборудования 6–10 кВ','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения состава оборудования и подготовки расчёта стоимости высоковольтных испытаний.'),
        'power-transformer'=>array('nwdPowerTransformer','services/ispytaniya-silovykh-transformatorov','','Испытания силовых трансформаторов','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик трансформатора и подготовки расчёта стоимости испытаний.'),
        'instrument-transformer'=>array('nwdInstrumentTransformer','services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya','','Испытания измерительных трансформаторов тока и напряжения','Комментарий','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.'),
        'hv-fuse'=>array('nwdHvFuse','services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv','','Испытания высоковольтных предохранителей','Перечень оборудования и комментарий','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и условий проведения испытаний.'),
        'oil-breaker'=>array('nwdOilBreaker','services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv','','Испытания масляных выключателей','Комментарий','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.'),
        'capacitor-testing'=>array('nwdCapacitorTesting','services/ispytanie-kondensatorov','','Испытания силовых конденсаторов и конденсаторных установок','Комментарий','Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.'),
        'tubular-arrester'=>array('nwdTubularArrester','services/ispytanie-trubchatykh-razryadnikov','','Проверка трубчатых разрядников','Техническое задание и комментарий','Спасибо! Заявка принята на рассмотрение. Специалист свяжется с вами для уточнения технических характеристик оборудования и условий проведения проверки.'),
        'power-quality'=>array('nwdPowerQuality','services/izmerenie-pokazateley-kachestva-elektroenergii-pke','','Измерение показателей качества электроэнергии (ПКЭ)','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электрической сети и расчёта стоимости измерений.'),
        'sks-testing'=>array('nwdSksTesting','services/testirovanie-sks','','Тестирование структурированных кабельных систем (СКС)','Комментарий','Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной системы и расчёта стоимости тестирования.'),
    );
}

// Frozen reference (all 17 had identical field selection/validation bodies).
// Route outcome is injected; actual SQL contract is checked by the test stub.
function feedbackBaselineFields(array $params) {
    $fields=array();
    foreach ($params as $param) {
        $type=$param['type'];
        if (in_array($type,array('phone','email','textarea'),true) && !isset($fields[$type])) { $fields[$type]=$param; }
        if ($type==='text' && (!isset($fields['name']) || preg_match('/имя|фио|фамил/ui',$param['name']))) { $fields['name']=$param; }
    }
    return $fields;
}

function feedbackBaselineValidate(array $spec, $active, array &$params, array &$post, array &$errors) {
    $copy=array('path'=>$spec[1],'errors'=>feedbackBaselineErrors($spec));$fields=feedbackBaselineFields($params);
    if (count($fields)!==4) { $errors[0]=$copy['errors']['failure'];return null; }
    if (!$active) { $errors[0]=$copy['errors']['failure'];return null; }
    foreach ($fields as $type=>&$param) {
        $key='p'.$param['id'];$value=$post[$key] ?? '';
        $valid=is_string($value) && mb_check_encoding($value,'UTF-8') && !preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value);
        if ($valid) {
            $value=trim($value);
            $valid=mb_strlen($value,'UTF-8')<=($type==='textarea' ? 4000 : ($type==='name' ? 100 : 254));
        }
        if ($type==='phone') {
            $valid=$valid && strlen($value)<=40 && preg_match('/^\+?[0-9 ()\-]+$/D',$value) && strlen(preg_replace('/\D/','',$value))>=10 && strlen(preg_replace('/\D/','',$value))<=15;
        } elseif ($type==='email' && $value!=='') { $valid=$valid && filter_var($value,FILTER_VALIDATE_EMAIL); }
        if (!$valid) { $errors[$key]=$type==='phone' ? ($value==='' ? $copy['errors']['emptyPhone'] : $copy['errors']['phone']) : ($type==='email' ? $copy['errors']['email'] : $copy['errors']['failure']); }
        $param['required']=$type==='phone';
        if ($valid) { $post[$key]=$value; }
    }
    unset($param);
    $params=array_values($fields);
    if ($errors) { return null; }
    // Attribution is bounded, allowlisted and stored in the native message field, not in a URL.
    $attribution=$post['nwd_attribution'] ?? '{}';
    if (!is_string($attribution) || strlen($attribution)>4096) { $errors[0]=$copy['errors']['failure'];return null; }
    $values=json_decode($attribution,true);
    if (!is_array($values)) { $errors[0]=$copy['errors']['failure'];return null; }
    $lines=array();
    foreach (array('utm_source','utm_medium','utm_campaign','utm_content','utm_term','yclid','gclid') as $key) {
        if (!isset($values[$key])) { continue; }
        $v=$values[$key];
        if (!is_string($v) || !mb_check_encoding($v,'UTF-8') || mb_strlen($v,'UTF-8')>256 || preg_match('/[\x00-\x1f\x7f]/',$v)) { $errors[0]=$copy['errors']['failure'];return null; }
        if ($v!=='') { $lines[]=$key.': '.$v; }
    }
    if ($lines) { $post['p'.$fields['textarea']['id']].="\n\nРекламный источник:\n".implode("\n",$lines); }
    return array('source'=>'https://nwdelectricity.ru/'.$copy['path'].'/');
}
