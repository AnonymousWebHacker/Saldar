<?php

namespace App\Platform\Operations\Http\Admin;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\ConfigurationUrlParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PDOException;

class DatabaseMigrationController
{
    public function status(): JsonResponse
    {
        $ready = $this->configured();
        $config = config('database.connections.migration_pgsql');
        $preset = $ready && filled($config['url'])
            ? (new ConfigurationUrlParser)->parseConfiguration($config)
            : null;

        return response()->json([
            'ready' => $ready,
            'preset' => $preset === null ? null : [
                'host' => $preset['host'] ?? null,
                'port' => $preset['port'] ?? 5432,
                'database' => $preset['database'] ?? null,
                'username' => $preset['username'] ?? null,
            ],
        ]);
    }

    public function connection(DatabaseMigrationTargetRequest $request): JsonResponse
    {
        abort_unless($this->configured(), 409);

        try {
            $this->withTarget($request, fn () => DB::connection('migration_pgsql')->getPdo()->query('SELECT 1'));
        } catch (PDOException) {
            return response()->json(['result' => 'connection_error'], 422);
        }

        return response()->json(['result' => 'connected']);
    }

    public function validateMigration(DatabaseMigrationTargetRequest $request): JsonResponse
    {
        abort_unless($this->configured(), 409);

        $fingerprint = $this->fingerprint($request);
        if ($result = $this->withTarget($request, fn () => $this->copy('--validate'))) {
            return $result;
        }

        return response()->json([
            'result' => 'validated',
            'token' => Crypt::encryptString(json_encode([
                ...$fingerprint,
                'user' => $request->user()->getAuthIdentifier(),
                'expires' => now()->addMinutes(15)->timestamp,
            ], JSON_THROW_ON_ERROR)),
        ]);
    }

    public function execute(DatabaseMigrationTargetRequest $request): JsonResponse
    {
        abort_unless($this->configured(), 409);

        try {
            $validation = json_decode(Crypt::decryptString($request->header('X-Migration-Validation', '')), true);
        } catch (DecryptException) {
            $validation = null;
        }

        $fingerprint = $this->fingerprint($request);
        abort_unless(
            $validation
            && $validation['expires'] >= now()->timestamp
            && $validation['user'] === $request->user()->getAuthIdentifier()
            && $validation['snapshot'] === $fingerprint['snapshot']
            && $validation['target'] === $fingerprint['target'],
            409
        );

        return $this->withTarget($request, fn () => $this->copy('--execute')) ?? response()->json(['result' => 'copied']);
    }

    private function configured(): bool
    {
        return DB::getDriverName() === 'sqlite'
            && filled(config('database.migration_source'));
    }

    private function fingerprint(DatabaseMigrationTargetRequest $request): array
    {
        $source = config('database.migration_source');
        abort_unless(is_file($source) && is_readable($source), 409);
        abort_if(realpath($source) === realpath(DB::connection()->getDatabaseName()), 409);
        // The operator supplies a standalone backup, without a WAL sidecar.
        abort_if(is_file($source.'-wal'), 409);
        $digest = hash_file('sha256', $source);
        abort_if($digest === false, 409);

        return [
            'snapshot' => $digest,
            'target' => hash('sha256', json_encode($this->target($request), JSON_THROW_ON_ERROR)),
        ];
    }

    private function target(DatabaseMigrationTargetRequest $request): array
    {
        $config = config('database.connections.migration_pgsql');
        if (! $request->filled('host')) {
            abort_unless(filled($config['url']), 422);

            return $config;
        }

        return array_replace($config, $request->safe()->only(['host', 'port', 'database', 'username', 'password']), ['url' => null]);
    }

    private function withTarget(DatabaseMigrationTargetRequest $request, callable $operation): mixed
    {
        $key = 'database.connections.migration_pgsql';
        $original = config($key);
        config([$key => $this->target($request)]);

        try {
            return $operation();
        } finally {
            DB::purge('migration_pgsql');
            config([$key => $original]);
        }
    }

    private function copy(string $option): ?JsonResponse
    {
        $exit = Artisan::call('saldar:copy-sqlite-to-postgres', [
            'source' => config('database.migration_source'),
            '--target' => 'migration_pgsql',
            $option => true,
        ]);

        if ($exit !== 0) {
            return response()->json([
                'result' => 'copy_error',
                'detail' => trim(Artisan::output()),
            ], 422);
        }

        return null;
    }
}
