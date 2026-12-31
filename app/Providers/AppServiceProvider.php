<?php

namespace App\Providers;

use App\Models\ShopSetting;
use App\Models\User;
use App\Services\BackgroundSync;
use App\Services\MessageService;
use App\Services\NotificationService;
use App\Services\PermissionService;
use App\Support\ActivityLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Native\Desktop\Events\AutoUpdater\Error as UpdateError;
use Native\Desktop\Events\AutoUpdater\UpdateAvailable;
use Native\Desktop\Events\AutoUpdater\UpdateDownloaded;
use Native\Desktop\Events\AutoUpdater\UpdateNotAvailable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request, so the saved permissions are read from the database once.
        $this->app->scoped(PermissionService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The background sync writes while a bill is being saved. A bill that takes its turn from the start waits
        // for the other writer; one that reads first would fail with "database is locked".
        if (BackgroundSync::available() && config('database.connections.'.($db = config('database.default')).'.driver') === 'sqlite') {
            config(["database.connections.{$db}.transaction_mode" => 'IMMEDIATE', "database.connections.{$db}.busy_timeout" => 10000]);
            DB::purge($db);
        }

        // Every permission is a Gate ability: @can('pos.use'), ->middleware('can:pos.use'), $user->can('pos.use').
        foreach (array_keys(array_merge(...array_values(config('permissions.groups')))) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Page numbers in the app's own look (Laravel's default is made for Tailwind)
        Paginator::defaultView('partials.pagination');

        // Who changed what (Activity Log)
        ActivityLogger::register();
        Event::listen(Login::class, fn ($e) => ActivityLogger::record('login', 'user', $e->user->uuid ?? null, $e->user->name, [], $e->user));
        Event::listen(Login::class, fn ($e) => Cookie::queue(Cookie::forever(User::PIN_COOKIE, (string) $e->user->uuid)));
        Event::listen(Logout::class, fn ($e) => $e->user ? ActivityLogger::record('logout', 'user', $e->user->uuid ?? null, $e->user->name, [], $e->user) : null);

        View::composer('layouts.app', function ($view) {
            try {
                $view->with('shop', ShopSetting::current());
            } catch (QueryException) {
                $view->with('shop', null); // migrations have not run yet
            }
        });

        // The envelope and the bell
        NotificationService::watch();
        View::composer('partials.header', function ($view) {
            try {
                $view->with([
                    'unreadMessages' => array_sum(app(MessageService::class)->unread(auth()->user())),
                    'notifications' => app(NotificationService::class)->for(auth()->user()),
                ]);
            } catch (QueryException) {
                $view->with(['unreadMessages' => 0, 'notifications' => []]);   // migrations have not run yet
            }
        });

        Event::listen(UpdateAvailable::class, function ($event) {
            Cache::forever('update.status', 'available');
            Cache::forever('update.version', $event->version ?? null);
        });

        Event::listen(UpdateNotAvailable::class, function () {
            Cache::forever('update.status', 'none');
        });

        Event::listen(UpdateDownloaded::class, function () {
            Cache::forever('update.status', 'downloaded');
        });

        Event::listen(UpdateError::class, function () {
            Cache::forever('update.status', 'error');
        });
    }
}
