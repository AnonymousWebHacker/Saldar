<?php

use App\Platform\Operations\Models\Setting;
use App\Platform\Storage\Models\FileDisk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

test('a JSON request does not load delivery configuration and consumers can load each group once', function () {
    Setting::setSettings([
        'mail_driver' => 'smtp',
        'mail_host' => 'smtp.example.test',
        'mail_port' => 587,
        'from_mail' => 'delivery@example.test',
        'from_name' => 'Delivery',
        'pdf_orientation' => 'landscape',
    ]);

    FileDisk::query()->update(['set_as_default' => false]);
    $disk = FileDisk::factory()->create([
        'driver' => 'local',
        'set_as_default' => true,
        'credentials' => ['root' => 'runtime-configuration-test'],
    ]);

    $db = DB::connection();
    $db->enableQueryLog();

    try {
        $this->getJson('/api/ping')->assertOk();

        expect($db->getQueryLog())->toBe([]);

        $mail = Mail::mailer();
        expect(config('mail.from.address'))->toBe('delivery@example.test')
            ->and($mail->getSymfonyTransport())->toBeInstanceOf(EsmtpTransport::class);

        expect($db->getQueryLog())->toHaveCount(2);
        $db->flushQueryLog();

        expect(config('pdf.page.orientation'))->toBe('landscape');
        config(['pdf.page.orientation' => 'portrait']);
        expect(config('pdf.page.orientation'))->toBe('portrait')
            ->and($db->getQueryLog())->toHaveCount(1);
        $db->flushQueryLog();

        // Existing media can look up a dynamic disk before requesting the
        // default media destination, so resolve it through the filesystem.
        $diskName = 'disk_'.$disk->id;
        expect(config("filesystems.disks.{$diskName}.driver"))->toBe('local')
            ->and(config('media-library.disk_name'))->toBe($diskName)
            ->and($db->getQueryLog())->toHaveCount(1);
    } finally {
        $db->disableQueryLog();
    }
});
