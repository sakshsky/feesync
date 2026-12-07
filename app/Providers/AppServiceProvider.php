<?php
namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Claims and Passport migrations require transactional tables on shared hosts.
        config(['database.connections.mysql.engine' => 'InnoDB', 'database.connections.mysql.timezone' => '+00:00']);
    }

    public function boot(): void
    {
        Gate::define('use-family-fees', static fn ($user) => $user->feesync_role === 'parent');
        Gate::define('manage-school-notices', static fn ($user) => $user->feesync_role === 'admin');
        Passport::authorizationView(fn ($parameters) => view('mcp.authorize', $parameters));
    }
}
