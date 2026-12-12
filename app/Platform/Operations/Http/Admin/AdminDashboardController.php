<?php

namespace App\Platform\Operations\Http\Admin;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Platform\Http\Controller;
use App\Platform\Operations\Application\ActiveDatabaseConnection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class AdminDashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $version = preg_replace('~[\r\n]+~', '', File::get(base_path('version.md')));

        $dbDriver = DB::connection()->getDriverName();
        $dbVersion = $this->getDatabaseVersion($dbDriver);

        return response()->json([
            'app_version' => $version,
            'php_version' => phpversion(),
            'database' => [
                'driver' => $dbDriver,
                'version' => $dbVersion,
            ],
            'counts' => [
                'companies' => Company::count(),
                'users' => User::count(),
            ],
        ]);
    }

    public function database(ActiveDatabaseConnection $active): JsonResponse
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $name = $connection->getDatabaseName();

        return response()->json([
            'switch_enabled' => $active->enabled(),
            'can_restore' => $active->canRestore(),
            'preset_available' => filled(config('database.connections.migration_pgsql.url')),
            'driver' => $driver,
            'version' => $this->getDatabaseVersion($driver),
            'database' => $driver === 'sqlite' ? basename($name) : $name,
            'host' => $driver === 'sqlite' ? null : $connection->getConfig('host'),
            'port' => $driver === 'sqlite' ? null : $connection->getConfig('port'),
            'username' => $driver === 'sqlite' ? null : $connection->getConfig('username'),
        ]);
    }

    private function getDatabaseVersion(string $driver): ?string
    {
        try {
            return match ($driver) {
                'mysql' => DB::selectOne('SELECT VERSION() as version')?->version,
                'pgsql' => DB::selectOne('SHOW server_version')?->server_version,
                'sqlite' => DB::selectOne('SELECT sqlite_version() as version')?->version,
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }
}
