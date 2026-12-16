# Рекомендации по настройке проектов АСУ после обновления Debugbar до `akadjon/laravel-debugbar` `4.4.5.1`

Форк `akadjon/laravel-debugbar` обновлён до upstream `v4.4.5` и выпущен как `4.4.5.1` (namespace `Fruitcake\LaravelDebugbar`, php-debugbar 3.x, PHP 8.2+, Laravel 11–13).

Форк используют:
- `ASU_Turan-Main` (и его worktree),
- `ASU_Turan-College`.

У обоих сейчас закреплена версия `3.15.4.2`. Порядок обновления описан ниже.

## 1. Composer и обязательные breaking changes v4

- В `laravel/composer.json`:
  - указать `"akadjon/laravel-debugbar": "4.4.5.1"` в `require-dev`;
  - обновить VCS-URL на `https://github.com/akaDJon/laravel-debugbar.git`;
  - выполнить `composer update akadjon/laravel-debugbar --with-dependencies` — подтянутся `php-debugbar/php-debugbar` ^3.8 и новый `php-debugbar/symfony-bridge`, обновится `composer.lock`.
- Совместимость: `ASU_Turan-Main` использует PHP `^8.4` и Laravel `^12.20` — подходит. Для `ASU_Turan-College` проверить те же ограничения перед обновлением (v4 требует PHP `^8.2`, Laravel 11–13).
- В PR #2410 (`ASU_Turan-Main`): убрать `patches/composer/akadjon__laravel-debugbar__01.patch`, его запись из `extra.patches` и строку из `docs/core/project-structure.md`. Остаётся бамп зависимости и решение по `cache.values`.
- **Namespace изменился**: `Barryvdh\Debugbar` → `Fruitcake\LaravelDebugbar` (имя пакета форка остаётся `akadjon/laravel-debugbar`):
  - `laravel/bootstrap/providers.php`: `Fruitcake\LaravelDebugbar\ServiceProvider` вместо `Barryvdh\Debugbar\ServiceProvider`;
  - `laravel/config/app.php`: алиас `'Debugbar' => Fruitcake\LaravelDebugbar\Facades\Debugbar::class`;
  - `ASU_Turan-College`: обновить `laravel/.phpstorm.meta.php` (`Barryvdh\Debugbar\Console\ClearCommand` → новый namespace / перегенерировать IDE-мету);
  - обновить `docs/.../url-inventory.md` (ссылки на старые классы `Barryvdh\Debugbar\...`);
  - заодно закрыть старую проблему из security-audit: провайдер из `require-dev` зарегистрирован безусловно в `providers.php` — обернуть в `class_exists(...)` или убрать ручную регистрацию (в composer есть auto-discovery), чтобы `composer install --no-dev` не падал на проде.

## 2. Миграция `laravel/config/debugbar.php` (формат v3 → v4)

Лучше взять новый шаблон из форка и перенести поверх него проектные значения:

```bash
php artisan vendor:publish --provider="Fruitcake\LaravelDebugbar\ServiceProvider"
```

Публикация перезаписывает файл, поэтому делать с последующим diff/ручным переносом проектных настроек. Ключевое:

- **`collectors`**: массив полностью перекрывает дефолты пакета.
  - добавить новые ключи `inertia`, `ai`, `http_client` и выставить явно (`inertia` — по использованию, `ai` — `false`, если Laravel AI не используется, `http_client` — только если нужен, с маскированием);
  - удалить несуществующие в v4 `default_request`, `files`.
- **`hiddens` → `masked`**: `options.session.masked`, `options.symfony_request.masked`, `options.config.masked`.
  - В сессии обязательно сохранить `'_dump'`.
  - Legacy `hiddens` ещё поддерживается (`SessionCollectorProvider` конвертирует ключи), но лучше мигрировать на `masked`.
- **`options.cache.values`**:
  - выставить `false` (или `env('DEBUGBAR_OPTIONS_CACHE_VALUES', false)`);
  - именно значение `IWAOptions:getPrepared` добавляет ~118 КБ в дамп; локально можно включать через `.env`;
  - в текущем v3-конфиге проекта стоит `true`.
- **`options.db`**:
  - `explain` теперь bool (`env('DEBUGBAR_OPTIONS_DB_EXPLAIN_ENABLED', ...)`); старый массив `['enabled' => true]` имеет fallback, но лучше обновить (при `storage.enabled = false` EXPLAIN всё равно недоступен);
  - ключи `hints` и `show_copy` удалены;
  - сохранить `with_params`, `backtrace`, лимиты и остальные нужные опции.
- **Проектные настройки сохранить**:
  - `ajax_handler_auto_show => false`;
  - `defer_datasets => false`;
  - `capture_streamed => false` (нужен только для SSE/streamed и требует storage + open).
- **`except`**: добавить новые дефолты upstream `_boost/browser-logs`, `livewire-*/livewire.js` к `telescope*`, `horizon*`.
- **`storage`**:
  - сейчас захардкожено `'enabled' => false`; лучше перевести на `env('DEBUGBAR_STORAGE_ENABLED', false)`, чтобы локально можно было включать хранилище через `.env`;
  - с включённым storage работают History/OpenHandler и AJAX отправляет короткий `phpdebugbar-id`;
  - если оставлять `false` — 502 на HTML закрыт патчем `4.4.5.1`, но держите `cache.values = false` и помните про лимит 250 КБ на AJAX;
  - `storage.open` — только `null` (localhost/private) или callable, никогда `true` на публичном стенде;
  - удалить `hostname`/`port` socket-драйвера; при необходимости можно использовать драйвер `sqlite`.
- **Новые опции** оставить с безопасными дефолтами / проверить: `collect_jobs`, `use_dist_files`, `error_level`, `options.inertia.pages`, `options.events.listeners/excluded`, `options.http_client.masked/timeline`, `options.ai.values`, `options.views.timeline_duration`.
- Большинство параметров v4 читается из `DEBUGBAR_*` env, поэтому проектные переопределения удобно вынести в `.env`: `DEBUGBAR_ENABLED`, `DEBUGBAR_STORAGE_ENABLED`, `DEBUGBAR_OPTIONS_CACHE_VALUES`, `DEBUGBAR_COLLECTORS_*` и т.д.
- В закомментированных подсказках `AppServiceProvider` убрать `debugbar.collectors.files` (коллектор удалён); если где-то используется Octane — удалить `flush` для Debugbar из `config/octane.php`.

## 3. Проверка после обновления

- `grep -R "Barryvdh\\\\Debugbar" laravel` — не должно остаться в коде (только исторические docs при желании).
- `php artisan optimize:clear`, `composer dump-autoload`, проверить `php artisan route:list --path=_debugbar`.
- На dev-сервере:
  - `GET /login` → `200`;
  - в HTML есть inline `addDataSet`;
  - заголовков `phpdebugbar*` на HTML-ответе нет;
  - AJAX/JSON — заголовки debugbar на месте;
  - приложение открывается после `composer install`.
- Прогнать PHPUnit / curl_dusk / Dusk.
- Если какие-то проекты остаются на Laravel 10 / PHP < 8.2 — им 4.x нельзя, оставлять их на `3.15.4.3`.

## Контекст релиза форка `4.4.5.1`

- `67bcdeb` — `Merge upstream v4.4.5`.
- `d2df0cc` — портированы патчи форка:
  - `src/LaravelDebugbar.php::handleResponse()` — `sendDataInHeaders()` только для неинъектируемых (AJAX/JSON/не-HTML) ответов; HTML получает дамп только inline;
  - `src/DataCollector/QueryCollector.php::collect()` — маскирование `update \`<session.table>\` set \`payload\` = ...` с guard-ами для сообщений коллектора и `bindings = null`;
  - обновлены/добавлены тесты `tests/DebugbarTest.php`, `tests/DebugbarWithoutStorageTest.php`, `tests/DataCollector/QueryCollectorTest.php`.
- `8430944` — документация форка для `4.4.5.1`.
- `45e273e` — версия `4.4.5.1` в `composer.json`; тег `4.4.5.1` запушен в `origin`.
- Проверка: Pint `passed`; целевые тесты — 43 tests / 83 assertions, единственное падение — upstream-тест `testIsStorageOpenOnlyAllowsLocalAndPrivateIpsByDefault` (`::ffff:192.168.1.10`) из-за свежих Laravel 13 / Symfony 8; в upstream исправлено после `v4.4.5` коммитом `0e284bc` (#2107), к патчам форка не относится.
