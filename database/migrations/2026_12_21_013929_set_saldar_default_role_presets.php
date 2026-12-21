<?php

use App\Domains\Accounts\Application\RolePresetService;
use App\Domains\Accounts\Models\RolePreset;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $presets = app(RolePresetService::class);

        foreach (['owner' => ['Owner', 'Propietario'], 'manager' => ['Manager', 'Gerente']] as $key => [$previous, $title]) {
            $preset = RolePreset::query()->where('key', $key)->where('title', $previous)->first();

            if ($preset) {
                $preset->update(['title' => $title]);
                $presets->syncPreset($preset);
            }
        }

        if (! RolePreset::query()->where('key', 'trabajador')->exists()) {
            $presets->create('Trabajador', []);
        }
    }

    public function down(): void
    {
        // Preserve editable presets and any membership assigned since the upgrade.
    }
};
