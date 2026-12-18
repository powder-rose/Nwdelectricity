# Quality Gate

Первый этап рефакторинга NWDElectricity. Цель: выявлять регрессии на
локальной копии и в PR, а не при обновлении рабочего сайта.

## Что запускается

| Проверка | Команда / окружение |
| --- | --- |
| Состав Git и секреты | `python scripts/check-repository.py` |
| Синтаксис PHP | `php scripts/lint-php.php` (PHP CLI 7.3 и Git) |
| Проверка самого test runner | `python scripts/test-quality-gate.py` |
| PHP-поведение и разметка | `python scripts/quality-gate.py --suite php` |
| JS, фотобанк и сборка редактора | `python scripts/quality-gate.py --suite frontend` |
| Bash-сценарии обновлений | `python scripts/quality-gate.py --suite shell` |
| Интеграция MySQL | Отдельный CI job с одноразовым MySQL 5.7.44 |

PHP-реестр `scripts/quality-gate-tests.json` содержит сценарии из
`scripts/test-*.php`, тест сортировки в SQLite из
`tools/article-sort/test-list.php` и дополнительные мобильные варианты.
Актуальное количество запусков: `python scripts/quality-gate.py --list`.
Каждая запись задаёт проверенный путь, разрешённые аргументы и ожидаемые
маркеры успеха. Пропущенный маркер, ненулевой exit code, timeout,
повторяющийся тест, неклассифицированный новый PHP-тест или недоступная
зависимость считаются ошибкой. Тесты запускаются в отдельных процессах,
поэтому фикстуры и глобальные классы разных тестов не конфликтуют.

Не путать количество запусков с числом отдельных утверждений внутри тестов.
Это проверка логики и синтетического HTML, не визуальная проверка браузера
и не полноценная загрузка сайта на рабочей БД.

## Локально на Windows с существующим Docker

Из корня проекта после применения патча, с уже запущенным локальным web:

```powershell
python scripts/check-repository.py
python scripts/test-quality-gate.py
python scripts/quality-gate.py --list
python scripts/quality-gate.py --suite php --php-mode docker
```

Режим docker использует именно имеющийся у команды локальный
`docker compose --env-file .local/docker.env -f compose.local.yaml exec -T -e NWD_LOCAL=1 -w /var/www/html web php`.
Он не меняет образы, контейнеры, config.php, БД или правила маршрутизации.
Если compose или локальная конфигурация отсутствуют, необходимо подготовить
локальный стенд отдельно; они не создаются этим патчем и не включают
действующие доступы в Git. PHP 7.3 CLI должен иметь dom, libxml, mbstring,
json, pdo_sqlite; отсутствие расширения приведёт к понятной ошибке, не к пропуску.

Для проверки редактора требуется Node.js 24 и npm:

```powershell
npm ci --prefix tools/panel-editor
python scripts/quality-gate.py --suite frontend
```

При наличии Bash в PATH:

```powershell
python scripts/quality-gate.py --suite shell
```

При наличии всех интерпретаторов в PATH можно запустить все три группы:
`python scripts/quality-gate.py`; для локального PHP в Docker –
`python scripts/quality-gate.py --php-mode docker`.
Проверку репозитория и полный PHP lint выполнять отдельно (см. таблицу);
полный lint использует Git внутри своего окружения.

Успех групп: `QUALITY_GATE_OK=php`, `QUALITY_GATE_OK=frontend`,
`QUALITY_GATE_OK=shell`. При неудаче будет указан конкретный файл и маркеры.
Не продолжать слияние, если какая-либо обязательная проверка не прошла.
Использовать Python 3.9+ (тот же минимум, что у репозиторного скрипта).

## Безопасность проверок

Обычный PHP-runner запускает только перечисленные offline-тесты. Аргумент
`--database` не разрешается в реестре. В тестах используются stub-объекты БД,
синтетические материалы, временные файлы и SQLite memory; существующие тесты
форм не отправляют реальные заявки и email. Дополнительные параметры PHP
отключают типичные сетевые функции, mail, URL fopen и прямые mysqli-вызовы.
Это дополнительная защита, не общая песочница. Новые тесты перед включением
в реестр нужно проверить на побочные эффекты.

CI создаёт отдельную **пустую** базу `nwd_quality_gate` в MySQL 5.7.44.
Служебные логин/пароль в workflow предназначены исключительно для одноразового
сервиса: это не доступы к сайту. В чистом checkout CI копирует
`config.example.php` в временный config.php, выполняет синтетический fixture
и удаляет config при завершении. `scripts/quality-gate-db.php` отказывается
от любых других имени БД, пользователя, адреса, неподходящего конфига
или непустой БД. Никаких очисток существующих таблиц нет.
В этом job проверяются SQL-дедупликация просмотра и паритет библиотечного
индекса, включая ожидаемые два публичных документа и исключения из каталога.

Не запускать fixture на существующей локальной или production БД.

`test-file-release.php` проверяет безопасную файловую установку, конфликт
и откат на одноразовых временных файлах. Он не подключается к GitHub/Beget.
Новый `tools/file-release/deploy-beget.sh` включён в существующий Bash lint
автоматически. См. [FILE_RELEASE.md](FILE_RELEASE.md).
При необходимости обычные `test-document-views.php --database` (временные
таблицы) и `test-document-library-index.php --database` (чтение каталога и
диспозабельный кеш) допускаются отдельно на проверенной локальной копии.
Сам Quality Gate не требует доступа к Beget, сторонним сервисам или реальным
пользовательским данным.

Для разделения API и сервиса статей добавлен один регрессионный сценарий:
`scripts/test-article-service.php`. Он использует SQLite в памяти и заглушки
CMS/планировщика; проверяет создание, повтор запроса, ревизии, адреса,
откат транзакции, ошибку кеширования после commit и удаление. Существующие
тесты сортировки и восстановления не дублируются. Тест не моделирует
конкурентные блокировки MySQL и не заменяет проверку локальной редакции.

## GitHub Actions

Имена прежних проверок **Git contents and secrets** и **PHP 7.3 syntax**
оставлены без изменений, поскольку текущие релизные сценарии их ожидают.
Добавлены четыре задачи: **Quality gate tooling and release syntax**,
**PHP 7.3 offline regression suite**, **Editor and public JavaScript**,
**MySQL 5.7 isolated integration**.

Сборка `node tools/panel-editor/build.mjs --check` проходит с write=false;
она проверяет построение редактора и публичного entry point, но не
перезаписывает ассеты и пока не проверяет их побайтное совпадение с Git.
Node-тест фотобанка выполняет локальную логику выбора и вставки снимков, а
не запрос к работающему API или платному подбору.

После первого зелёного прогона и ревью настроить обязательность новых
статусов в правилах ветки main. Изменять правила защиты ветки в этом патче
не требуется. Workflow не публикует код на сервер, не создаёт PR и не меняет
технологический стек production. Преднамеренной смены версии PHP пока нет.

## Добавление теста и стандарт приёмки

- При изменении бизнес-логики добавить позитивный и негативный сценарий.
- Новый offline PHP-тест регистрировать в JSON с уникальным маркером,
  печатаемым после всех утверждений. Не регистрировать сценарий, который
  подключается к рабочей БД или внешним сервисам.
- Для shell-тестов проверять desktop и mobile. Схемы с real SQL добавлять
  отдельно в изолированное окружение CI.
- Для HTML/SEO проверять реальные H1/canonical/robots/JSON-LD на локальной
  странице, а при правках UI – визуально на desktop/mobile.
- Проверки Git и синтаксиса остаются обязательными; все CI jobs должны быть
  зелёными до merge. Выпуск приложения на Beget отдельным подтверждённым
  действием; CI/docs сами по себе не требуют обновления production.
- Статический анализ PHP/TypeScript, реальные browser smoke-тесты и контроль
  совпадения сгенерированных файлов будут отдельными этапами. Не считать
  текущий gate их заменой.

## Изолированная интеграция установщиков (этап 7.4)

Offline-реестр остаётся прежним: 114 запусков. SQL-сценарий не включён в
`scripts/test-*.php` и не ослабляет ограничения offline Quality Gate.
В CI добавлена отдельная обязательная для приёмки проверка
**Installer MySQL 5.7 isolated integration** (PHP 7.3 и чистый MySQL 5.7.44).
Существующий job проверки библиотеки и счётчиков не изменён.

Локально, из корня проекта после `git apply --index`, на уже собранном
образе PHP 8.4 (Docker Desktop должен быть запущен):

```powershell
python scripts/integration/run-installers.py --php-image nwd-php84-lab-web
```

Для проверки исходного PHP 7.3 используйте образ существующего local web,
но не сам контейнер:

```powershell
$phpImage = (docker compose --env-file .local/docker.env -f compose.local.yaml images -q web | Select-Object -First 1)
if (!$phpImage) { throw "LOCAL_PHP_IMAGE_NOT_FOUND" }
python scripts/integration/run-installers.py --php-image $phpImage.Trim()
```

Нужны локальные образы `mysql:5.7.44` и PHP с mysqli/json/mbstring.
Runner не скачивает и не пересобирает образы; при отсутствии образа
остановится. Выбранный образ идентифицируется по SHA. Временная DB
потребует отдельные ресурсы Docker; существующие стенды и их тома
не останавливаются и не изменяются. В live lab не нужно синхронизировать
файлы: fixture читает проверенный Git index, а не .local/php84-lab/site.

Маркеры успешного завершения локального прогона:

```text
INSTALLER_SCHEMA_INTEGRATION_OK
INSTALLER_SERVICE_INTEGRATION_OK
INSTALLER_LIBRARY_INTEGRATION_OK
INSTALLER_INTEGRATION_OK=<число утверждений>
INSTALLER_INTEGRATION_CLEANUP_OK
```

Данные fixture создаются в пустой БД `nwd_installer_fixture` под
одноимённым непривилегированным пользователем. PHP-сценарий откажется
при другом адресе/имени/пользователе, версии MySQL не 5.7, отсутствии
явного флага или непустой БД. Не задавайте fixture-переменные для
подключения к существующему стенду: штатный runner сам задаёт временные
доступы. Для CI используются отдельные строго тестовые значения.

При обычном сбое runner удаляет только созданные им контейнеры и сеть.
При аварийном завершении Docker/ПК или ошибке cleanup не запускать
глобальный prune. Ресурсы fixture имеют имя `nwd-installer-it-*` и
метку `nwd.installer.fixture`; проверить их можно через
`docker ps -a --filter label=nwd.installer.fixture` и
`docker network ls --filter label=nwd.installer.fixture`. Удалять только
идентифицированные ресурсы прерванного прогона. Повторный запуск
использует новый пустой MySQL и новый случайный идентификатор.

Этот этап не меняет production PHP, SQL установщиков, схему сайта или
релизные манифесты. На Beget не запускать тестовый SQL и не переносить
fixture. Полные проверки CMS и миграций на реальном дампе остаются отдельной
задачей.

## Контракт журналирования редакции (8.2)

Добавлен один offline-сценарий `scripts/test-panel-diagnostics.php`:
`PANEL_DIAGNOSTICS_OK=`. Проверяются реальный адаптер HTTP-ошибок,
отсутствие событий для ожидаемых клиентских отказов, фиксированная
схема логов 5xx и отказ диагностического writer. Используются только
синтетические исключения и одноразовый лог (после теста удаляется);
настоящие настройки CMS, БД и рабочие логи не загружаются.
Итого 115 offline-запусков. Поддержка PHP 7.3 в CI сохраняется.

## Диагностика прикладных границ (8.3)

Добавлен `scripts/test-component-diagnostics.php` с маркером
`COMPONENT_DIAGNOSTICS_OK=`. Проверяются закрытые списки операций,
отдельные форматы HTTP/operation.failure, работа без класса PanelError,
фильтрация неизвестных операций и 4xx, отказ writer. Существующие
article-service и document-request дополнены фактической сверкой
одноразовых логов при синтетических сбоях. Сетевые отправки и
production-конфигурация не используются. Итого 116 offline-запусков.

## Изолированные проверки отказов (8.4)

Добавлены три offline-сценария (119 запусков):

- `test-diagnostic-feedback-faults.php` — `DIAGNOSTIC_FEEDBACK_FAULTS_OK=`;
- `test-diagnostic-http-faults.php` — `DIAGNOSTIC_HTTP_FAULTS_OK=`;
- `test-diagnostic-schedule-faults.php` — `DIAGNOSTIC_SCHEDULE_FAULTS_OK=`.

Вспомогательные файлы diagnostic-test-fixture.php и
diagnostic-worker-probe.php — не самостоятельные offline-тесты.
Последний проверяет реальный CLI entrypoint в фикстуре и намеренно
завершается кодом 1. Вызов только из check-diagnostics-lab.py, который
контролирует код, stdout, stderr и синтетическое событие.

Отдельно после запуска локального PHP 8.4 lab:
`python scripts/check-diagnostics-lab.py` (DIAGNOSTICS_LAB_84_OK).
Не добавлять эту проверку в offline CI: ей нужен существующий запущенный
локальный Docker-стенд. Полный порядок и ограничения описаны в
[DIAGNOSTICS.md](DIAGNOSTICS.md).

## Репозиторий каталога документов (этап 9.1)

Существующие offline-тесты классификации, индекса, поиска и разметки
сохраняются без изменения количества запусков.
В существующем MySQL job расширен `scripts/quality-gate-db.php`:
проверяются порядок и поля метаданных без payload, выборка payload
только для публичных ID и повторная проверка доступа после изменения
видимости между двумя запросами. Маркер — `LIBRARY_REPOSITORY_FIXTURE_OK`
вместе с прежним `QUALITY_DB_FIXTURE_OK=2`. Изменение доступа выполняется
только в пустой одноразовой БД этого job и возвращается до остальных
проверок; на локальной рабочей или production БД fixture не запускать.

После offline Quality Gate допускается отдельно на проверенном локальном
стенде сверить каталог с прежней полной выборкой:

```powershell
docker compose --env-file .local/docker.env -f compose.local.yaml exec -T -e NWD_LOCAL=1 -w /var/www/html web php scripts/test-document-library-index.php --database
```

Это чтение локальной БД и работа с одноразовым индексом. Маркер
`LIBRARY_INDEX_DATABASE_OK` подтверждает паритет, а не производительность
рабочего сайта. Проверить также поиск и фильтрацию в браузере.
