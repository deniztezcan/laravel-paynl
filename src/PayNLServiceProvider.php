<?php

namespace DenizTezcan\LaravelPayNL;

use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class PayNLServiceProvider extends BaseServiceProvider
{
    public function boot()
    {
        $this->publishes([
            __DIR__.'/../config/paynl.php' => config_path('paynl.php'),
        ], 'paynl-config');
    }

    public function register()
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/paynl.php',
            'paynl'
        );

        $this->app->bind('paynl', function () {
            return new PayNL();
        });
    }

    public function provides()
    {
        return ['paynl'];
    }
}