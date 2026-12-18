<?php

declare(strict_types=1);

namespace Fruitcake\LaravelDebugbar\Tests;

use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class DebugbarSessionStackTest extends TestCase
{
    /**
     * Define environment setup.
     *
     * @param \Illuminate\Foundation\Application $app
     *
     */
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('debugbar.storage.enabled', false);

        // Force the Debugbar to Enable on test/cli applications
        $app->resolving(LaravelDebugbar::class, function ($debugbar): void {
            $refObject = new \ReflectionObject($debugbar);
            $refProperty = $refObject->getProperty('enabled');
            $refProperty->setValue($debugbar, true);
        });

        /** @var Router $router */
        $router = $app['router'];
        $router->get('web/redirect', fn() => redirect('/web/html')->with('flash_message', 'Saved'));

        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $app->make(Kernel::class);
        $kernel->pushMiddleware(StartSession::class);
    }

    public function testRedirectStoresStackInLaravelSessionInsteadOfCookie(): void
    {
        $crawler = $this->call('GET', 'web/redirect');

        static::assertEquals(302, $crawler->getStatusCode());
        static::assertEmpty(array_filter(
            $crawler->headers->getCookies(),
            static fn(Cookie $cookie): bool => $cookie->getName() === 'PHPDEBUGBAR_STACK_DATA',
        ));

        $stack = $this->app['session']->driver()->get('PHPDEBUGBAR_STACK_DATA');
        static::assertIsArray($stack);
        static::assertNotEmpty($stack);

        // Flash data must survive the extra session write after RequestHandled
        static::assertSame('Saved', $this->app['session']->driver()->get('flash_message'));

        $cookies = [];
        foreach ($crawler->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        // Simulate a new HTTP request in the same PHP process (like Octane / real redirect)
        $debugbar = $this->app->make(LaravelDebugbar::class);
        $debugbar->setRequest($this->app['request']);
        $debugbar->reset();
        $refProperty = new \ReflectionProperty($debugbar, 'enabled');
        $refProperty->setValue($debugbar, true);

        $html = $this->call('GET', 'web/html', [], $cookies);

        static::assertEquals(200, $html->getStatusCode());
        static::assertTrue(Str::contains($html->content(), 'addDataSet'));
        static::assertTrue(Str::contains($html->content(), (string) array_key_first($stack)));
        static::assertFalse($this->app['session']->driver()->has('PHPDEBUGBAR_STACK_DATA'));
    }
}
