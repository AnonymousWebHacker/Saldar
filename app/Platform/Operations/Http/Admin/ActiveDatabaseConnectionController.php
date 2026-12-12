<?php

namespace App\Platform\Operations\Http\Admin;

use App\Platform\Operations\Application\ActiveDatabaseConnection;
use Illuminate\Database\ConfigurationUrlParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ActiveDatabaseConnectionController
{
    public function __construct(private readonly ActiveDatabaseConnection $active) {}

    public function test(DatabaseMigrationTargetRequest $request): JsonResponse
    {
        abort_unless($this->active->enabled(), 404);

        return $this->probe($request, $this->destination($request), true)
            ? response()->json(['result' => 'connected'])
            : response()->json(['result' => 'incompatible'], 422);
    }

    public function change(DatabaseMigrationTargetRequest $request): JsonResponse
    {
        abort_unless($this->active->enabled(), 404);
        $destination = $this->destination($request);

        if (! $this->probe($request, $destination, true)) {
            return response()->json(['result' => 'incompatible'], 422);
        }

        return $this->save($destination, false);
    }

    public function restore(Request $request): JsonResponse
    {
        abort_unless($this->active->enabled() && $this->active->canRestore(), 404);
        $previous = $this->active->previous();
        $original = config('database.connections.'.config('database.original_connection'));

        if (! $this->probe($request, $previous ?? (new ConfigurationUrlParser)->parseConfiguration($original), false)) {
            return response()->json(['result' => 'incompatible'], 422);
        }

        return $this->save($previous, true);
    }

    private function destination(DatabaseMigrationTargetRequest $request): array
    {
        $config = config('database.connections.migration_pgsql');
        if ($request->filled('host')) {
            return array_replace($config, $request->safe()->only(['host', 'port', 'database', 'username', 'password']), ['url' => null]);
        }

        abort_unless(filled($config['url']), 422);

        return (new ConfigurationUrlParser)->parseConfiguration($config);
    }

    private function probe(Request $request, array $config, bool $checkMigrations): bool
    {
        try {
            $target = DB::connectUsing('active_database_probe', $config, true);
            $user = $request->user();

            $targetUser = $target->table('users')->where('id', $user->getKey())
                ->where('email', $user->email)->where('role', 'super admin')->first(['password']);

            if (! $targetUser || ! hash_equals((string) $user->getAuthPassword(), (string) $targetUser->password)) {
                return false;
            }

            $targetMigrations = $target->table('migrations')->pluck('migration');
            $target->table('companies')->select('id')->limit(1)->get();

            return ! $checkMigrations || DB::table('migrations')->pluck('migration')->diff($targetMigrations)->isEmpty();
        } catch (RuntimeException) {
            return false;
        } finally {
            DB::purge('active_database_probe');
        }
    }

    private function save(?array $destination, bool $restore): JsonResponse
    {
        try {
            $this->active->update($destination, $restore);
        } catch (RuntimeException) {
            return response()->json(['result' => 'save_error'], 409);
        }

        return response()->json(['result' => 'saved']);
    }
}
