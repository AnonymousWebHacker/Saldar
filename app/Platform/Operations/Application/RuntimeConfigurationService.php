<?php

namespace App\Platform\Operations\Application;

use App\Platform\Mail\Contracts\MailConfigurator;
use App\Platform\Pdf\Contracts\PdfConfigurator;
use App\Platform\Storage\Contracts\StorageConfigurator;
use Illuminate\Support\Facades\Schema;

class RuntimeConfigurationService
{
    private bool $schemaAvailable = false;

    public function __construct(
        private readonly MailConfigurator $mail,
        private readonly PdfConfigurator $pdf,
        private readonly StorageConfigurator $storage,
    ) {}

    public function apply(string $group): void
    {
        $configurator = match ($group) {
            'mail' => $this->mail,
            'pdf' => $this->pdf,
            'storage' => $this->storage,
        };

        try {
            // Installation can create the schema after Laravel has booted.
            if ($this->schemaAvailable || Schema::hasTable('users')) {
                $this->schemaAvailable = true;
                $configurator->applyGlobalConfig();
            }
        } catch (\Exception) {
            // The schema can still be incomplete during installation.
        }
    }
}
