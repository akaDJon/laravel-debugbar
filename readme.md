# Форк akaDJon (`akadjon/laravel-debugbar`)

Форк пакета [fruitcake/laravel-debugbar](https://github.com/fruitcake/laravel-debugbar) (ранее `barryvdh/laravel-debugbar`), основанный на upstream-версии `4.4.5` (тег `v4.4.5`).
Пакет публикуется под именем `akadjon/laravel-debugbar` и подключается через Composer VCS с точной версией.
Ниже перечислены все изменения форка относительно upstream, сгруппированные по задачам.

## Версии форка

| Версия | Изменения |
|--------|-----------|
| `3.15.4.1` | Форк upstream `3.15.4`; переименование пакета в `akadjon/laravel-debugbar`, явная версия в `composer.json`. |
| `3.15.4.2` | Скрытие тяжёлого `payload` из запроса обновления сессии в QueryCollector. |
| `3.15.4.3` | Отправка данных Debugbar в заголовках только для не-HTML ответов; актуализированы и добавлены тесты. |
| `4.4.5.1` | Обновление базы до upstream `v4.4.5` (namespace `Fruitcake\LaravelDebugbar`, php-debugbar 3.x, Laravel 11–13, PHP 8.2+); оба патча и тесты портированы на новую архитектуру. |

## 1. Идентификация форка и версионирование

**Файлы:** `composer.json`.

**Проблема:** для подключения собственного форка через Composer VCS требуется уникальное имя пакета и однозначная версия. В upstream имя — `fruitcake/laravel-debugbar`, а поле `version` в `composer.json` отсутствует, поэтому при подключении форка по VCS возникала неопределённость с именем/версией и конфликт с оригинальным пакетом.

**Решение:** имя пакета изменено на `akadjon/laravel-debugbar`, добавлено и обновляется поле `version` (`3.15.4.1` → `3.15.4.3` → `4.4.5.1`). Релизы форка оформляются подписанными аннотированными тегами `x.y.z.N` на базе соответствующего upstream-тега. Namespace классов остаётся upstream-овским (`Fruitcake\LaravelDebugbar`).

Подключение в проекте:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/akaDJon/laravel-debugbar.git"
        }
    ],
    "require-dev": {
        "akadjon/laravel-debugbar": "4.4.5.1"
    }
}
```

> При переходе с ветки `3.x` на `4.x` нужно обновить ссылки на классы провайдера и фасада с `Barryvdh\Debugbar\...` на `Fruitcake\LaravelDebugbar\...` (если они регистрируются вручную).

## 2. Исключение тяжёлого `_dump` из вывода запроса обновления сессии

**Файлы:** `src/DataCollector/QueryCollector.php` (метод `collect()`, блок `IWAmod`), `tests/DataCollector/QueryCollectorTest.php`.

**Проблема:** при каждом запросе Laravel обновляет запись сессии запросом вида
``update `<session table>` set `payload` = ?``, причём в `payload` хранится сериализованный `_dump` большого размера. Запрос попадал в `QueryCollector` вместе с полным биндингом, из-за чего дамп Debugbar раздувался: росли потребление памяти, размер HTML-страницы/заголовков и время сериализации, а вкладка Queries становилась нечитаемой.

**Решение:** перед форматированием запросов `QueryCollector::collect()` находит запросы, начинающиеся с ``update `<session.table>` set `payload` = ``, и для вывода заменяет текст запроса и первый биндинг на заглушку `"..." (hidden because of _dump)`. На выполнение SQL это не влияет — меняется только отображение в панели; имя таблицы берётся из `config('session.table')`, поэтому учитываются кастомные имена таблицы сессий. В версии для `4.x` добавлены проверки, что элемент коллекции содержит строковый ключ `query` и массив `bindings` (коллектор также хранит информационные сообщения и запросы с усечёнными из-за soft limit биндингами). Поведение покрыто тестом `testItMasksSessionUpdatePayload`.

## 3. Данные Debugbar только в inline-вставке для HTML, заголовки — только для AJAX/не-HTML

**Файлы:** `src/LaravelDebugbar.php` (`handleResponse()`), `tests/DebugbarTest.php`, `tests/DebugbarWithoutStorageTest.php`.

**Проблема:** upstream безусловно вызывает `sendDataInHeaders(true)` до проверки возможности инъекции. При отключённом хранилище (`debugbar.storage.enabled = false`) php-debugbar не может отправить только короткий `phpdebugbar-id` и вынужден передавать весь датасет через заголовки: `rawurlencode(json_encode(data))` нарезается на заголовки `phpdebugbar*` по 4096 байт (лимит — 250 КБ). При этом для HTML-страниц дамп уже встраивается inline через `injectDebugbar()` → `JavascriptRenderer::render()` (`phpdebugbar.addDataSet(...)`). В результате каждый HTML-ответ дублировал полный дамп в HTTP-заголовках; при тяжёлом датасете (например, значения кэша ~118 КБ) это переполняло буфер заголовков FastCGI/Nginx (`fastcgi_buffer_size`), и dev-серверы отвечали `502 Bad Gateway` (в частности на `/login`).

**Решение:** условие безопасной инъекции вынесено в `$canInjectDebugbar` (те же проверки: `debugbar.inject`, HTML Content-Type, `!isJsonRequest()`, `!isJsonResponse()`, `getContent() !== false`, `getRequestFormat()`). `sendDataInHeaders(true)` теперь вызывается только когда инъекция невозможна — для AJAX/JSON/HTMX и прочих не-HTML ответов, а для HTML выполняется только `injectDebugbar()`. Это соответствует официальной схеме php-debugbar (HTML → inline renderer, AJAX → headers). Сбор и сохранение данных не теряются: при инъекции `render()` сам вызывает `getData()` → `collect()` (и сохранение в storage при включённом storage). Поведение при `debugbar.inject = false`, редиректах (`stackData()`) и для AJAX-ответов с HTML-контентом сохранено. Попутно убирается двойная сериализация дампа на HTML-страницах.

**Тесты:**
- `tests/DebugbarTest.php` — для HTML-ответов проверяется отсутствие `phpdebugbar-id` и наличие inline `addDataSet`; для JSON/HTMX с `Hx-Target` заголовок по-прежнему ожидается; добавлен `testItSendsDataInHeadersForAjaxHtmlRequest` (AJAX-запрос с HTML-ответом получает заголовки без инъекции).
- `tests/DebugbarWithoutStorageTest.php` — регрессионный тест для `debugbar.storage.enabled = false`: HTML-ответ не содержит ни одного `phpdebugbar*`-заголовка, JSON-ответ передаёт данные в заголовке `phpdebugbar`.

**Ограничение:** для неинъектируемых HTML-ответов (`debugbar.inject = false`, streamed/binary-ответы, нестандартный request format) заголовки по-прежнему отправляются как в upstream — при отключённом storage и очень большом дампе там теоретически возможно переполнение буфера. Для AJAX действует встроенный лимит php-debugbar 250 КБ (при превышении датасет заменяется на `{"error":"Maximum header size exceeded"}`).

---

# Оригинальная документация пакета (upstream)

## Debugbar for Laravel

![Unit Tests](https://github.com/fruitcake/laravel-debugbar/workflows/Unit%20Tests/badge.svg)
[![Packagist License](https://img.shields.io/badge/Licence-MIT-blue)](https://choosealicense.com/licenses/mit)
[![Latest Stable Version](https://img.shields.io/packagist/v/fruitcake/laravel-debugbar?label=Stable)](https://packagist.org/packages/fruitcake/laravel-debugbar)
[![Total Downloads](https://img.shields.io/packagist/dt/barryvdh/laravel-debugbar?label=Downloads)](https://packagist.org/packages/fruitcake/laravel-debugbar)
[![Fruitcake](https://img.shields.io/badge/Powered%20By-Fruitcake-b2bc35.svg)](https://fruitcake.nl)

This is a package to integrate [PHP Debug Bar](https://github.com/php-debugbar/php-debugbar) with Laravel.
It includes a ServiceProvider to register the debugbar and attach it to the output. You can publish assets and configure it through Laravel.
It bootstraps some Collectors to work with Laravel and implements a couple custom DataCollectors, specific for Laravel.
It is configured to display Redirects and Ajax/Livewire Requests, which are shown in a dropdown.
Read the [documentation](https://php-debugbar.com/docs) for more configuration options.

![Debugbar Dark Mode screenshot](https://github.com/fruitcake/laravel-debugbar/assets/973269/6600837a-8b2d-4acb-ab0c-158c9ca5439c)

> [!CAUTION]
> Use the DebugBar only in development. Do not use Debugbar on publicly accessible websites, as it will leak information from stored requests (by design).

> [!WARNING]
> It can also slow the application down (because it has to gather and render data). So when experiencing slowness, try disabling some of the collectors.

This package includes some custom collectors:

- QueryCollector: Show all queries, including binding + timing
- RouteCollector: Show information about the current Route.
- ViewCollector: Show the currently loaded views. (Optionally: display the shared data)
- EventsCollector: Show all events
- LaravelCollector: Show the Laravel version and Environment. (disabled by default)
- SymfonyRequestCollector: replaces the RequestCollector with more information about the request/response
- LogsCollector: Show the latest log entries from the storage logs. (disabled by default)
- FilesCollector: Show the files that are included/required by PHP. (disabled by default)
- ConfigCollector: Display the values from the config files. (disabled by default)
- CacheCollector: Display all cache events. (disabled by default)

Bootstraps the following collectors for Laravel:

- LogCollector: Show all Log messages
- SymfonyMailCollector for Mail

And the default collectors:

- PhpInfoCollector
- MessagesCollector
- TimeDataCollector (With Booting and Application timing)
- MemoryCollector
- ExceptionsCollector

It also provides a facade interface (`Debugbar`) for easy logging Messages, Exceptions and Time

## Installation

Require this package with composer. It is recommended to only require the package for development.

```shell
composer require fruitcake/laravel-debugbar --dev
```

> Note: The package name has changed to `fruitcake/laravel-debugbar`. If you're using `barryvdh/laravel-debugbar`,
> you can safely replace this with the new package name: `composer remove barryvdh/laravel-debugbar --dev --no-scripts`

Laravel uses Package Auto-Discovery, so doesn't require you to manually add the ServiceProvider.

The Debugbar will be enabled when `APP_DEBUG` is `true` and when the environment is not `production` or `testing`.

You can disable it in the config (`debugbar.enabled`) or by setting `DEBUGBAR_ENABLED` in your `.env`. See more options in `config/debugbar.php`
You can also set in your config if you want to include/exclude the vendor files also (FontAwesome, Highlight.js and jQuery). If you already use them in your site, set it to false.
You can also only display the js or css vendors, by setting it to 'js' or 'css'. (Highlight.js requires both css + js, so set to `true` for syntax highlighting)

#### Copy the package config to your local config with the publish command:

```shell
php artisan vendor:publish --provider='Fruitcake\LaravelDebugbar\ServiceProvider'
```

### Laravel with Octane:

Laravel Debugbar 4.x works out of the box with Octane. No need to add anything to your config.

If you're upgrading from Laravel Debugbar 3.x, remove the 'flush' config for Debugbar in `config/octane.php`.

## Usage

You can now add messages using the Facade (when added), using the PSR-3 levels (debug, info, notice, warning, error, critical, alert, emergency):

```php
Debugbar::info($object);
Debugbar::error('Error!');
Debugbar::warning('Watch out…');
Debugbar::addMessage('Another message', 'mylabel');
```

And start/stop timing:

```php
Debugbar::startMeasure('render','Time for rendering');
Debugbar::stopMeasure('render');
Debugbar::addMeasure('now', LARAVEL_START, microtime(true));
Debugbar::measure('My long operation', function() {
    // Do something…
});
```

Or log exceptions:

```php
try {
    throw new Exception('foobar');
} catch (Exception $e) {
    Debugbar::addThrowable($e);
}
```

There are also helper functions available for the most common calls:

```php
// All arguments will be dumped as a debug message
debug($var1, $someString, $intValue, $object);

// `$collection->debug()` will return the collection and dump it as a debug message. Like `$collection->dump()`
collect([$var1, $someString])->debug();

debugbar()->startMeasure('render','Time for rendering');
debugbar()->stopMeasure('render');
debugbar()->addMeasure('now', LARAVEL_START, microtime(true));
debugbar()->measure('My long operation', function() {
    // Do something…
});
```

If you want you can add your own DataCollectors, through the Container or the Facade:

```php
Debugbar::addCollector(new DebugBar\DataCollector\MessagesCollector('my_messages'));
// Or via the App container:
$debugbar = App::make('debugbar');
$debugbar->addCollector(new DebugBar\DataCollector\MessagesCollector('my_messages'));
```

By default, the Debugbar is injected just before `</body>`. If you want to inject the Debugbar yourself,
set the config option 'inject' to false and use the renderer yourself and follow https://php-debugbar.com/docs/rendering

```php
$renderer = Debugbar::getJavascriptRenderer();
```

Note: Not using the auto-inject, will disable the Request information, because that is added After the response.
You can add the default_request datacollector in the config as alternative.

## Enabling/Disabling on run time

You can enable or disable the debugbar during run time.

```php
\Debugbar::enable();
\Debugbar::disable();
```

NB. Once enabled, the collectors are added (and could produce extra overhead), so if you want to use the debugbar in production, disable in the config and only enable when needed.

> Note: by default Debugbar can only be enabled in debug mode and non-production environments. It's highly recommended to don't install this in production at all.
> If you really need to enable it in production, you can set `debugbar.force_allow_enable` to true, or set `DEBUGBAR_FORCE_ALLOW_ENABLE=true` in your .env.
> This will not enable the Debugbar, but will run the ServiceProvider bootstrap so you can enable it after booting.

## Storage

Debugbar remembers previous requests, which you can view using the Browse button on the right. By default, this only works for requests from localhost or a private network (e.g. Docker/Sail or your LAN).
To change this, set `debugbar.storage.open` (or `DEBUGBAR_OPEN_STORAGE`) to `true`/`false`, or use a callback.
Make sure you only do this on local development, because otherwise other people will be able to view previous requests.
In general, Debugbar should only be used locally or at least restricted by IP.
It's possible to pass a callback, which will receive the Request object, so you can determine access to the OpenHandler storage.

## Twig Integration

Laravel Debugbar comes with two Twig Extensions. These are tested with [rcrowe/TwigBridge](https://github.com/rcrowe/TwigBridge) 0.6.x

Add the following extensions to your TwigBridge config/extensions.php (or register the extensions manually)

```php
'Fruitcake\LaravelDebugbar\Twig\Extension\Debug',
'Fruitcake\LaravelDebugbar\Twig\Extension\Dump',
'Fruitcake\LaravelDebugbar\Twig\Extension\Stopwatch',
```

The Dump extension will replace the [dump function](https://twig.symfony.com/doc/3.x/functions/dump.html) to output variables using the DataFormatter. The Debug extension adds a `debug()` function which passes variables to the Message Collector,
instead of showing it directly in the template. It dumps the arguments, or when empty; all context variables.

```twig
{{ debug() }}
{{ debug(user, categories) }}
```

The Stopwatch extension adds a [stopwatch tag](https://symfony.com/blog/new-in-symfony-2-4-a-stopwatch-tag-for-twig) similar to the one in Symfony/Silex Twigbridge.

```twig
{% stopwatch "foo" %}
    …some things that gets timed
{% endstopwatch %}
```
