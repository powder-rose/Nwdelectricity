# 12.1. Аудит архитектуры специализированных страниц услуг

## Границы и воспроизводимость

Снимок исходников: main, `6885d117d64d5990ed8310696d150742a8d97efe`
(после 11.6). Проверены 138 исходных файлов по blob SHA GitHub: 119
файлов специализированных страниц и 19 общих/тестовых файлов.
Выборка 17 услуг взята из независимого `feedbackBaselineServices()`
в `scripts/feedback-contract-baseline.php`.

Это статический аудит, а не новый замер HTTP, визуальная приёмка или
изменение runtime. Количество строк — физические строки исходников
(включая пустые строки и комментарии), объём — несжатые байты
файлов UTF-8. Плотная запись PHP/HTML/CSS не отражает сложность
в строках; объём исходников не равен сетевому трафику.
Другие страницы услуг, главная, блог, библиотека и редакция не входят
в этот этап. Контракты серверной доставки зафиксированы отдельно
в [FEEDBACK_CONTRACTS.md](FEEDBACK_CONTRACTS.md).

## 1. Инвентарь

Все пути ниже относительно `custom/energo/`. Для каждой услуги
`stem` — имя PHP (дефис в mode заменён подчёркиванием);
`asset` — имя CSS/JS (исключение: rcd → rcd-service).

| Слой | Шаблон пути | Файлов | Байт | Строк |
| --- | --- | ---: | ---: | ---: |
| Шаблоны desktop | `themes/{stem}.php` | 17 | 16 945 | 174 |
| Обёртки mobile | `themes/m/{stem}.php` | 17 | 3 051 | 21 |
| PHP-рендереры | `themes/functions/show_{stem}_content.php` | 17 | 127 645 | 673 |
| Данные контента | `themes/{stem}_content.php` | 17 | 224 487 | 724 |
| PHP views форм | `modules/feedback/views/feedback.view.form_{stem}.php` | 17 | 60 522 | 595 |
| CSS | `css/{asset}.css` | 17 | 217 153 | 2 262 |
| JS | `js/{asset}.js` | 17 | 105 631 | 1 729 |
| **Итого** | | **119** | **755 434** | **6 178** |

CSS включает общий `phase-neutral.css` и 16 отдельных overlay.
Это не означает, что все 119 файлов или все строки следует удалять.
Данные, фотографии, документы, цены, ссылки и тексты уникальны.

### Карта услуг

Префикс всех маршрутов — `/services/`, завершающий слеш обязателен
для канонического URL. Группы JS A–D и форм I–II описаны ниже.
Версия JS: literal = фиксированный `?v=...`, mtime = `filemtime()`.
Кейсы — записи текущего PHP Quality Gate с именем данной услуги
в пути теста, не число внутренних assertions.

| Mode | Slug после /services/ | Stem PHP | Asset | JS | Форма | Версия JS | Кейсов |
| --- | --- | --- | --- | --- | --- | --- | ---: |
| phase-neutral | `izmerenie-petli-faza-nul` | phase_neutral | phase-neutral | A | I | literal | 3 |
| rcd | `proverka-uzo` | rcd | rcd-service | A | I | literal | 4 |
| power-tools | `ispytanie-elektroinstrumenta` | power_tools | power-tools | A | I | literal | 3 |
| laboratory | `elektroizmeritelnaya-laboratoriya` | laboratory | laboratory | B | II | mtime | 7 |
| insulation | `zamer-soprotivleniya-izolyatsii` | insulation | insulation | B | II | mtime | 6 |
| grounding | `proverka-soprotivleniya-zazemliteley` | grounding | grounding | B | II | mtime | 6 |
| breakers | `proverka-avtomaticheskikh-vyklyuchateley` | breakers | breakers | B | II | mtime | 6 |
| cables | `ispytanie-silovykh-kabelnykh-liniy-napryazheniem` | cables | cables | C | II | mtime | 6 |
| commissioning | `ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya` | commissioning | commissioning | D | II | mtime | 6 |
| tehotchet | `tekhnicheskiy-otchet-po-elektroizmereniyam` | tehotchet | tehotchet | D | II | mtime | 6 |
| continuity | `zamer-metallosvyazi` | continuity | continuity | D | II | mtime | 6 |
| lightning | `proverka-sistem-molniezaschity` | lightning | lightning | D | II | mtime | 6 |
| cablefault | `poisk-mesta-povrezhdeniya-kabelya` | cablefault | cablefault | D | II | mtime | 6 |
| avr | `ispytanie-ustroystv-avr` | avr | avr | D | II | mtime | 6 |
| relay | `proverka-releynoy-apparatury` | relay | relay | D | II | mtime | 6 |
| phasing | `proverka-fazirovki` | phasing | phasing | D | II | mtime | 6 |
| thermal | `teplovizionnoe-obsledovanie-elektrooborudovaniya` | thermal | thermal | D | II | mtime | 9 |

## 2. JavaScript: основной кандидат на унификацию

17 файлов используют общий контракт `data-fn-*` и тот же DIAFAN AJAX.
Нормализация для сравнения заменяет только литералы
`var success = '…'`, `service: '…'` и имя в `goal('…')`.
После неё файлы внутри каждой из 4 групп совпадают построчно.

| Группа | Страниц | Строк на файл | Поведение сверх общего ядра |
| --- | ---: | ---: | --- |
| A | 3 | 102 | Обычный клик по цене; IntersectionObserver/reveal с учётом reduced motion |
| B | 4 | 98 | Обычный клик по цене; отдельные цели Метрики для tel-ссылок |
| C | 1 | 95 | Только обычный клик по цене; без tel-цели и reveal |
| D | 9 | 104 | Клик по цене с capture; при существующем #raschet-stoimosti отмена действия/всплытия, scrollIntoView с учётом reduced motion |

Метод подсчёта: `difflib.SequenceMatcher(autojunk=False)` сопоставляет
нормализованный файл группы A с одним представителем каждой другой
группы; пересечение индексов совпадений содержит 94 строки.
Это 94 × 17 = 1 598 из 1 729 строковых вхождений (92,4%).
В счёт входят пробелы, комментарии и нормализованные литералы.
Не является обещанием удаления 92,4% кода либо ускорения загрузки.

Общее ядро и обязательства:

- Атрибуция: 7 разрешённых ключей (utm_source, utm_medium,
  utm_campaign, utm_content, utm_term, yclid, gclid), ограничение
  256 символов JS, проверка управляющих символов из query string,
  хранение в sessionStorage `nwd_service_attribution`, очистка
  текущего source при новом tagged URL, обработка недоступного storage,
  DNT/GPC для текущего clean. Текущий код не удаляет старое значение
  storage при пустом clean; изменение этой политики — отдельная задача,
  не часть механического переноса. Серверный валидатор не ослаблять.
- Выбор inline-формы, валидация телефона, email, согласия, показ
  ошибок/статуса, управление focus и AJAX callback.
- `before.feedback_add` цепляет прежний обработчик; сохраняются
  native-проверки/антидубликаты и поведение чужих форм. Не перезаписывать
  существующие хуки без делегирования. Успех специальной inline-формы
  возвращает false, чтобы не вызвать общий popup, и обновляет request ID
  через crypto. 17 текстов success совпадают с независимым эталоном.
- Общие `site.js`, `lead-forms.js` и `google-conversions.js`
  уже обслуживают другие режимы. site.js посылает
  `nwd:feedback-accepted` с `nwd_submission` до возврата из
  специализированного callback; GA4 слушает это событие независимо.
  Не менять критерий принятия GA4, тел/ценовые обработчики, дедупликацию,
  порядок и фазы DOM-событий. Метрика inline-успеха в текущих файлах
  использует `result === 'success'` и Set на клиенте — это другая
  граница; не заменять её новым определением конверсии.
- При дальнейшем релизе общий JS должен быть доступен до вызова
  конфигурации конкретной услуги. Не подключать все 17 конфигураций
  разом. У первых трёх страниц фиксированный query version JS:
  смена старого кода требует явного обновления ключа кэша.
  Остальные 14 используют filemtime.

### Точные цели Яндекс Метрики

Название цели — часть внешнего контракта, а не производная от mode.
В частности, tehotchet использует calc_click, а не price_click.
Пустая ячейка означает отсутствие отдельной tel-цели в JS услуги,
не отсутствие всех телефонных конверсий на странице.

| Mode | Цена/расчёт | Отправка формы | Телефон |
| --- | --- | --- | --- |
| phase-neutral | `faza_nul_price_click` | `faza_nul_form_submit` | — |
| rcd | `proverka_uzo_price_click` | `proverka_uzo_form_submit` | — |
| power-tools | `elektroinstrument_price_click` | `elektroinstrument_form_submit` | — |
| laboratory | `etl_price_click` | `etl_form_submit` | `etl_phone_click` |
| insulation | `izolyatsiya_price_click` | `izolyatsiya_form_submit` | `izolyatsiya_phone_click` |
| grounding | `zazemlenie_price_click` | `zazemlenie_form_submit` | `zazemlenie_phone_click` |
| breakers | `avtomaty_price_click` | `avtomaty_form_submit` | `avtomaty_phone_click` |
| cables | `kabelnye_linii_price_click` | `kabelnye_linii_form_submit` | — |
| commissioning | `ispytaniya_elektroustanovok_price_click` | `ispytaniya_elektroustanovok_form_submit` | — |
| tehotchet | `tehotchet_calc_click` | `tehotchet_form_submit` | — |
| continuity | `metallosvyaz_price_click` | `metallosvyaz_form_submit` | — |
| lightning | `molniezashchita_price_click` | `molniezashchita_form_submit` | — |
| cablefault | `poisk_kabelya_price_click` | `poisk_kabelya_form_submit` | — |
| avr | `avr_price_click` | `avr_form_submit` | — |
| relay | `releynaya_apparatura_price_click` | `releynaya_apparatura_form_submit` | — |
| phasing | `fazirovka_price_click` | `fazirovka_form_submit` | — |
| thermal | `thermal_survey_price_click` | `thermal_survey_form_submit` | — |

## 3. PHP: формы, оболочка, контент

**Формы:** все 17 view имеют по 35 строк. После нормализации пути
адаптера, имён фасадов Copy/Fields, префикса uniqid и значения
nwd_service остаются два точных варианта. Различаются лишь две строки:
группа I (3 услуги) выводит текстовую стрелку и фиксированное согласие;
группа II (14 услуг) — SVG-стрелку и согласие из Copy с точной ссылкой.
33 из 35 строк совпадают после нормализации (561 вхождение).

При извлечении общего renderer нельзя менять входные данные:

- DIAFAN guard, count(fields) == 4, site_id == 27 и отказ при
  непустом result['text']; отдельные Copy/Fields адаптеры и их тексты.
- Порядок native name/phone/email/textarea; реальные p<ID>, а не
  захардкоженные ID; обязательный телефон, ограничение длин, type,
  autocomplete, inputmode, escaping и aria-describedby/error IDs.
- module/action, form_tag, add_c=4l, nwd_service, nwd_request_id,
  nwd_attribution, tmpcode, уникальные ID экземпляров, unchecked
  required consent, honeypot p_name, сохранение настоящей CAPTCHA
  при условии, что native captcha не содержит тот же trap.
- Точное HTML-представление кнопки и ссылки согласия для I и II.
  Не объединять со стандартной модальной формой, формой «О нас»,
  запросом документа или формой site_id=31.

**Оболочка:** 17 desktop используют head/header/main/footer/modal/scripts
и service JS в конце. Общие классы body: page-inn page-editorial
page-phase-neutral; у 16 есть дополнительный page-<mode>.
У первых трёх хлебные крошки внутри renderer, у 14 остальных
в оболочке, не все имеют одинаковое дерево (например, сама лаборатория).
17 mobile-файлов используют тот же адаптивный desktop-шаблон:
16 явно через ABSOLUTE_PATH, laboratory — через Custom::path;
сохранить DIAFAN-разрешение шаблонов и существующие имена, назначенные БД.

**Маршруты и assets:** `themes/editorial_pages.php` определяет
специальные страницы по rewrite и fallback route->link, если rewrite
пуст. Сопоставление производится по точному очищенному URL path.
`isEditorial()` включает также другие страницы. `blocks/head.php`
выбирает базовый phase-neutral.css и 15 дополнительных overlay,
а rcd-service.css подключается в оболочке rcd. `blocks/modal.php`
имеет собственный список канонических путей для специализированного
callback и отдельную стандартную модальную форму.
`blocks/footer.php` учитывает isEditorial при подключении скриптов.
Объединять только презентационный allowlist после проверки условий.
Не подменять им серверную проверку native-темы/active-path из этапа 11.
Проверять head, footer, modal, scripts, порядок загрузки и отсутствие
случайного подключения service assets на иных URL.

**Контент:** сохранять 17 data-файлов и 17 renderer-фасадов.
Их размеры не дают основания вводить один универсальный schema
контента. У всех 17 обнаружен вывод JSON-LD. Требования: прежние URL,
H1–H3, meta/canonical, JSON-LD, крошки, цены, внутренние ссылки,
изображения/alt/размеры, документы, FAQ и порядок секций.
Общие HTML-фрагменты (например FAQ или кнопки) извлекать только
после сравнения фактического HTML; не переписывать индивидуальный текст.

## 4. CSS: отдельная фаза после PHP/JS

Общий phase-neutral.css уже существует. Overlay сохраняют индивидуальные
селекторы, сетки, отступы, фото и медиаправила. Для 10 overlay от cables
до thermal выполнено лексическое сравнение: заменить page-<mode> и
локальный префикс селектора (cbl/cmi/trp/ctn/lgt/cfl/avr/relay/phasing/
thermal) на одинаковые placeholders. В каждом файле взять уникальные
обрезанные строки, начинающиеся с точки или @media и содержащие
открывающую и закрывающую фигурные скобки. Пересечение — 24 строки.
Это кандидаты, включая частные правила крошек, FAQ, грида стоимости,
иконок и акцентов фото, но не полноценный AST CSS и не доказательство
эквивалентной каскадной семантики.

Не объединять все стили в один большой файл. Сначала вынести доказанно
одинаковые правила, сохранить scope, порядок, специфичность,
breakpoints, reduced motion и стили разных состояний. Не исправлять
дизайн попутно. Сравнить computed styles и реальные скриншоты.

## 5. Текущее тестовое покрытие и пробелы

`scripts/quality-gate-tests.json`: 128 записей, 98 сервисно-именованных
(сумма по карте); остаются общие тесты. У каждой из 17 есть PHP
render и behavior-тест. У 14 есть явно именованные desktop/mobile
shell кейсы (28 записей), page и public-тесты; первые 3 не имеют
такой выделенной пары shell в manifest. Это не означает полного
отсутствия проверок mobile у первых 3. Общий тест
`scripts/test-google-conversions.cjs` уже содержит сценарий для всех
17 inline-форм. Сохраняются также независимые contract/integration
проверки этапа 11. Они не заменяют DOM-поведение и визуальную приёмку.

Статический аудит не запускал браузер, реальные обращения или
изменения БД, не выполнял повторно Quality Gate. Маркеры ниже —
целевые условия для будущих выпусков, не результаты текущего запуска.

## 6. Порядок следующего рефакторинга

| Этап | Результат | Ограничение / gate |
| --- | --- | --- |
| 12.2a | Независимый JS behavior baseline четырёх групп и всех 17 конфигураций | Сначала тесты на прежнем коде, без реальных сетевых отправок |
| 12.2b | Единое клиентское ядро + небольшие конфигурации услуг A–D | Существующие callback, аналитика, атрибуция, интерфейс, cache busting; одна услуга за раз или сравнение всех 17 |
| 12.3 | Общий renderer двух вариантов формы; затем shell и presentation route/asset helpers | Старые PHP-фасады, mobile resolution, HTML и SEO; не менять server-side service registry |
| 12.4 | Малые доказанные CSS-извлечения в существующий общий слой | Без массовой смены классов, проверка каскада/состояний/адаптивности |
| 12.5 | Полная интеграционная и визуальная приёмка | 17 услуг × desktop/mobile, frontend/PHP gate, безопасный preflight на Beget, GET-smoke и статические assets |

12.2: тестировать отсутствие формы, валидацию и согласие, сетевые/JSON
ошибки, неуспешный ответ, успешную отправку, повтор, обновление ID,
делегирование чужих AJAX callbacks, цену с существующим и отсутствующим
якорем, capture/bubble, tel-цели, reduced motion/reveal, отсутствие
IntersectionObserver, состояние storage/помеченного URL и DNT/GPC,
события Метрики и GA4 (включая отсутствие второго принятия при replay).
Снять baseline до изменения, не генерировать эталон из нового кода.

12.3–12.5: сравнение нормализованного HTML с исключением
только случайных ID/токенов и version keys, формы/крошки/schema и SEO,
затем скриншоты на сопоставимых ширинах (например 360, 768, 1440 px),
отсутствие горизонтального overflow, фокус, FAQ, callback, шапка,
подвал и modal. Локально на Docker, затем PHP 7.3 на Beget; не
отправлять реальные заявки при автоматической приёмке.
Каждый runtime-релиз проходит PHP и frontend Quality Gate, PR/CI,
preflight и файловый deploy с rollback по существующему процессу.
Новые helper-файлы ставятся до вызывающих их файлов.
Не включать несвязанные изменения (robots.txt, SEO и прочее).

## Статус 12.1

Изменена только документация. PHP/JS/CSS, manifest Quality Gate,
release.json, БД и production не менялись. Ожидаемое число PHP
кейсов остаётся 128; файловый релиз на Beget не требуется.

## 7. Этап 12.2: эталон поведения и общее JS-ядро

До извлечения общего ядра закреплён исполняемый эталон
`scripts/test-service-page-behavior.cjs`. Контракты сверены с
`6f7dfd7fbd44b08c8a69cf155178b378ca7bd582`; следующий merge
`534cf2f404b66f3d9992c74870ece0fd0bef8315` изменил только robots.txt.
Сначала тесты выполнены на неизменённых 17 исходных JS-файлах, затем в том же PR — на новом общем ядре.

В fixture независимо закреплены mode, asset, canonical path, группы
A/B/C/D, метки услуги для Метрики (не обязательно совпадают с lead),
точные цели price/submit/tel и текст success. Node 24, встроенные
node:test и vm, без установки новых пакетов. 103 именованных теста:
1 для целостности fixture, по 6 групп проверок на каждую из 17 услуг.

| Проверка | Зафиксированное поведение |
| --- | --- |
| Клик и аналитика | Событие цены, фаза capture, якорь, reduced motion, отдельные tel-цели, точный Yandex payload |
| Reveal | Только группа A при доступном IntersectionObserver и обычной анимации |
| Атрибуция | 7 ключей, границы, tagged/untagged, недоступное хранилище, DNT/GPC, восстановление после reset |
| Валидация | Телефон, email, согласие, показ/очистка ошибок, focus, делегирование предыдущему before |
| AJAX callback | Серверные ошибки, сетевой отказ, чужая форма, повтор, смена ID, точный success и false |
| Интеграция | Реальные site.js + lead-forms.js + JS услуги + google-conversions.js; trusted activation, блокировка повторной отправки, GA4 acceptance/replay |

DOM и события моделируются небольшими детерминированными заглушками,
а обработчики AJAX и аналитики выполняются из реальных исходников.
Ни один сценарий не использует реальную БД, сеть, заявки или счётчики.
Это не полноценный браузер: native layout, реальные DOM events,
клиентский кэш, AJAX transport и скриншоты проверяются отдельно.

Отдельно зафиксированы прежние, неодинаковые условия Метрики и GA4.
При пустом clean прежнее значение sessionStorage не очищается.
Set защищает YM от повторного использования одного request ID, но
не означает дедупликацию произвольных повторных AJAX callback после
смены ID; GA4 при replay без nwd_submission не считает принятие.
Изменение этих политик не входит в механический рефакторинг.

При переносе изменена только точка загрузки JS услуги и добавлена
проверка корректного выбора режима (в том же тесте fixture). Ожидания
не пересчитывались по новой реализации. Все шесть групп для каждой
услуги и существующие Google conversions tests прошли после замены
на Node 24. В 14 существующих shell-тестах проверяется общий
версионированный URL и точный data-nwd-service; PHP suite не расширен.

В отдельной временной копии подтверждено, что 11 намеренных нарушений
(цели, capture, reveal, атрибуция, делегирование, дедупликация, статус,
network error, GA4 marker и общий guard) приводят к падению
соответствующих тестов. Эти поломки не включены в патч.

Frontend Quality Gate содержит дополнительную группу service JS.
PHP остаётся 128 кейсов. Этапы 12.2a и 12.2b объединены в одном PR.

### Новая реализация

- `custom/energo/js/service-page.js`: один файл, 250 строк, 14 842 байта
  вместо 1 729 строк и 105 631 байта в 17 старых файлах.
  Реестр содержит явные label, priceGoal, submitGoal, success и
  при необходимости phoneGoal, reveal, scrollPrice. Только точный mode
  из `document.currentScript.getAttribute('data-nwd-service')` выбирает
  запись. Неизвестный mode (включая имена prototype) или отсутствие
  script не запускают обработчики.
- 17 оболочек подключают одинаковый версионированный URL через
  filemtime() после общих blocks/scripts, передавая разные mode.
  Не меняются контент, CSS, route, PHP формы, mobile-обёртки, server
  feedback registry или общие site/lead/Google скрипты.
- Одна загрузка на страницу, тот же относительный порядок событий.
  Один файл больше прежнего индивидуального файла, но может
  переиспользоваться из браузерного кэша между услугами. Сокращение
  исходников не означает измеренное ускорение HTTP.
- 17 бывших JS-файлов удалены из Git (исторические SHA доступны).
  Исторические tools/<service>/release.json и установщики сохраняют
  исходные контрольные суммы и не являются новым release plan:
  применимы только к соответствующим старым ревизиям.
- Файловый release manifest: база 534cf2f4, 18 устанавливаемых файлов,
  сначала новый JS, затем 17 оболочек. Старые JS на Beget намеренно
  **не удаляются** в этом выпуске: закэшированный старый HTML и
  откат оболочек продолжат работать. Не включать удаление в
  file-release (он поддерживает только added/modified).
  Новые страницы не обращаются к этим старым URL.
- Проверка после merge: PHP/frontend Quality Gate, Beget preflight,
  сверка 18 staged файлов; после активации проверить 17 публичных
  URL (200, ровно один script, ожидаемый mode и версия, форма),
  доступность нового JS и неизменность старых скриптов до завершения
  отката/кэш-периода. Не отправлять реальные заявки в автоматических
  тестах. При ошибке использовать сохранённый backup.
  Отдельный merge robots.txt не входит в этот файловый релиз.

Поскольку runtime изменён, 12.2 требует релиза на Beget после CI.
После приёмки переход к 12.3.

## 12.3. Общая PHP-разметка и presentation routing

База 7a32eb9af95467478bd51e6e934f9ac12a535e6c (после выпуска 12.2).
Содержимое 17 услуг, CSS, JS и mobile wrappers не меняются.

- `modules/feedback/service-form-view.php`: общий вывод формы через
  существующие nwdFeedbackResolveService / nwdFeedbackServiceCopy /
  nwdFeedbackServiceFields. Все 17 исходных view делегируют ему с
  фиксированным mode. Сохранены исходные префиксы ID, контракт site_id,
  form_tag, request ID, атрибуция, tmpcode, нативные имена/типы/лимиты
  полей, ошибки, honeypot, genuine CAPTCHA и оба варианта кнопки и
  текста согласия. Серверный action/validation/delivery не меняются.
- `themes/service-page-shell.php`: общий вывод page-wrapper, body
  classes, head/header/footer/modal/scripts, индивидуальные breadcrumbs
  и content insert. У первых трёх услуг breadcrumbs по-прежнему внутри
  content renderer. На странице лаборатории отсутствует дополнительная
  ссылка на саму лабораторию. Старые desktop filenames и mobile wrappers
  остаются прежними. DIAFAN сначала eval-ит полный PHP-блок шаблона, затем
  обрабатывает полученные insert, поэтому общий компонент не вызывает
  get_function_in_theme повторно. RCD по-прежнему подключает
  rcd-service.css отдельно, после head; filemtime теперь действительно
  вычисляется native PHP, а не оставляется коротким echo-тегом в тексте
  внешнего parser_theme (он распознаёт только полные PHP-блоки).
- `NwdEditorialPages::specializedService()`: один явный allowlist
  прежних 17 путей, точное сопоставление после прежней нормализации
  rewrite/route fallback. Старые isX() остаются доступными. head/modal
  используют полученный mode, сохраняя порядок CSS, специальную ветку
  tehotchet, RCD и условие fallback Fancybox. Callback, остальные
  editorial-страницы и popup не меняются.
- Сокращение исходных форм (включая делегаты): 595 → 135 строк.
  Оболочки (включая делегаты): 174 → 132 строки. Это уменьшение
  дублирования, а не измеренный выигрыш HTTP.
- 39 runtime-файлов, в manifest сначала два новых компонента, затем
  presentation helpers/blocks, затем делегаты. Старые файлы не удаляются;
  robots.txt и миграции в релиз не входят.
- Статическое сопоставление исходных 17 form body, prefixes, 17 shell
  configurations и маршрутов выполнено по исходникам базовой ревизии.
  Существующие Node 24 тесты: 110/110 (103 service + 7 GA4). PHP Quality
  Gate и desktop/mobile проверка остаются обязательными перед merge;
  наличие статического совпадения не заменяет выполнение PHP.
  На Beget до активации проверить staged PHP и read-only render;
  после — HTTP smoke всех услуг, корректные CSS/JS/form markers и
  сохранённый backup.
