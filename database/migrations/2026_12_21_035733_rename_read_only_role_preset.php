<?php

use App\Domains\Accounts\Application\RolePresetService;
use App\Domains\Accounts\Models\RolePreset;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $this->rename('Read only', 'Solo lectura');
    }

    public function down(): void
    {
        $this->rename('Solo lectura', 'Read only');
    }

    private function rename(string $previous, string $title): void
    {
        $preset = RolePreset::query()->where('key', 'read-only')->where('title', $previous)->first();

        if ($preset) {
            $preset->update(['title' => $title]);
            app(RolePresetService::class)->copies($preset)->each->update(['title' => $title]);
        }
    }
};
