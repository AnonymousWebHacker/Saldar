<?php

namespace App\Platform\Operations\Application;

use Closure;
use Illuminate\Config\Repository;

class RuntimeConfigRepository extends Repository
{
    private ?Closure $load = null;

    private array $loaded = [];

    public function loadRuntimeWith(Closure $load): void
    {
        $this->load = $load;
    }

    public function has($key)
    {
        $this->loadFor($key);

        return parent::has($key);
    }

    public function get($key, $default = null)
    {
        if (is_string($key)) {
            $this->loadFor($key);
        }

        return parent::get($key, $default);
    }

    public function getMany($keys)
    {
        foreach ($keys as $key => $default) {
            $this->loadFor(is_int($key) ? $default : $key);
        }

        return parent::getMany($keys);
    }

    public function set($key, $value = null)
    {
        // Load stored defaults before applying a caller's explicit override.
        foreach (is_array($key) ? array_keys($key) : [$key] as $option) {
            $this->loadFor($option);
        }

        parent::set($key, $value);
    }

    private function loadFor(string $key): void
    {
        if ($this->load === null) {
            return;
        }

        $group = match (true) {
            $key === 'mail', str_starts_with($key, 'mail.') => 'mail',
            $key === 'pdf', str_starts_with($key, 'pdf.') => 'pdf',
            $key === 'media-library', $key === 'media-library.disk_name',
            $key === 'filesystems', $key === 'filesystems.disks',
            str_starts_with($key, 'filesystems.disks.disk_') => 'storage',
            default => null,
        };

        if ($group === null || isset($this->loaded[$group])) {
            return;
        }

        // Configurators also read and write config, so mark the group first.
        $this->loaded[$group] = true;
        ($this->load)($group);
    }
}
