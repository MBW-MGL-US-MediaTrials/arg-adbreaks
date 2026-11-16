<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class NuevoLicenseController extends Controller
{
    /**
     * Serve the browser-visible Nuevo license as a script defining window.nuevoLicenseKey.
     */
    public function __invoke(): Response
    {
        $licenseKey = config('services.nuevo.license_key');

        abort_if(blank($licenseKey), 503, 'NUEVO_LICENSE_KEY is not set.');

        $script = 'window.nuevoLicenseKey = '.json_encode($licenseKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).';';

        return response($script)
            ->header('Content-Type', 'application/javascript; charset=UTF-8')
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
