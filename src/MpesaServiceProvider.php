<?php

namespace Rootvikki\MpesaVerify;

use Illuminate\Support\ServiceProvider;
use Rootvikki\MpesaVerify\Console\ReconcileCommand;
use Rootvikki\MpesaVerify\Console\RegisterUrlsCommand;

class MpesaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mpesa-verify.php', 'mpesa-verify');
        $this->app->singleton(Mpesa::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/callbacks.php');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/mpesa-verify.php' => config_path('mpesa-verify.php')], 'mpesa-verify-config');
            $this->commands([ReconcileCommand::class, RegisterUrlsCommand::class]);
        }
    }
}
