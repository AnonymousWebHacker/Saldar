<?php

namespace App\Platform\Pdf\Concerns;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Models\Address;
use App\Platform\Operations\Models\Setting;
use App\Platform\Pdf\Application\FontService;
use App\Platform\Pdf\Rendering\PdfHtmlSanitizer;
use App\Platform\Storage\Application\FileDiskService;
use App\Platform\Storage\Models\FileDisk;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * PDF behaviour shared by the documents that can be rendered and archived:
 * invoices, estimates and payment receipts.
 *
 * The host model supplies getPDFData() and getExtraFields(), owns the media
 * collection an archive is filed under, and answers to a "<collection>_number"
 * attribute. Everything here is written against that contract.
 */
trait GeneratesPdf
{
    /**
     * Answer with the archived PDF when one is reachable, otherwise render a
     * fresh copy. Either way the document is served inline, so a browser shows
     * it rather than downloading it.
     */
    public function getGeneratedPDFOrStream($collection_name)
    {
        $archived = $this->readArchivedPdf($collection_name);
        if ($archived === null && $this->archivesPdfOnRead()) {
            try {
                $archived = Cache::lock("pdf:{$collection_name}:{$this->getKey()}", 120)
                    ->block(15, function () use ($collection_name) {
                        $document = $this->fresh() ?? $this;

                        return $document->readArchivedPdf($collection_name)
                            ?? $document->renderPdfForRead($collection_name);
                    });
            } catch (LockTimeoutException) {
                $archived = $this->readArchivedPdf($collection_name);
            }
        }

        [$body, $file_name] = $archived ?? [
            $this->renderPdfBytes(), $this->{$collection_name.'_number'}.'.pdf',
        ];

        return response($body, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', sprintf('inline; filename="%s"', $file_name));
    }

    protected function archivesPdfOnRead(): bool
    {
        return false;
    }

    private function readArchivedPdf(string $collection): ?array
    {
        try {
            $archive = $this->currentPdfArchive($collection);
            $body = $archive ? Storage::disk($archive->disk)->get($archive->getPathRelativeToRoot()) : null;

            return is_string($body) && str_starts_with($body, '%PDF-')
                ? [$body, $archive->getCustomProperty('download_name', $archive->file_name)]
                : null;
        } catch (\Exception) {
            return null;
        }
    }

    private function currentPdfArchive(string $collection): ?Media
    {
        $archive = $this->getMedia($collection)->last();

        if (! $archive || ! $this->archivedPdfIsCurrent($archive->custom_properties)) {
            return null;
        }

        $fileDisk = FileDisk::find($archive->getCustomProperty('file_disk_id'));
        if (! $fileDisk) {
            return null;
        }

        app(FileDiskService::class)->registerDisk($fileDisk);

        return $archive;
    }

    private function renderPdfForRead(string $collection): array
    {
        $properties = $this->archivedPdfProperties();
        $body = $this->renderPdfBytes();
        $fileName = $this->{$collection.'_number'}.'.pdf';

        // Keep the on-demand copy on private storage. The global setting
        // still governs background archives on the administrator's disk.
        $disk = FileDisk::query()->where('type', FileDisk::DISK_TYPE_SYSTEM)
            ->where('driver', 'local')->where('name', '!=', 'public')->first();

        if ($disk) {
            $this->storePdfBytes($collection, $fileName, $body, $disk, $properties, true);
        }

        return [$body, $fileName];
    }

    private function renderPdfBytes(): string
    {
        $language = CompanySetting::getSetting('language', $this->company_id);
        App::setLocale($language);
        app(FontService::class)->ensureFontsForLocale($language);

        return $this->getPDFData()->output();
    }

    /**
     * Locate the newest archived PDF filed under a media collection, as long
     * as it is still current.
     *
     * A local disk yields a filesystem path; every other driver yields a URL
     * that stays valid for five minutes. Anything that goes wrong on the way —
     * a media row whose disk record has since been deleted included — is
     * reported as "nothing archived" rather than raised.
     *
     * @return Collection|false
     */
    public function getGeneratedPDF($collection_name)
    {
        try {
            $archive = $this->currentPdfArchive($collection_name);
            if (! $archive) {
                return false;
            }

            return collect([
                'path' => config("filesystems.disks.{$archive->disk}.driver") === 'local'
                    ? $archive->getPath()
                    : $archive->getTemporaryUrl(Carbon::now()->addMinutes(5)),
                'file_name' => $archive->getCustomProperty('download_name', $archive->file_name),
            ]);
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Render the document and file the result under a media collection.
     *
     * Archiving is opt-in installation-wide; switched off, this is a no-op
     * reporting zero. Otherwise the render is handed to the media library on the default disk.
     *
     * @return true|int|string true once filed, 0 when archiving is off, or the
     *                         failure message when the media library refused it
     */
    public function generatePDF($collection_name, $file_name, $deleteExistingFile = false)
    {
        if ((Setting::getSetting('save_pdf_to_disk') ?? 'NO') == 'NO') {
            return 0;
        }

        $disk = FileDisk::whereSetAsDefault(true)->first();
        if (! $disk) {
            return 0;
        }

        if ($this->archivesPdfOnRead()) {
            return Cache::lock("pdf:{$collection_name}:{$this->getKey()}", 120)
                ->block(15, function () use ($collection_name, $file_name, $disk) {
                    $document = $this->fresh() ?? $this;
                    if ($document->readArchivedPdf($collection_name) !== null) {
                        return true;
                    }

                    $properties = $document->archivedPdfProperties();

                    return $document->storePdfBytes(
                        $collection_name, $file_name.'.pdf', $document->renderPdfBytes(), $disk, $properties, true,
                    );
                });
        }

        return $this->storePdfBytes(
            $collection_name, $file_name.'.pdf', $this->renderPdfBytes(), $disk,
            $this->archivedPdfProperties(), $deleteExistingFile,
        );
    }

    private function storePdfBytes(string $collection, string $fileName, string $body, FileDisk $disk, array $properties, bool $replace): bool|string
    {
        try {
            $registered = app(FileDiskService::class)->registerDisk($disk);
            if ($this->archivesPdfOnRead()) {
                // Invoices share a directory, even across companies with the
                // same invoice number. Keep each archive's physical name unique.
                $properties['download_name'] = $fileName;
                $fileName = Str::uuid().'.pdf';
            }
            $archive = $this->addMediaFromString($body)
                ->withCustomProperties(['file_disk_id' => $disk->id, ...$properties])
                ->usingFileName($fileName)
                ->toMediaCollection($collection, $registered);

            if ($replace) {
                $this->clearMediaCollectionExcept($collection, $archive);
            }

            $this->unsetRelation('media');

            return true;
        } catch (\Exception $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Properties filed with an archive, which archivedPdfIsCurrent() reads
     * back. A document whose rendering depends on more than its own data
     * records that here.
     *
     * @return array<string, mixed>
     */
    protected function archivedPdfProperties(): array
    {
        return [];
    }

    /**
     * Whether an archive filed with these properties is still the PDF the
     * document would render now. The newest archive is served only if it is.
     *
     * @param  array<string, mixed>  $properties
     */
    protected function archivedPdfIsCurrent(array $properties): bool
    {
        return true;
    }

    /**
     * The placeholder map every document shares: the customer's two addresses,
     * the company and its address, the contact details, and one token per
     * custom-field slug carried by the document and by its customer.
     *
     * Where a document and its customer answer to the same slug, the customer's
     * answer is the one that survives. Every value is HTML-escaped, since the
     * result is substituted straight into markup.
     */
    public function getFieldsArray()
    {
        $customer = $this->customer;
        $shipping_address = $customer->shippingAddress ?? new Address;
        $billing_address = $customer->billingAddress ?? new Address;
        $company_address = $this->company->address ?? new Address;

        // Token suffix => the address attribute answering it. Shared by all
        // three address blocks; the name line is asked of the customer's only.
        $address_tokens = [
            'COUNTRY' => 'country_name',
            'STATE' => 'state',
            'CITY' => 'city',
            'ADDRESS_STREET_1' => 'address_street_1',
            'ADDRESS_STREET_2' => 'address_street_2',
            'PHONE' => 'phone',
            'ZIP_CODE' => 'zip',
        ];

        $fields = [];

        foreach (['SHIPPING' => $shipping_address, 'BILLING' => $billing_address] as $prefix => $address) {
            $fields['{'.$prefix.'_ADDRESS_NAME}'] = $address->name;

            foreach ($address_tokens as $token => $attribute) {
                $fields['{'.$prefix.'_'.$token.'}'] = $address->{$attribute};
            }
        }

        $fields['{COMPANY_NAME}'] = $this->company->name;

        foreach ($address_tokens as $token => $attribute) {
            $fields['{COMPANY_'.$token.'}'] = $company_address->{$attribute};
        }

        $fields['{COMPANY_VAT}'] = $this->company->vat_id;
        $fields['{COMPANY_TAX}'] = $this->company->tax_id;
        $fields['{CONTACT_DISPLAY_NAME}'] = $customer->name;
        $fields['{PRIMARY_CONTACT_NAME}'] = $customer->contact_name;
        $fields['{CONTACT_EMAIL}'] = $customer->email;
        $fields['{CONTACT_PHONE}'] = $customer->phone;
        $fields['{CONTACT_WEBSITE}'] = $customer->website;

        // The tax id token carries its own label, so a template printing it
        // does not have to translate one.
        $fields['{CONTACT_TAX_ID}'] = __('pdf_tax_id').': '.$customer->tax_id;

        foreach ([$this->fields, $customer->fields] as $answers) {
            foreach ($answers as $answer) {
                $fields['{'.$answer->customField->slug.'}'] = $answer->defaultAnswer;
            }
        }

        // The cast keeps a never-filled address line, custom field or tax id —
        // which arrives as null — out of htmlspecialchars(), where null is
        // deprecated on PHP 8.4 and fatal on 9. Every render used to emit those.
        return array_map(
            fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'),
            $fields
        );
    }

    /**
     * Resolve the placeholders in a stored format string — a note, an address
     * layout, an email body — and hand back PDF-ready markup.
     *
     * Tokens nothing answered to are dropped, along with the now-empty element
     * pairs they leave behind, and paragraphs are flattened to line breaks. The
     * result is sanitised, which also covers notes, since they arrive here too.
     */
    public function getFormattedString($format)
    {
        $placeholders = array_merge($this->getFieldsArray(), $this->getExtraFields());

        $markup = nl2br(strtr((string) $format, $placeholders));

        $markup = preg_replace('/{(.*?)}/', '', $markup);

        $markup = preg_replace("/<[^\/>]*>([\s]?)*<\/[^>]*>/", '', $markup);

        $markup = str_replace(['<p>', '</p>'], ['', '<br />'], $markup);

        // Sanitising here strips the SSRF vectors that can ride in on
        // user-supplied address fields, customer names and custom-field
        // answers, without every caller needing a wrapper of its own.
        return PdfHtmlSanitizer::sanitize($markup);
    }
}
