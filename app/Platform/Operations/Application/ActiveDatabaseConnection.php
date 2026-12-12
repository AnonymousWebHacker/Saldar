<?php

namespace App\Platform\Operations\Application;

use App\Platform\Operations\Managed\ManagedMode;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class ActiveDatabaseConnection
{
    private ?string $loaded = null;

    public function enabled(): bool
    {
        return config('database.web_switch_enabled') && ! ManagedMode::enabled();
    }

    public function apply(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->loaded = $this->read();
        $connection = $this->state()['current'] ?? null;

        if ($connection !== null) {
            config(['database.connections.active_override' => $connection]);
            DB::setDefaultConnection('active_override');
        }
    }

    public function previous(): ?array
    {
        return $this->state()['previous'] ?? null;
    }

    public function canRestore(): bool
    {
        return array_key_exists('previous', $this->state());
    }

    public function update(?array $destination, bool $restoring = false): void
    {
        $lock = fopen($this->path().'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Could not lock the connection settings.');
        }

        try {
            if (! flock($lock, LOCK_EX) || $this->read() !== $this->loaded) {
                throw new RuntimeException('The active connection changed. Reload before trying again.');
            }

            $state = ['current' => $destination];
            if (! $restoring) {
                $state['previous'] = $this->state()['current'] ?? null;
            }

            File::replace($this->path(), Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)), 0600);
        } finally {
            fclose($lock);
        }
    }

    private function state(): array
    {
        return $this->loaded === null ? [] : json_decode(Crypt::decryptString($this->loaded), true, flags: JSON_THROW_ON_ERROR);
    }

    private function read(): ?string
    {
        return File::exists($this->path()) ? File::get($this->path()) : null;
    }

    private function path(): string
    {
        return storage_path('app/active-database.enc');
    }
}
