<?php

namespace App\Providers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Native\Desktop\Events\AutoUpdater\Error as UpdateError;
use Native\Desktop\Events\AutoUpdater\UpdateAvailable;
use Native\Desktop\Events\AutoUpdater\UpdateDownloaded;
use Native\Desktop\Events\AutoUpdater\UpdateNotAvailable;
use App\Models\ShopSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Services\PermissionService;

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
        if (\App\Services\BackgroundSync::available() && config('database.connections.' . ($db = config('database.default')) . '.driver') === 'sqlite') {
            config(["database.connections.{$db}.transaction_mode" => 'IMMEDIATE', "database.connections.{$db}.busy_timeout" => 10000]);
            \Illuminate\Support\Facades\DB::purge($db);
        }

        // Every permission is a Gate ability: @can('pos.use'), ->middleware('can:pos.use'), $user->can('pos.use').
        foreach (array_keys(array_merge(...array_values(config('permissions.groups')))) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Who changed what (Activity Log)
        \App\Support\ActivityLogger::register();
        Event::listen(\Illuminate\Auth\Events\Login::class, fn ($e) => \App\Support\ActivityLogger::record('login', 'user', $e->user->uuid ?? null, $e->user->name, [], $e->user));
        Event::listen(\Illuminate\Auth\Events\Login::class, fn ($e) => \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forever(User::PIN_COOKIE, (string) $e->user->uuid)));
        Event::listen(\Illuminate\Auth\Events\Logout::class, fn ($e) => $e->user ? \App\Support\ActivityLogger::record('logout', 'user', $e->user->uuid ?? null, $e->user->name, [], $e->user) : null);

        View::composer('layouts.app', function ($view) {
            try {
                $view->with('shop', ShopSetting::current());
            } catch (QueryException) {
                $view->with('shop', null); // migrations have not run yet
            }
        });

        // The envelope and the bell
        \App\Services\NotificationService::watch();
        View::composer('partials.header', function ($view) {
            try {
                $view->with([
                    'unreadMessages' => array_sum(app(\App\Services\MessageService::class)->unread(auth()->user())),
                    'notifications'  => app(\App\Services\NotificationService::class)->for(auth()->user()),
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
