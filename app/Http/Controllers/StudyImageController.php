<?php

namespace App\Http\Controllers;

use App\Support\SeedImage;
use App\Support\StudyImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudyImageController extends Controller
{
    public function __invoke(Request $request, string $collection): BinaryFileResponse
    {
        $file = $request->query()['file'] ?? null;
        abort_unless(is_string($file), 404);

        $path = StudyImage::sourcePath($collection, $file);
        abort_if($path === null, 404);

        $mime = File::mimeType($path);
        abort_unless(in_array($mime, SeedImage::MimeTypes, true), 404);

        return response()->file($path, [
            'Content-Type' => $mime,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
