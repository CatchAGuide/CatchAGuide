<?php

namespace App\Providers;

use App\Services\AdminNotificationService;
use App\Services\Crm\SalesOverview;
use App\Support\Backoffice\AdminShell;
use App\Support\Backoffice\BackofficeMenu;
use App\Support\Backoffice\ShellAwareUrlGenerator;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * The two admin shells: the old /admin and the new /backoffice (config/backoffice.php).
 * Both serve the same page views; AdminShell picks the layout and keeps links in the shell.
 */
class BackofficeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend('url', fn (UrlGenerator $url) => ShellAwareUrlGenerator::from($url));
    }

    public function boot(): void
    {
        // A handful of page scripts build admin URLs by hand.
        View::composer(['admin.*', 'backoffice.*'], function ($view) {
            $view->with('adminPath', AdminShell::basePath());
        });

        // Sales tiles and the short "To do today" list on the dashboard, while the CRM is on.
        View::composer('backoffice.pages.dashboard', function ($view) {
            $employee = auth('employees')->user();
            $view->with('salesOverview', config('crm.enabled') && $employee
                ? app(SalesOverview::class)->for($employee)
                : null);
        });

        View::composer('backoffice.layouts.app', function ($view) {
            $employee = auth('employees')->user();
            $menu = app(BackofficeMenu::class);
            $groups = $menu->groups($employee);
            $notifications = app(AdminNotificationService::class);

            $view->with([
                'backofficeMenu' => $groups,
                'backofficeTrail' => $menu->trail($groups),
                'backofficeUser' => $employee,
                'adminNotificationCount' => $notifications->unreadCount(),
                'adminNotifications' => $notifications->latestUnread(),
            ]);
        });
    }
}
