<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDFs da Imprensa (kit de imprensa, matérias). Só são servidos se algum item de imprensa
 * usa o documento — uploads soltos continuam privados. Nome amigável no download.
 */
class DocumentController extends Controller
{
    public function show(string $uuid): StreamedResponse
    {
        $media = MediaFile::where('uuid', $uuid)->where('kind', 'document')->firstOrFail();
        abort_unless(DB::table('press_items')->where('document_media_id', $media->id)->exists(), 404);

        $name = Str::slug(pathinfo($media->original_filename, PATHINFO_FILENAME)) ?: 'documento';

        return Storage::disk($media->disk)->response($media->original_path, "{$name}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'public, max-age=86400',
        ], 'inline');
    }
}
