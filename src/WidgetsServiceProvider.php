<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use FirstlightUI\Widgets\Console\CompileWidgetsCommand;
use FirstlightUI\Widgets\Console\RunWidgetActionCommand;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Native\Mobile\Events\App\AppForegrounded;
use Native\Mobile\Events\Screen\ScreenMounted;

final class WidgetsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/widgets.php', 'widgets');

        $this->app->singleton(Widgets::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/widgets.php' => config_path('widgets.php'),
        ], 'widgets-config');

        // Button presses PHP could not run when they happened run once a screen is up, and whenever the
        // app comes forward. Listening on the native router's events keeps queue workers, which
        // boot the app too, from taking the queue.
        $launched = false;

        Event::listen(ScreenMounted::class, function () use (&$launched): void {
            if (! $launched) {
                $launched = true;
                $this->app->make(Widgets::class)->runQueuedPresses();
            }
        });

        Event::listen(AppForegrounded::class, function (): void {
            $this->app->make(Widgets::class)->runQueuedPresses();
        });

        // Run by the native side through NativePHP's in-app runtimes, which are not always marked
        // as running in the console.
        $this->commands([RunWidgetActionCommand::class]);
        $_SERVER['PHP_SELF'] ??= 'artisan.php';

        if ($this->app->runningInConsole()) {
            $this->commands([CompileWidgetsCommand::class]);
        }
    }
}
