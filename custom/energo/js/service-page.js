(function () {
  'use strict';

  // The synchronous page script selects only its own fixed configuration.
  // Never infer service identity or analytics goals from the query string.
  var services = {
    "phase-neutral": {
      label: "Измерение петли фаза-нуль",
      priceGoal: "faza_nul_price_click",
      submitGoal: "faza_nul_form_submit",
      success: "Спасибо! Заявка на измерение петли «фаза-нуль» отправлена. Специалист свяжется с вами по указанному телефону.",
      reveal: true
    },
    "rcd": {
      label: "Проверка УЗО",
      priceGoal: "proverka_uzo_price_click",
      submitGoal: "proverka_uzo_form_submit",
      success: "Спасибо! Заявка на проверку УЗО отправлена. Специалист свяжется с вами по указанному телефону.",
      reveal: true
    },
    "power-tools": {
      label: "Испытание переносного электроинструмента",
      priceGoal: "elektroinstrument_price_click",
      submitGoal: "elektroinstrument_form_submit",
      success: "Спасибо! Заявка на испытание электроинструмента отправлена. Специалист свяжется с вами по указанному телефону.",
      reveal: true
    },
    "laboratory": {
      label: "Электроизмерительная лаборатория",
      priceGoal: "etl_price_click",
      submitGoal: "etl_form_submit",
      success: "Спасибо! Ваша заявка на расчёт стоимости электроизмерений отправлена. Специалист свяжется с вами по указанному телефону.",
      phoneGoal: "etl_phone_click"
    },
    "insulation": {
      label: "Измерение сопротивления изоляции",
      priceGoal: "izolyatsiya_price_click",
      submitGoal: "izolyatsiya_form_submit",
      success: "Спасибо! Заявка на измерение сопротивления изоляции отправлена. Специалист свяжется с вами по указанному телефону.",
      phoneGoal: "izolyatsiya_phone_click"
    },
    "grounding": {
      label: "Измерение сопротивления заземляющих устройств",
      priceGoal: "zazemlenie_price_click",
      submitGoal: "zazemlenie_form_submit",
      success: "Спасибо! Заявка на измерение сопротивления заземления отправлена. Специалист свяжется с вами по указанному телефону.",
      phoneGoal: "zazemlenie_phone_click"
    },
    "breakers": {
      label: "Проверка автоматических выключателей",
      priceGoal: "avtomaty_price_click",
      submitGoal: "avtomaty_form_submit",
      success: "Спасибо! Заявка на проверку автоматических выключателей отправлена. Специалист свяжется с вами по указанному телефону.",
      phoneGoal: "avtomaty_phone_click"
    },
    "cables": {
      label: "Испытания силовых кабельных линий",
      priceGoal: "kabelnye_linii_price_click",
      submitGoal: "kabelnye_linii_form_submit",
      success: "Спасибо! Заявка на испытание кабельных линий отправлена. Специалист свяжется с вами по указанному телефону."
    },
    "commissioning": {
      label: "Приёмо-сдаточные и эксплуатационные испытания электроустановок",
      priceGoal: "ispytaniya_elektroustanovok_price_click",
      submitGoal: "ispytaniya_elektroustanovok_form_submit",
      success: "Спасибо! Заявка на испытания электроустановки отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "tehotchet": {
      label: "Технический отчёт по электроизмерениям",
      priceGoal: "tehotchet_calc_click",
      submitGoal: "tehotchet_form_submit",
      success: "Спасибо, заявка на испытания с оформлением технического отчёта отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "continuity": {
      label: "Проверка металлосвязи",
      priceGoal: "metallosvyaz_price_click",
      submitGoal: "metallosvyaz_form_submit",
      success: "Спасибо, заявка на проверку металлосвязи отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "lightning": {
      label: "Проверка систем молниезащиты",
      priceGoal: "molniezashchita_price_click",
      submitGoal: "molniezashchita_form_submit",
      success: "Спасибо, заявка на проверку молниезащиты отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "cablefault": {
      label: "Поиск места повреждения кабеля",
      priceGoal: "poisk_kabelya_price_click",
      submitGoal: "poisk_kabelya_form_submit",
      success: "Спасибо, заявка на поиск места повреждения кабеля отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "avr": {
      label: "Испытания устройств АВР",
      priceGoal: "avr_price_click",
      submitGoal: "avr_form_submit",
      success: "Спасибо, заявка на проверку АВР отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "relay": {
      label: "Проверка релейной аппаратуры",
      priceGoal: "releynaya_apparatura_price_click",
      submitGoal: "releynaya_apparatura_form_submit",
      success: "Спасибо, заявка на проверку релейной аппаратуры отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "phasing": {
      label: "Проверка фазировки электрооборудования",
      priceGoal: "fazirovka_price_click",
      submitGoal: "fazirovka_form_submit",
      success: "Спасибо, заявка на проверку фазировки отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "thermal": {
      label: "Тепловизионное обследование электрооборудования",
      priceGoal: "thermal_survey_price_click",
      submitGoal: "thermal_survey_form_submit",
      success: "Спасибо! Заявка на тепловизионное обследование отправлена. Специалист свяжется с вами по указанному телефону.",
      scrollPrice: true
    },
    "single-line": {
      label: "Разработка однолинейной схемы электроснабжения",
      priceGoal: "single_line_calc_click",
      submitGoal: "single_line_form_submit",
      success: "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения исходных данных и расчёта стоимости.",
      failure: "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      emptyPhone: "Укажите номер телефона для связи.",
      invalidPhone: "Проверьте правильность номера телефона.",
      scrollPrice: true
    },
    "registration-etl": {
      "label": "Регистрация электролаборатории в Ростехнадзоре",
      "priceGoal": "registration_etl_calc_click",
      "submitGoal": "registration_etl_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости регистрации электролаборатории.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "scrollPrice": true
    }
,
    "illumination": {
      "label": "Измерение уровня освещённости и других светотехнических параметров",
      "priceGoal": "illumination_calc_click",
      "submitGoal": "illumination_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "scrollPrice": true
    }
,
    "industrial": {
      "label": "Электроизмерения на промышленных предприятиях",
      "priceGoal": "industrial_calc_click",
      "submitGoal": "industrial_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма электроизмерений и подготовки коммерческого предложения.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "scrollPrice": true
    }
,
    "cable-repair": {
      "label": "Ремонт силового кабеля и монтаж кабельных муфт",
      "priceGoal": "cable_repair_calc_click",
      "submitGoal": "cable_repair_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения обстоятельств повреждения и условий проведения ремонта.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "scrollPrice": true
    }
,
    "grounding-passport": {
      "label": "Составление паспорта заземляющего устройства",
      "priceGoal": "grounding_passport_calc_click",
      "submitGoal": "grounding_passport_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости оформления паспорта.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "scrollPrice": true
    }
,
    "soil-resistivity": {
      "label": "Измерение удельного сопротивления грунта",
      "priceGoal": "soil_resistivity_calc_click",
      "submitGoal": "soil_resistivity_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "soil_resistivity_phone_click",
      "scrollPrice": true
    }
,
    "protection-operation": {
      "label": "Проверка срабатывания защиты",
      "priceGoal": "protection_operation_calc_click",
      "submitGoal": "protection_operation_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава испытаний и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "protection_operation_phone_click",
      "scrollPrice": true
    },
    "phasing-ru": {
      "label": "Проверка фазировки РУ и их присоединений",
      "priceGoal": "phasing_ru_calc_click",
      "submitGoal": "phasing_ru_form_submit",
      "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электроустановки и расчёта стоимости фазировки.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "phasing_ru_phone_click",
      "scrollPrice": true
    },
    "occupational-safety": {
      "label": "Разработка документации по охране труда",
      "priceGoal": "occupational_safety_calc_click",
      "submitGoal": "occupational_safety_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "occupational_safety_phone_click",
      "scrollPrice": true
    },
    "fire-safety": {
      "label": "Разработка документации по пожарной безопасности",
      "priceGoal": "fire_safety_calc_click",
      "submitGoal": "fire_safety_form_submit",
      "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "fire_safety_phone_click",
      "scrollPrice": true
    },
    "grounding-loop": {
      "label": "Проверка контура заземления",
      "priceGoal": "grounding_loop_calc_click",
      "submitGoal": "grounding_loop_form_submit",
      "success": "Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма работ и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "grounding_loop_phone_click",
      "scrollPrice": true
    },
    "xlpe-cable": {
  "label": "Испытания силовых кабелей с изоляцией из сшитого полиэтилена (СПЭ)",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "mobile-hv-lab": {
  "label": "Передвижная высоковольтная лаборатория",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик объекта, согласования условий выезда и расчёта стоимости работ.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "hv-testing": {
  "label": "Высоковольтные испытания электрооборудования 6–10 кВ",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения состава оборудования и подготовки расчёта стоимости высоковольтных испытаний.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "power-transformer": {
  "label": "Испытания силовых трансформаторов",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик трансформатора и подготовки расчёта стоимости испытаний.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "instrument-transformer": {
  "label": "Испытания измерительных трансформаторов тока и напряжения",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "hv-fuse": {
  "label": "Испытания высоковольтных предохранителей",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и условий проведения испытаний.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "oil-breaker": {
  "label": "Испытания масляных выключателей",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "capacitor-testing": {
  "label": "Испытания силовых конденсаторов и конденсаторных установок",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "power-quality": {
  "label": "Измерение показателей качества электроэнергии (ПКЭ)",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электрической сети и расчёта стоимости измерений.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "sks-testing": {
  "label": "Тестирование структурированных кабельных систем (СКС)",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной системы и расчёта стоимости тестирования.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "tubular-arrester": {
  "label": "Проверка трубчатых разрядников",
  "priceGoal": "click_technical_request",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята на рассмотрение. Специалист свяжется с вами для уточнения технических характеристик оборудования и условий проведения проверки.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "paper-insulated-cable": {
  "label": "Испытания силовых кабелей с пропитанной бумажной изоляцией",
  "priceGoal": "click_calculate",
  "submitGoal": "generate_lead",
  "success": "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний.",
  "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
  "emptyPhone": "Укажите номер телефона для связи.",
  "invalidPhone": "Проверьте правильность номера телефона.",
  "phoneGoal": "click_phone",
  "scrollPrice": true
},
    "touch-step-voltage": {
      "label": "Измерение напряжения прикосновения и шага",
      "priceGoal": "touch_step_voltage_calc_click",
      "submitGoal": "touch_step_voltage_form_submit",
      "success": "Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма измерений и расчёта стоимости.",
      "failure": "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69.",
      "emptyPhone": "Укажите номер телефона для связи.",
      "invalidPhone": "Проверьте правильность номера телефона.",
      "phoneGoal": "touch_step_voltage_phone_click",
      "scrollPrice": true
    }
  };
  var script = document.currentScript;
  var mode = script && script.getAttribute('data-nwd-service');
  if (!Object.prototype.hasOwnProperty.call(services, mode)) { return; }
  var config = services[mode];

  var form = document.querySelector('[data-fn-form]');
  var failure = config.failure || 'Не удалось отправить заявку. Попробуйте ещё раз или свяжитесь с нами по телефону, указанному на сайте.';
  var success = config.success;
  var source = {};
  var allowed = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'yclid', 'gclid'];
  var query = new URLSearchParams(window.location.search);
  // Retain the last tagged landing page for an untagged internal service visit.
  try { source = JSON.parse(sessionStorage.getItem('nwd_service_attribution') || '{}'); } catch (ignored) { source = {}; }
  if (!source || typeof source !== 'object' || Array.isArray(source)) { source = {}; }
  if (allowed.some(function (key) { return query.has(key); })) { source = {}; }
  allowed.forEach(function (key) {
    var value = query.get(key);
    if (value && value.length <= 256 && !/[\u0000-\u001f\u007f]/.test(value)) { source[key] = value; }
  });
  var clean = {};
  allowed.forEach(function (key) { if (typeof source[key] === 'string' && source[key].length <= 256) { clean[key] = source[key]; } });
  if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { clean = {}; }
  try { if (Object.keys(clean).length) { sessionStorage.setItem('nwd_service_attribution', JSON.stringify(clean)); } } catch (ignored) { /* Storage may be disabled. */ }
  // A transition from technical page 041 is not a new advertising source.
  // Limit the hint to the real form anchor on service 007 and a recent click/referrer.
  var distribution = null;
  if (mode === 'cables' && form && window.location.hash === '#raschet-stoimosti') {
    try {
      var hint = JSON.parse(sessionStorage.getItem('nwd_current_distribution') || 'null');
      var fromDistribution = false;
      if (document.referrer) {
        var ref = new URL(document.referrer);
        fromDistribution = ref.origin === window.location.origin &&
          ref.pathname === '/services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam/';
      }
      if (hint && hint.topic === 'current_distribution' && typeof hint.time === 'number' &&
          Date.now() >= hint.time && Date.now() - hint.time < 30 * 60 * 1000 &&
          ['hero','content','faq'].indexOf(hint.position) !== -1 &&
          (fromDistribution || !document.referrer ||
           (hint.active === true && ref && ref.origin === window.location.origin && ref.pathname === window.location.pathname))) {
        distribution = hint.position;
        hint.active = true;
        sessionStorage.setItem('nwd_current_distribution', JSON.stringify(hint));
      } else if (fromDistribution) { distribution = 'unknown'; }
      else { sessionStorage.removeItem('nwd_current_distribution'); }
    } catch (ignored) {
      try {
        var ref = new URL(document.referrer);
        if (ref.origin === window.location.origin && ref.pathname === '/services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam/') distribution = 'unknown';
      } catch (ignoredReferrer) {}
    }
    if (distribution) {
      clean.nwd_related_service = '041';
      clean.nwd_cta_position = distribution;
      var comment = form.querySelector('textarea');
      if (comment && !comment.value.trim()) {
        comment.value = 'Необходимо измерить распределение тока между параллельно подключёнными одножильными кабелями';
      }
      var distributionStarted = false;
      form.addEventListener('input', function (event) {
        if (event.isTrusted && !distributionStarted) {
          distributionStarted = true;
          distributionGoal('form_start');
        }
      });
    }
  }
  function distributionGoal(name) {
    if (!distribution || navigator.globalPrivacyControl || navigator.doNotTrack === '1') return;
    var params = {source_service_id:'041',target_service_id:'007',request_topic:'current_distribution',cta_position:distribution};
    try { if (typeof window.ym === 'function') window.ym(114341229, 'reachGoal', name, params); } catch (ignored) {}
    if (name === 'form_start') document.dispatchEvent(new CustomEvent('nwd:current-distribution-interest', {detail:{name:name,cta_position:distribution}}));
  }
  function goal(name) {
    if (mode === 'sks-testing' && location.origin !== 'https://nwdelectricity.ru') { return; }
    if ((mode === 'xlpe-cable' || mode === 'mobile-hv-lab' || mode === 'hv-testing' || mode === 'power-transformer' || mode === 'instrument-transformer' || mode === 'hv-fuse' || mode === 'oil-breaker' || mode === 'capacitor-testing' || mode === 'tubular-arrester' || mode === 'power-quality' || mode === 'sks-testing') && (navigator.globalPrivacyControl || navigator.doNotTrack === '1')) { return; }
    if (typeof window.ym === 'function') {
      var payload = { service: config.label, url: window.location.origin + window.location.pathname };
      if (mode === 'paper-insulated-cable') { payload.service_id = '030'; }
      if (mode === 'xlpe-cable') { payload.service_id = '031'; }
      if (mode === 'mobile-hv-lab') { payload.service_id = '032'; }
      if (mode === 'hv-testing') { payload.service_id = '033'; }
      if (mode === 'power-transformer') { payload.service_id = '034'; }
      if (mode === 'instrument-transformer') { payload.service_id = '035'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'electrical_testing'; }
      if (mode === 'hv-fuse') { payload.service_id = '036'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'electrical_testing'; }
      if (mode === 'oil-breaker') { payload.service_id = '037'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'electrical_testing'; }
      if (mode === 'capacitor-testing') { payload.service_id = '038'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'electrical_testing'; }
      if (mode === 'power-quality') { payload.service_id = '040'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'power_quality'; }
      if (mode === 'sks-testing') { payload.service_id = '042'; payload.service_name = config.label; payload.service_category = 'Тестирование СКС'; payload.service_type = 'sks_testing'; }
      if (mode === 'tubular-arrester') { payload.service_id = '039'; payload.service_name = config.label; payload.service_category = 'Электролаборатория'; payload.service_type = 'technical_assessment'; }
      window.ym(114341229, 'reachGoal', name, payload);
    }
  }
  var price = document.querySelector('[data-fn-price]');
  if (mode === 'registration-etl' || mode === 'illumination' || mode === 'industrial' || mode === 'cable-repair' || mode === 'grounding-passport' || mode === 'soil-resistivity' || mode === 'protection-operation' || mode === 'phasing-ru' || mode === 'occupational-safety' || mode === 'fire-safety' || mode === 'grounding-loop' || mode === 'touch-step-voltage' || mode === 'paper-insulated-cable' || mode === 'xlpe-cable' || mode === 'mobile-hv-lab' || mode === 'hv-testing' || mode === 'power-transformer' || mode === 'instrument-transformer' || mode === 'hv-fuse' || mode === 'oil-breaker' || mode === 'capacitor-testing' || mode === 'tubular-arrester' || mode === 'power-quality' || mode === 'sks-testing') {
    document.querySelectorAll('[data-fn-price]').forEach(function (link) {
      link.addEventListener('click', function (event) {
        var target = document.getElementById(mode === 'tubular-arrester' ? 'tehnicheskoe-zadanie' : 'raschet-stoimosti');
        var task = link.getAttribute(mode === 'phasing-ru' ? 'data-equip' : 'data-fn-task');
        var select = form && form.elements.namedItem(mode === 'phasing-ru' ? 'nwd_ru_equipment' : mode === 'occupational-safety' ? 'nwd_os_task' : mode === 'cable-repair' ? 'nwd_cable_repair_task' : 'nwd_registration_task');
        if (select && task && Array.prototype.some.call(select.options, function (option) { return option.value === task; })) {
          select.value = task;
        }
        goal(config.priceGoal);
        if (target) {
          event.preventDefault();
          event.stopPropagation();
          target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        }
      }, true);
    });
    var sectionId = mode === 'sks-testing' ? 'parametry-testirovaniya' : mode === 'power-quality' ? 'pokazateli-kachestva' : mode === 'tubular-arrester' ? 'sostav-proverki' : (mode === 'power-transformer' || mode === 'instrument-transformer' || mode === 'hv-fuse' || mode === 'oil-breaker' || mode === 'capacitor-testing') ? 'sostav-ispytaniy' : mode === 'hv-testing' ? 'sostav-ispytaniy' : mode === 'mobile-hv-lab' ? 'vozmozhnosti-laboratorii' : mode === 'xlpe-cable' ? 'metody-ispytaniy' : mode === 'paper-insulated-cable' ? 'sostav-ispytaniy' : mode === 'touch-step-voltage' ? 'chto-izmeryaem' : (mode === 'occupational-safety' || mode === 'fire-safety') ? 'sostav-dokumentov' : mode === 'industrial' ? 'sostav-ispytaniy' : mode === 'illumination' ? 'protokol-osveshchennosti' : mode === 'registration-etl' ? 'svidetelstvo-etl' : mode === 'grounding-passport' ? 'sostav-pasporta' : mode === 'soil-resistivity' ? 'protokol-grunta' : (mode === 'protection-operation' || mode === 'phasing-ru' || mode === 'grounding-loop') ? 'sostav-proverki' : null;
    if (sectionId) document.querySelectorAll('a[href="#' + sectionId + '"]').forEach(function (link) {
      link.addEventListener('click', function (event) {
        if (mode === 'fire-safety' && event.isTrusted) { fireSafetyInterest('fire_safety_scope_click'); }
        if (mode === 'grounding-loop' && event.isTrusted) { groundingLoopInterest('grounding_loop_scope_click'); }
        if (mode === 'touch-step-voltage' && event.isTrusted) { touchStepInterest('touch_step_voltage_scope_click'); }
        if (mode === 'paper-insulated-cable' && event.isTrusted) { goal('click_test_scope'); }
        if ((mode === 'xlpe-cable' || mode === 'mobile-hv-lab' || mode === 'hv-testing' || mode === 'power-transformer' || mode === 'power-quality' || mode === 'sks-testing') && event.isTrusted) { goal('click_test_scope'); }
        if ((mode === 'instrument-transformer' || mode === 'hv-fuse' || mode === 'oil-breaker' || mode === 'capacitor-testing' || mode === 'tubular-arrester') && event.isTrusted) { goal('click_service_details'); }
        var target = document.getElementById(sectionId);
        if (target) {
          event.preventDefault();
          event.stopPropagation();
          target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        }
      }, true);
    });
  } else if (price) {
    if (config.scrollPrice) {
      price.addEventListener('click', function (event) {
        goal(config.priceGoal);
        var target = document.getElementById(mode === 'tubular-arrester' ? 'tehnicheskoe-zadanie' : 'raschet-stoimosti');
        if (target) {
          // The legacy mobile-menu handler also intercepts hash links.
          event.preventDefault();
          event.stopPropagation();
          target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        }
      }, true);
    } else {
      price.addEventListener('click', function () { goal(config.priceGoal); });
    }
  }

  if (mode === 'illumination' && typeof window.ResizeObserver === 'function') {
    var stickyPanel = document.querySelector('.ill-form-panel');
    if (stickyPanel) {
      // Keep the entire form below the actual header. Validation and textarea resizing can change its height.
      var updateSticky = function () {
        var header = document.querySelector('.page-header');
        var headerHeight = header ? header.getBoundingClientRect().height : 0;
        var top = Math.max(20, Math.ceil(headerHeight) + 20);
        stickyPanel.parentElement.style.setProperty('--ill-sticky-top', top + 'px');
        var fits = window.innerHeight >= stickyPanel.getBoundingClientRect().height + top + 20;
        stickyPanel.classList.toggle('ill-sticky-ready', window.innerWidth > 1000 && fits);
      };
      var stickyObserver = new window.ResizeObserver(updateSticky);
      stickyObserver.observe(stickyPanel);
      var stickyHeader = document.querySelector('.page-header');
      if (stickyHeader) { stickyObserver.observe(stickyHeader); }
      window.addEventListener('resize', updateSticky);
      updateSticky();
    }
  }

  function fireSafetyInterest(name) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    goal(name);
    document.dispatchEvent(new CustomEvent('nwd:fire-safety-interest', { detail: name }));
  }

  if (mode === 'fire-safety') {
    var started = false;
    if (form && typeof form.addEventListener === 'function') {
      form.addEventListener('input', function (event) {
        if (event.isTrusted && !started) { started = true; fireSafetyInterest('fire_safety_form_start'); }
      });
    }
    document.querySelectorAll('a[href^="mailto:"]').forEach(function (link) {
      link.addEventListener('click', function (event) { if (event.isTrusted) { fireSafetyInterest('fire_safety_email_click'); } });
    });
  }

  function groundingLoopInterest(name) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    goal(name);
    document.dispatchEvent(new CustomEvent('nwd:grounding-loop-interest', { detail: name }));
  }

  if (mode === 'grounding-loop') {
    var loopStarted = false;
    if (form && typeof form.addEventListener === 'function') {
      form.addEventListener('input', function (event) {
        if (event.isTrusted && !loopStarted) { loopStarted = true; groundingLoopInterest('grounding_loop_form_start'); }
      });
    }
    document.querySelectorAll('a[href^="mailto:"]').forEach(function (link) {
      link.addEventListener('click', function (event) { if (event.isTrusted) { groundingLoopInterest('grounding_loop_email_click'); } });
    });
    document.querySelectorAll('.gl-content [data-document]').forEach(function (button) {
      button.addEventListener('click', function (event) { if (event.isTrusted) { groundingLoopInterest('grounding_loop_document_preview'); } });
    });
  }

  function touchStepInterest(name) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    goal(name);
    document.dispatchEvent(new CustomEvent('nwd:touch-step-voltage-interest', { detail: name }));
  }

  if (mode === 'touch-step-voltage') {
    var touchStarted = false;
    if (form && typeof form.addEventListener === 'function') {
      form.addEventListener('input', function (event) {
        if (event.isTrusted && !touchStarted) { touchStarted = true; touchStepInterest('touch_step_voltage_form_start'); }
      });
    }
    document.querySelectorAll('a[href^="mailto:"]').forEach(function (link) {
      link.addEventListener('click', function (event) { if (event.isTrusted) { touchStepInterest('touch_step_voltage_email_click'); } });
    });
    document.querySelectorAll('.tsv-content [data-document]').forEach(function (button) {
      button.addEventListener('click', function (event) { if (event.isTrusted) { touchStepInterest('touch_step_voltage_document_preview'); } });
    });
    document.querySelectorAll('.tsv-content a[href="/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/"]').forEach(function (link) {
      link.addEventListener('click', function (event) { if (event.isTrusted) { touchStepInterest('touch_step_voltage_emergency_click'); } });
    });
    // Preserve the actual internal service referrer without introducing internal UTM tags.
    try {
      var referrer = new URL(document.referrer);
      if (referrer.origin === location.origin && referrer.pathname === '/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/' &&
          location.hash === '#raschet-stoimosti' && !navigator.globalPrivacyControl && navigator.doNotTrack !== '1') {
        goal('touch_step_voltage_from_emergency');
      }
    } catch (ignored) {}
  }

  if (config.phoneGoal) {
    document.querySelectorAll('a[href^="tel:"]').forEach(function (phone) {
      phone.addEventListener('click', function () { goal(config.phoneGoal); });
    });
  }
  if (config.reveal && window.IntersectionObserver && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) { if (entry.isIntersecting) { entry.target.classList.add('fn-visible'); observer.unobserve(entry.target); } });
    }, { threshold: 0.04 });
    document.querySelectorAll('[data-fn-reveal]').forEach(function (section) { observer.observe(section); });
    document.documentElement.classList.add('fn-motion');
  }
  if (!form || !window.diafan_ajax || !window.jQuery) { return; }
  form.elements.nwd_attribution.value = JSON.stringify(clean);
  var previous = window.diafan_ajax.before.feedback_add;
  var previousSuccess = window.diafan_ajax.success.feedback_add;
  var sent = new Set();
  function element(raw) { return raw && raw.jquery ? raw[0] : raw; }
  function message(text, ok) {
    var box = form.querySelector('[data-lead-error]');
    box.className = ok ? 'nwd-lead-success' : 'nwd-lead-error';
    box.setAttribute('role', ok ? 'status' : 'alert');
    box.textContent = text;
  }
  function fieldError(input, text) {
    if (!input) { message(text, false); return; }
    var box = document.getElementById(input.getAttribute('aria-describedby'));
    input.setAttribute('aria-invalid', 'true');
    if (box) { box.textContent = text; box.style.display = 'block'; }
  }
  function clearErrors() {
    form.querySelectorAll('.errors').forEach(function (box) { box.textContent = ''; box.style.display = 'none'; });
    form.querySelectorAll('[aria-invalid]').forEach(function (input) { input.removeAttribute('aria-invalid'); });
    message('', false);
  }
  function validate() {
    clearErrors();
    var phone = form.querySelector('[data-fn-field="phone"]');
    var email = form.querySelector('[data-fn-field="email"]');
    var value = phone.value.trim();
    var digits = value.replace(/\D/g, '');
    if (!value) { fieldError(phone, config.emptyPhone || 'Укажите телефон для связи.'); }
    else if (!/^\+?[0-9 ()\-]+$/.test(value) || digits.length < 10 || digits.length > 15 || value.length > 40) { fieldError(phone, config.invalidPhone || 'Проверьте номер телефона.'); }
    if (email.value.trim() && !email.validity.valid) { fieldError(email, 'Проверьте адрес электронной почты.'); }
    if (!form.elements.nwd_consent.checked) { fieldError(form.elements.nwd_consent, 'Подтвердите согласие на обработку персональных данных.'); }
    var invalid = form.querySelector('[aria-invalid="true"]');
    if (invalid) { invalid.focus(); return false; }
    return true;
  }
  window.diafan_ajax.before.feedback_add = function (raw) {
    if (element(raw) === form && !validate()) { return false; }
    // The common handler requires a trusted submit-button activation and blocks duplicates/autofill.
    return previous ? previous(raw) : false;
  };
  window.diafan_ajax.success.feedback_add = function (raw, response) {
    if (element(raw) !== form) { return previousSuccess ? previousSuccess(raw, response) : undefined; }
    clearErrors();
    if (response && response.result === 'success') {
      var request = form.elements.nwd_request_id.value;
      if (!sent.has(request)) { goal(config.submitGoal); distributionGoal('generate_lead'); sent.add(request); }
      form.reset();
      if (distribution) { delete clean.nwd_related_service; delete clean.nwd_cta_position; distribution = null; try { sessionStorage.removeItem('nwd_current_distribution'); } catch (ignored) {} }
      var bytes = new Uint8Array(16);window.crypto.getRandomValues(bytes);
      form.elements.nwd_request_id.value = Array.from(bytes, function (n) { return ('0' + n.toString(16)).slice(-2); }).join('');
      form.elements.nwd_attribution.value = JSON.stringify(clean);
      message(success, true);
    } else {
      var errors = response && response.errors;
      if (errors && Object.keys(errors).length) {
        Object.keys(errors).forEach(function (key) { fieldError(key === '0' ? null : form.elements.namedItem(key), errors[key]); });
        var invalid = form.querySelector('[aria-invalid="true"]');if (invalid) { invalid.focus(); }
      } else { message(failure, false); }
    }
    // Keep this inline form present; native handling and pop-up acknowledgement apply to other forms.
    return false;
  };
  window.jQuery(document).on('order_ajax_submit.error', function (event, raw) {
    if (element(raw) === form) { message(failure, false); }
  });
}());
