<?php

namespace Barryvdh\Debugbar\Tests;

use Barryvdh\Debugbar\LaravelDebugbar;
use Illuminate\Support\Str;

class DebugbarWithoutStorageTest extends TestCase
{
    /**
     * Define environment setup.
     *
     * @param  \Illuminate\Foundation\Application  $app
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
                $refProperty->setAccessible(true);
                $refProperty->setValue($debugbar, true);
        });
    }

    public function testHtmlResponseDoesNotSendDebugbarHeadersWithoutStorage()
    {
        $crawler = $this->call('GET', 'web/html');

        $this->assertTrue(Str::contains($crawler->content(), 'debugbar'));
        $this->assertTrue(Str::contains($crawler->content(), 'addDataSet'));
        $this->assertEquals(200, $crawler->getStatusCode());

        foreach ($crawler->headers->all() as $name => $values) {
            $this->assertFalse(str_starts_with($name, 'phpdebugbar'), "Unexpected Debugbar header: {$name}");
        }
    }

    public function testJsonResponseSendsDataInHeadersWithoutStorage()
    {
        $crawler = $this->call('GET', 'api/ping');

        $this->assertFalse(Str::contains($crawler->content(), 'debugbar'));
        $this->assertEquals(200, $crawler->getStatusCode());
        $this->assertNotEmpty($crawler->headers->get('phpdebugbar'));
    }
}
