# Диагностика и наблюдаемость: аудит 8.1

Статический аудит исходников main на коммите
`46417763c4ba30eeb903cacbcc1b982044b22a52` после интеграционной приёмки
установщиков (7.4). Это инвентаризация диагностических каналов и план
проверок, а не утверждение о конфигурации Beget или содержимом работающей БД.

Этап не добавляет PHP-обработчиков, маршрутов, таблиц, записей журнала,
фоновых задач или внешних интеграций; не меняет HTML, SEO, HTTP-контракты,
права, формы, кеши, публикацию и существующий деплой. Локальные команды
ниже не запускают установщики, планировщик, рассылку или доставку заявок.

## Существующие каналы

| Область | Источник и текущий наблюдаемый сигнал |
| --- | --- |
| DIAFAN | `includes/developer.php`: обработчик PHP, fatal/AJAX, shutdown и файл `tmp/logs/errors.log`. `modules/log/admin/log.admin.inc.php` читает этот формат. |
| Вложенные операции CMS | `includes/backtrace.php`: отдельные временные обработчики и сбор трассировок; `modules/crontab/crontab.exec.php` использует Backtrace. |
| Редакция | `redaktsiya/lib/db.php`, `api.php`, `index.php`: управляемые PanelError, для остальных исключений — обобщённый ответ 503 и запись класса/кода в PHP error_log. |
| Публикация | `redaktsiya/lib/scheduling.php`, `schedule.php`: состояния публикации и heartbeat в panel_schedule / panel_schedule_worker; отдельные CLI-маркеры и self-test. |
| Публичные шаблоны | `custom/energo/themes/functions/show_panel_{article,journal,library}.php`: сообщения классов исключений в PHP error_log; обобщённый ответ 503. В `blog_article.php` сбой дополнительного блока библиотеки логируется без остановки статьи. |
| Просмотры | `redaktsiya/traffic.php`, `document-views.php`: короткие сообщения PHP error_log для неожиданного сбоя; ожидаемые отказы возвращают HTTP-коды. |
| Фотобанк | `redaktsiya/lib/photo-bank.php`: безопасные сообщения PanelError, включая 502/503. Ключ и тело ответа внешнего сервиса не попадают в эти сообщения. |
| Формы, почта, CRM | `custom/energo/modules/feedback/feedback.action.php`, `lead.php`, `boykov-hub.php`: этап записи заявки, очередь почты / Boykov Hub и попытки последующей отправки; сообщения PHP error_log. `modules/postman/postman.exec.php` хранит состояние, error и trace в очереди postman. |
| CLI и релиз | `scripts/installer-runtime.php`, `tools/file-release/deploy-beget.sh`: маркеры стадий, коды выхода и сообщения отката; резервные копии файлового релиза отдельно от web-root. |

PHP error_log, журнал Dev и журналирование состояния заданий — различные
источники. Зелёный HTTP smoke не доказывает, что доставка почты, cron или
публикация работоспособны. Наличие записи в outbox не доказывает доставку.

## Подтверждённые по коду замечания и приоритеты

### Высокий приоритет: граница публичного вывода и секретов

- `Dev::init()` задаёт display_errors=on и E_ALL. В `Dev::fatal()`
  и fatal-ветке `Dev::exception()` исходный текст ошибки / сведения
  о файле попадают в формирование HTML или AJAX-ответа; обычная проверка
  MOD_DEVELOPER в print_errors не охватывает весь fatal-вывод.
  Локальный debug при этом нужен для разработки: не выключать его
  глобально вместо разделения безопасного публичного и внутреннего вывода.
- `Dev::other_error_catcher()` и `Dev::print_errors()` учитывают флаги
  MOD_DEVELOPER, MOD_DEVELOPER_ADMIN и наличие cookie dev. В этих функциях
  наличие cookie само по себе не подтверждает личность администратора.
  Следует проверить фактическую авторизацию debug-режима отдельно.
- `Dev::log_errors()` пишет полный REQUEST_URI (в т.ч. query string),
  IP, host, user-agent, referer и исходное сообщение ошибки. В
  `Dev::backtrace_to_string()` скалярные аргументы вызовов включаются
  в строку трассировки. Ограничение длины и специальная маскировка
  mysqli_connect не являются общей защитой всех типов секретов.
  `scripts/test-cms-runtime-compatibility.php` уже проверяет частный
  случай маскировки и совместимость форматов трассировки; этот тест
  сохранить.
- Журнал Dev находится под web-root. В проверенном корневом .htaccess
  нет отдельного запрета на этот путь; вложенные правила и настройки
  сервера не установлены статическим аудитом. НЕ делать вывод о публичной
  доступности только из расположения файла. Проверить локальный HTTP
  доступ без чтения содержимого (см. ниже).
- В postman при SMTP включён SMTPDebug=1, а вывод доставки сохраняется
  в trace. В том же коде задана настройка SMTPOptions с отключёнными
  verify_peer / verify_peer_name и разрешёнными self-signed сертификатами.
  Это отдельный вопрос конфиденциальности и транспорта почты; проверить
  реальный режим SMTP и совместимость сертификатов на выделенном стенде.
  Не менять SMTP-настройки в этом этапе и не отправлять тестовые письма
  из production или копии рабочей БД.

### Средний приоритет: полнота и различимость событий

- `Dev::other_error_catcher()` возвращает true для ряда сообщений
  о соединении, а при выключенном debug выходит до вызова warning();
  shutdown использует только error_get_last(). Поэтому отсутствие
  строк в журнале нельзя приравнивать к отсутствию ошибок.
  В `Backtrace::init()` включается display_errors; восстановление
  прежнего значения в `Backtrace::deinit()` использует truthy-проверку сохранённого
  значения. Режимы обработки PHP 7.3 и 8.4 требуют регрессионных тестов.
- Большинство неожиданных ошибок в NWD уже маскируется классом/кодом
  вместо текста исключения. Это хорошая исходная граница. Однако
  отсутствует единая классификация компонентов и операций, а в
  `panelErrorResponse()` управляемые PanelError (включая 502/503 из
  фотобанка) не регистрируются в PHP error_log. Разделить ожидаемые
  4xx и операционные 5xx без создания шума из невалидных запросов.
- `panelSave()` обновляет кеш и завершает расписание после commit.
  При сбое этого этапа ответ может не подтверждать уже состоявшееся
  сохранение. Сохранять семантику requestId, revision и восстановления;
  различать в диагностике фазы до commit, после commit и очистки кеша.
- В `traffic.php` случайная очистка выполняется внутри общего try,
  в `document-views.php` у очистки отдельный catch. В первом случае
  ответ 503 возможен после выполнения записи события. Это не повод
  менять подсчёт просмотров на этапе аудита.
- У планировщика уже есть heartbeat и статусы. `schedule.php` выводит
  SCHEDULE_CHECK_FAILED при ошибке отдельного прохода и конечный
  SCHEDULE_CHECK_ERROR или OK по последнему проходу. Не интерпретировать
  только последний маркер как историю всего запуска; self-test проверяет
  наличие таблиц, но не публикует статьи.
- В обработчике формы отдельно происходят commit записи и отправка
  почты/CRM. В catch откат вызывается перед error_log, поэтому отказ
  отката может помешать записи первоначальной ошибки. Диагностика не
  должна повторно отправлять заявку или менять receipt/outbox.
- Лог Dev пытается ограничить файл размером 1 MiB при дописывании,
  но не гарантирует этот предел для одной большой записи и не
  документирует конкурентное обновление файла. При реорганизации
  учитывать штатный парсер `modules/log/admin` и политику хранения,
  не ломая его заменой формата без адаптера.

## Локальная базовая проверка PHP 8.4 (без конфигурационных значений и логов)

Работать только в проекте `nwd-php84-lab`, адрес `127.0.0.1:8081`.
Следующий PowerShell-блок запускает PHP через stdin в известном локальном
контейнере. Он не подключает config.php, CMS, БД или обработчики,
не использует внешнюю сеть и не пишет файлы. Он читает ограниченный
объём локального config.php в память исключительно для определения
литеральных объявлений двух флагов; значения остальных констант
не извлекаются и содержимое файла не выводится.

```powershell
$probe = @'
<?php
function flagIni($key) {
    $value = ini_get($key);
    if ($value === false) { return 'UNAVAILABLE'; }
    $value = strtolower(trim($value));
    if (in_array($value, array('', '0', 'off', 'no', 'false'), true)) { return 'OFF'; }
    if (in_array($value, array('1', 'on', 'yes', 'true'), true)) { return 'ON'; }
    return $value === 'stderr' ? 'STDERR' : 'OTHER';
}
echo 'AUDIT_PHP_VERSION=', PHP_VERSION, PHP_EOL;
echo 'AUDIT_PHP_SAPI=', PHP_SAPI, PHP_EOL;
foreach (array('display_errors', 'log_errors', 'zend.exception_ignore_args') as $key) {
    echo 'CLI_', strtoupper(str_replace('.', '_', $key)), '=', flagIni($key), PHP_EOL;
}
$destination = ini_get('error_log');
echo 'CLI_ERROR_LOG_TARGET=', !$destination ? 'DEFAULT' : ($destination === 'syslog' ? 'SYSLOG' : 'CONFIGURED'), PHP_EOL;
$allowed = array('MOD_DEVELOPER' => array(), 'MOD_DEVELOPER_ADMIN' => array());
$raw = false;
if (!is_link('config.php') && is_file('config.php')) {
    $raw = @file_get_contents('config.php', false, null, 0, 262145);
}
if (is_string($raw) && strlen($raw) <= 262144) {
    $tokens = array_values(array_filter(token_get_all($raw), function ($token) {
        return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
    }));
    for ($i = 0, $n = count($tokens); $i + 5 < $n; $i++) {
        $call = $tokens[$i];
        $name = $tokens[$i+2];
        if (!is_array($call) || $call[0] !== T_STRING || strtolower($call[1]) !== 'define'
            || $tokens[$i+1] !== '(' || !is_array($name) || $name[0] !== T_CONSTANT_ENCAPSED_STRING
            || $tokens[$i+3] !== ',') { continue; }
        $flag = substr($name[1], 1, -1);
        if (!array_key_exists($flag, $allowed)) { continue; }
        $value = $tokens[$i+4];
        $literal = is_array($value) && $value[0] === T_STRING && $tokens[$i+5] === ')'
            ? strtoupper($value[1]) : 'UNKNOWN';
        $allowed[$flag][] = in_array($literal, array('TRUE', 'FALSE'), true) ? $literal : 'UNKNOWN';
    }
    unset($tokens, $raw);
}
foreach ($allowed as $flag => $declarations) {
    echo 'CONFIG_LITERAL_', $flag, '=', count($declarations) === 1 ? $declarations[0] : 'UNKNOWN', PHP_EOL;
}
function auditPath($path) {
    $prefix = '';
    foreach (explode('/', $path) as $part) {
        $prefix = $prefix === '' ? $part : $prefix.'/'.$part;
        if (is_link($prefix)) { return 'SYMLINK_SKIPPED'; }
    }
    return is_file($path) ? 'FILE' : (is_dir($path) ? 'DIRECTORY' : 'ABSENT_OR_UNREADABLE');
}
foreach (array('tmp' => 'TMP', 'tmp/.htaccess' => 'TMP_RULES',
    'tmp/logs' => 'LOG_DIR', 'tmp/logs/.htaccess' => 'LOG_RULES',
    'tmp/logs/errors.log' => 'CMS_ERROR_LOG') as $path => $label) {
    $state = auditPath($path);
    echo 'LOCAL_', $label, '=', $state, PHP_EOL;
    if ($label === 'CMS_ERROR_LOG' && $state === 'FILE') {
        $bytes = @filesize($path);
        echo 'LOCAL_CMS_ERROR_LOG_BYTES=', $bytes === false ? 'UNKNOWN' : $bytes, PHP_EOL;
    }
}
echo 'DIAGNOSTICS_LOCAL_INVENTORY_COMPLETE', PHP_EOL;
'@
$probe | docker compose -p nwd-php84-lab -f .local/php84-lab/compose.json exec -T -w /var/www/html web php
if ($LASTEXITCODE -ne 0) { throw 'DIAGNOSTICS_LOCAL_INVENTORY_FAILED' }

# Только локальный HEAD, без файла журнала в выводе, без перехода по редиректам.
curl.exe --head --connect-timeout 5 --max-time 10 -sS -o NUL -w "LOCAL_LOG_HTTP=%{http_code}`n" "http://127.0.0.1:8081/tmp/logs/errors.log"
if ($LASTEXITCODE -ne 0) { throw 'LOCAL_LOG_HTTP_CHECK_FAILED' }
```

Интерпретация:

- CLI_* показывает настройки CLI, НЕ apache2handler. CONFIG_LITERAL_*
  показывает только единственное найденное статическое объявление, не
  вычисленный результат выполнения конфигурации (UNKNOWN допустим).
- LOCAL_CMS_ERROR_LOG=FILE / BYTES показывает только метаданные.
  ABSENT_OR_UNREADABLE не доказывает отсутствие логов в PHP/Apache,
  SYMLINK_SKIPPED означает, что связанный путь не обследован.
- LOCAL_LOG_HTTP 401/403 — доступ ограничен в данном локальном запросе;
  404 может означать отсутствие файла, отказ или маршрутизацию.
  200 для существующего файла — основание проверить правила в изоляции,
  а не доказательство утечки: ответ может быть HTML страницы CMS.
  Не запрашивать тело реального журнала. 3xx/5xx — результат
  неопределённый. Один HEAD не устанавливает правила для production.
- DIAGNOSTICS_LOCAL_INVENTORY_COMPLETE подтверждает выполнение
  инвентаризации, не безопасность сайта, не доступность служб и не QG.

В чат передаются только перечисленные строки-маркеры и HTTP-статус,
не содержимое config.php, журналов, phpinfo, заголовки авторизации,
SMTP-трассировки, адреса клиентов или данные заявок.

## Очередность дальнейшей работы

После проверки локального базиса предложен следующий порядок. Каждый
подэтап — отдельно согласованный патч, тесты, PR и merge, а изменение
production — только при необходимости и после отдельного preflight.

1. 8.2 — минимальный безопасный диагностический контракт: фиксированные
   события и допустимые поля вместо сырых сообщений, скрытие внутренних
   подробностей от публичных ответов, доступ к debug и ограничения
   журнала. Начать с репрезентативной области, не переписывать весь CMS.
   Сохранить коды HTTP, безопасные пользовательские сообщения, обычные
   debug-сценарии разработки и текущий журнал администратора.
2. 8.3 — подключение остальных NWD-границ: API, библиотека/просмотры,
   планировщик, заявки и почтовая очередь. Различать commit и действия
   после commit; ожидаемые 4xx не превращать в поток error_log.
   Не логировать формы, тексты статей, requestId сохранения, токены,
   query string, IP, заголовки и сырые ошибки внешних сервисов.
3. 8.4 — изолированные проверки отказов и сверка сигналов PHP/web/CLI.
   Только синтетические данные; никакой отправки клиентам и никакого
   изменения production ради теста. Проверка 7.3 и 8.4; отдельно
   учитывать фактические настройки web SAPI и правила доступа Beget.

Точный состав патчей 8.2–8.4 уточняется по результатам локального аудита.
Этот документ не является подтверждением устранения найденных рисков.

## Первый рабочий диагностический контур (этап 8.2)

В локальной инвентаризации 8.1 PHP 8.4.28 CLI сообщил
display_errors=OFF, log_errors=ON, zend.exception_ignore_args=OFF.
В файле конфигурации обнаружены литеральные MOD_DEVELOPER=TRUE и
MOD_DEVELOPER_ADMIN=FALSE. Локальный журнал CMS существует, присутствует
вложенный .htaccess. HEAD к журналу вернул 403. Это наблюдение
лаборатории, а не проверка действующих правил Beget или всех HTTP-методов.

Новый `redaktsiya/lib/diagnostics.php` подключается через `db.php`.
Он не меняет обработчики PHP и DIAFAN, конфигурацию или назначение
журнала. `panelErrorResponse($error, $operation)` сохраняет прежний
status и сообщение (контролируемый PanelError) либо прежний общий
ответ 503 (неожиданный сбой). Для существующих вызовов без второго
аргумента используется panel.unknown.

В PHP error_log появляется одна структурированная запись на вызов
адаптера с HTTP 5xx. Например (синтетическое событие):

```text
NWD_DIAGNOSTIC {"v":1,"event":"http.failure","component":"panel","operation":"api.dispatch","status":503,"kind":"database","dbCode":1045}
```

- v, event и component заданы модулем; операция — из закрытого набора
  api.bootstrap, api.auth, api.input, api.dispatch, api.response,
  page.session, page.reports, image.read; иначе panel.unknown.
- kind — фиксированное имя семейства исключений (service, database,
  json, type, php_warning, php_error, logic, runtime, other), не имя
  произвольного PHP-класса. dbCode содержит только целый код драйвера
  MySQL в диапазоне 0–65535 либо null. status — целое 500–599.
- Не читаются и не сериализуются сообщения исключений, stack trace,
  входные данные, текущий URL, запросы SQL, пароли, заголовки,
  идентификаторы статей и заявок, сохраняющий requestId или
  пользовательские поля. Ожидаемые отказы 4xx не создают запись.
  Управляемые 502/503 теперь видны как service.
- Назначение, права и ротация PHP error_log остаются под управлением
  окружения. Запись best effort: ошибка логирования не заменяет
  исходный HTTP-ответ; нет повторных попыток, отдельного файла или
  fallback с чувствительными данными. Успех функции не доказывает
  сохранение строки сервера. Не вводится ограничение частоты событий.
- API маркирует этап сбоя статическими значениями, не извлекая operation
  из query string. Разделение конкретных действий до/после SQL commit
  остаётся дальнейшей задачей; api.dispatch не утверждает, что запись
  статьи была отменена. Существующие публикация и восстановление
  по requestId не меняются.
- В этот подэтап не входят другие журналы PHP/DIAFAN, обработка
  необработанного fatal до try, debug-авторизация CMS, SMTP, cron,
  трассировки POST, формы или backend фотобанка. Существующий вывод
  контролируемых PanelError сохранён, а не подвергнут новой цензуре.
  Эти известные риски из аудита требуют отдельных работ.

### Проверки 8.2

`scripts/test-panel-diagnostics.php` зарегистрирован в offline Quality
Gate. Он загружает реальный db.php, но не вызывает panelDb(), проверяет
схему, ограничение операций и кода драйвера, отсутствие произвольных
строк и переводов строк, отказ тестового writer, отсутствие записей
для 4xx, фактическое логирование четырёх 5xx в одноразовый файл и
совместимость старых HTTP-кодов/сообщений. Только синтетические
исключения; конфигурация, БД и рабочие журналы не используются.
Код драйвера проверяется, когда доступен класс mysqli_sql_exception.

Локальный прогон:

```powershell
docker compose -p nwd-php84-lab -f .local/php84-lab/compose.json exec -T -w /var/www/html web php scripts/test-panel-diagnostics.php
```

Маркер PANEL_DIAGNOSTICS_OK=<число проверок>. В полном offline QG —
115 запусков, включая новую проверку. В CI остаётся PHP 7.3; локально
проверять PHP 8.4, вход в редакцию, список статей, планы публикаций,
заявки/статистику и просмотр существующих изображений. Проверять только
лабораторию; не имитировать сбой production или отправлять заявки ради
логов. Для интеграционной fixture установщиков добавлен diagnostics.php
в явный список файлов, схема/сами установщики остаются прежними.

### Файловый релиз

Манифест tools/file-release/release.json относится только к
запланированному выпуску 8.2, базовый коммит — итоговый main 8.1
71c0a55ea182801e802d5892b222e4ddeecb8ab3. Пять runtime-файлов
активируются в следующем порядке: diagnostics.php, db.php, api.php,
index.php, image.php. Откат — наоборот, чтобы не оставить отсутствующую
зависимость. Smoke — 200 и текст входа на /redaktsiya/index.php
без авторизации. Выпуск без миграций, без изменения конфигов и кешей.
Использовать существующий preflight, проверку GitHub и бэкап. Деплой
только после отдельного решения пользователя, зелёного CI и merge.
