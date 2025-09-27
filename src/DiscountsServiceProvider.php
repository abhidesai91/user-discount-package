<?php
namespace Vendor\UserDiscounts;

use Illuminate\Support\ServiceProvider;

class DiscountsServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([
            __DIR__.'/../config/discounts.php' => config_path('discounts.php'),
        ], 'config');
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/discounts.php', 'discounts');

        $this->app->singleton('user-discounts', function ($app) {
            return new Services\DiscountManager();
        });
    }
}
