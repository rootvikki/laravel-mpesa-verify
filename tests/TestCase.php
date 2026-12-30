<?php

namespace Rootvikki\MpesaVerify\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Base;
use Rootvikki\MpesaVerify\MpesaServiceProvider;
use Rootvikki\MpesaVerify\Testing\FakesMpesa;

abstract class TestCase extends Base
{
    use FakesMpesa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [MpesaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('mpesa-verify.consumer_key', 'key');
        $app['config']->set('mpesa-verify.consumer_secret', 'secret');
        $app['config']->set('mpesa-verify.stk.shortcode', '174379');
        $app['config']->set('mpesa-verify.stk.passkey', 'passkey');
        $app['config']->set('mpesa-verify.c2b.shortcode', '600984');
        $app['config']->set('mpesa-verify.callback_secret', str_repeat('s', 40));
        $app['config']->set('mpesa-verify.callback_base_url', 'https://shop.example');
    }
}
