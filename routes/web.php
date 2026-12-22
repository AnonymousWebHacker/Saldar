<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Sales\Application\InvoicePublicLinks;
use App\Domains\Sales\Http\Controllers\CustomerPortal\InvoicePdfController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

require app_path('Domains/Accounts/routes/web.php');
require app_path('Domains/Contacts/routes/web.php');

// Report PDF & Expense Endpoints
// ----------------------------------------------

Route::middleware('auth:sanctum')->prefix('reports')->group(function () {
    require app_path('Domains/Reporting/routes/web.php');

    require app_path('Domains/Purchases/routes/web.php');
});

// PDF Endpoints
// ----------------------------------------------

Route::middleware('pdf-auth')->group(function () {
    require app_path('Domains/Sales/routes/pdf.php');
    require app_path('Domains/Receivables/routes/pdf.php');
});

// customer pdf endpoints for invoice, estimate and Payment
// -------------------------------------------------

Route::get('/f/{token}', [InvoicePdfController::class, 'shortLink'])
    ->where('token', InvoicePublicLinks::TOKEN_PATTERN)
    ->name('invoice.short-link');

Route::prefix('/customer')->group(function () {
    require app_path('Domains/Sales/routes/public.php');
    require app_path('Domains/Receivables/routes/public.php');
});

// App installation metadata is public so browsers can read it before sign-in.
Route::get('/site.webmanifest', function () {
    $manifest = json_decode(file_get_contents(public_path('favicons/site.webmanifest')), true, 512, JSON_THROW_ON_ERROR);
    $name = trim((string) get_app_setting('admin_page_title'));
    $logo = get_app_setting('admin_portal_logo');

    if ($name !== '') {
        $manifest['name'] = $manifest['short_name'] = $name;
    }

    $manifest['id'] = '/';
    $manifest['start_url'] = '/';
    $manifest['scope'] = '/';

    if ($logo) {
        $iconVersion = hash('sha256', $logo.'|'.get_app_setting('install_icon_background'));

        foreach ($manifest['icons'] as &$icon) {
            $size = (int) $icon['sizes'];
            $icon['src'] = route('site.install-icon', ['size' => $size, 'v' => $iconVersion], false);
            if (! function_exists('imagecreatefromstring')) {
                unset($icon['type'], $icon['sizes']);
            }
        }
        unset($icon);
    }

    return response()->json($manifest, 200, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'no-cache',
    ]);
})->name('site.manifest');

Route::get('/app-install-icon/{size}.png', function (string $size) {
    $logo = get_app_setting('admin_portal_logo');
    $disk = Storage::disk('public');
    $default = $size === '180' ? 'apple-touch-icon.png' : "android-chrome-{$size}x{$size}.png";

    if (! $logo || ! $disk->exists($logo)) {
        return response()->file(public_path('favicons/'.$default));
    }

    if (! function_exists('imagecreatefromstring')) {
        return redirect()->to(asset('storage/'.$logo));
    }

    $source = @imagecreatefromstring($disk->get($logo));
    if ($source === false) {
        return response()->file(public_path('favicons/'.$default));
    }

    $edge = (int) $size;
    $scale = $edge / max(imagesx($source), imagesy($source));
    $width = max(1, (int) round(imagesx($source) * $scale));
    $height = max(1, (int) round(imagesy($source) * $scale));
    $icon = imagecreatetruecolor($edge, $edge);
    $background = (string) get_app_setting('install_icon_background');

    if (preg_match('/^#[0-9a-fA-F]{6}$/D', $background)) {
        $rgb = hexdec(substr($background, 1));
        imagefill($icon, 0, 0, imagecolorallocate($icon, ($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255));
    } else {
        imagealphablending($icon, false);
        imagesavealpha($icon, true);
        imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
    }
    imagecopyresampled($icon, $source, intdiv($edge - $width, 2), intdiv($edge - $height, 2), 0, 0, $width, $height, imagesx($source), imagesy($source));

    return response()->stream(fn () => imagepng($icon), 200, [
        'Content-Type' => 'image/png',
        'Cache-Control' => 'no-cache',
    ]);
})->whereIn('size', ['180', '192', '512'])->name('site.install-icon');

// Setup for installation of app
// ----------------------------------------------

require app_path('Platform/Operations/Installation/routes/web.php');

// Registration via invitation (serves SPA)
// -------------------------------------------------

Route::get('/register', function () {
    return view('app');
})->middleware(['install']);

// Move other http requests to the Vue App
// -------------------------------------------------

// Explicit module web routes can protect a page before the SPA fallback.
Route::get('/admin/{vue?}', function () {
    return view('app');
})->where('vue', '[\/\w\.-]*')->fallback()->name('admin.dashboard')->middleware(['install', 'redirect-if-unauthenticated']);

Route::get('{company:slug}/customer/{vue?}', function (Company $company) {
    return view('app')->with([
        'customer_logo' => get_company_setting('customer_portal_logo', $company->id),
        'current_theme' => get_company_setting('customer_portal_theme', $company->id),
        'customer_page_title' => get_company_setting('customer_portal_page_title', $company->id),
    ]);
})->where('vue', '[\/\w\.-]*')->name('customer.dashboard')->middleware(['install']);

// The root is where people land by typing the address. `install` sends an
// unfinished install to the wizard and `guest` sends anyone signed in to the
// dashboard; everyone else signs in.
Route::get('/', fn () => redirect()->route('login'))
    ->name('home')
    ->middleware(['install', 'guest']);

Route::get('/reset-password/{token}', function () {
    return view('app');
})->where('vue', '[\/\w\.-]*')->name('reset-password')->middleware(['install', 'guest']);

Route::get('/forgot-password', function () {
    return view('app');
})->where('vue', '[\/\w\.-]*')->name('forgot-password')->middleware(['install', 'guest']);

Route::get('/login', function () {
    return view('app');
})->where('vue', '[\/\w\.-]*')->name('login')->middleware(['install', 'guest']);
