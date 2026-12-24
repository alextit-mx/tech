<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        foreach (['manage-users', 'manage-settings', 'view-margins', 'bulk-pricing', 'manage-categories', 'cancel-sales', 'view-all-cash'] as $ability) {
            Gate::define($ability, fn ($user) => $user->role === 'owner');
        }

        Gate::define('sell', fn ($user) => $user->is_active && in_array($user->role, ['owner', 'seller'], true));

        Gate::define('edit-products', fn ($user) => $user->is_active && in_array($user->role, ['owner', 'seller'], true));

        // Aquí y no en routes/: con `route:cache` (producción) los archivos de rutas no se ejecutan.
        // Cada mensaje del asistente cuesta dinero en OpenAI: límite por minuto y por día para cada visitante.
        RateLimiter::for('assistant', fn (Request $request) => [
            Limit::perMinute(12)->by('min:'.$request->ip()),
            Limit::perDay(150)->by('day:'.$request->ip()),
        ]);

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
