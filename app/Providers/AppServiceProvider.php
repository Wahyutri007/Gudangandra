<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('warehouse.simulation')) {
            \App\Services\SimulationData::assertIsolatedConnection();
        }
        $this->app->booted(static function () {
            // Vite HMR owns development assets; its timestamp changes must not trigger Navigate's deployment reload.
            $attributes = static fn () => ['data-navigate-track' => Vite::isRunningHot() ? false : 'reload'];
            Vite::useScriptTagAttributes($attributes);
            Vite::useStyleTagAttributes($attributes);
        });
        app()->setLocale('id');
        \Carbon\Carbon::setLocale('id');
        \Illuminate\Support\Facades\Gate::define('manage', fn($u) => $u->active && $u->isAdmin());
        \Illuminate\Support\Facades\Gate::define('set-prices', fn($u) => $u->active && $u->isAdmin());
        \Illuminate\Support\Facades\Gate::define('reports', fn($u) => $u->active && $u->isAdmin());
        \Illuminate\Support\Facades\Gate::define('transact', function($u,$type) {
            if (!$u->active || !array_key_exists($type,config('warehouse.types'))) return false;
            return $u->isAdmin() || ($u->isCashier() && in_array($type,config('warehouse.warehouse_types'),true));
        });
        \Illuminate\Support\Facades\Blade::directive('rupiah', fn($expression) => "<?php echo 'Rp '.number_format((float)($expression), 2, ',', '.'); ?>");
    }
}
