<?php

declare(strict_types=1);

namespace Fruitcake\LaravelDebugbar\Tests;

use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Illuminate\Support\Str;

class DebugbarWithoutStorageTest extends TestCase
{
    /**
     * Define environment setup.
     *
     * @param \Illuminate\Foundation\Application $app
     *
     * @return void
     */
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('debugbar.storage.enabled', false);

        // Force the Debugbar to Enable on test/cli applications
        $app->resolving(LaravelDebugbar::class, function ($debugbar) {
            $refObject = new \ReflectionObject($debugbar);
            $refProperty = $refObject->getProperty('enabled');
            $refProperty->setValue($debugbar, true);
        });
    }

    public function testHtmlResponseDoesNotSendDebugbarHeadersWithoutStorage()
    {
        $crawler = $this->call('GET', 'web/html');

        static::assertTrue(Str::contains($crawler->content(), 'debugbar'));
        static::assertTrue(Str::contains($crawler->content(), 'addDataSet'));
        static::assertEquals(200, $crawler->getStatusCode());

        foreach ($crawler->headers->all() as $name => $values) {
            static::assertStringStartsNotWith('phpdebugbar', $name, "Unexpected Debugbar header: {$name}");
        }
    }

    public function testJsonResponseSendsDataInHeadersWithoutStorage()
    {
        $crawler = $this->call('GET', 'api/ping');

        static::assertFalse(Str::contains($crawler->content(), 'debugbar'));
        static::assertEquals(200, $crawler->getStatusCode());
        static::assertNotEmpty($crawler->headers->get('phpdebugbar'));
    }
}
