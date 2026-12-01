<?php

namespace App\Domain\Media;

use App\Jobs\GenerateImageVariants;
use App\Models\Admin;
use App\Models\MediaFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Recebe arquivos de imagem: guarda o ORIGINAL sem alteração no disco privado
 * e agenda a geração das versões otimizadas (docs/05-arquitetura.md §6.8).
 *
 *   storage/app/private/media/originals/{aa}/{uuid}.{ext}   original (disco "local")
 *   storage/app/public/media/{aa}/{uuid}/w{largura}.{webp|jpg}  variantes (disco "public")
 */
class MediaLibrary
{
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/tiff'];

    /**
     * Limite de tamanho em pixels (largura × altura). Um arquivo pequeno pode declarar dimensões
     * enormes ("bomba de descompressão") e esgotar a memória ao processar. 150 MP cobre com folga
     * fotos de obras em alta resolução (ex.: 12.000 × 12.000 px).
     */
    public const MAX_PIXELS = 150_000_000;

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/tiff' => 'tif',
    ];

    /** Imagem enviada pelo painel (o tipo é conferido pelo conteúdo, não pela extensão). */
    public function storeUploadedImage(UploadedFile $file, ?Admin $by = null, bool $processNow = false): MediaFile
    {
        return $this->storeImage($file->getRealPath(), $file->getClientOriginalName(), $by, $processNow);
    }

    /** Imagem a partir de um arquivo local (ex.: importação de obras de teste). */
    public function storeImage(string $path, string $originalName, ?Admin $by = null, bool $processNow = false): MediaFile
    {
        $mime = mime_content_type($path) ?: '';
        if (! in_array($mime, self::IMAGE_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Formato não aceito. Envie JPG, PNG, TIFF ou WebP.',
            ]);
        }

        // Dimensões lidas do cabeçalho, sem decodificar a imagem; arquivo que não as informa é recusado
        [$width, $height] = @getimagesize($path) ?: [null, null];
        if (! $width || ! $height) {
            throw ValidationException::withMessages(['file' => 'Não foi possível ler a imagem. Envie um arquivo de imagem válido.']);
        }
        if ($width * $height > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'file' => sprintf('Imagem grande demais (%s × %s px). O limite é de %d megapixels.',
                    number_format($width, 0, ',', '.'), number_format($height, 0, ',', '.'), self::MAX_PIXELS / 1_000_000),
            ]);
        }

        $uuid = (string) Str::uuid();
        $relative = sprintf('media/originals/%s/%s.%s', substr($uuid, 0, 2), $uuid, self::EXTENSIONS[$mime]);

        $stream = fopen($path, 'rb');
        Storage::disk('local')->put($relative, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        $media = DB::transaction(fn () => MediaFile::create([
            'uuid' => $uuid,
            'kind' => 'image',
            'disk' => 'local',
            'original_path' => $relative,
            'original_filename' => mb_substr($originalName, 0, 255),
            'mime_type' => $mime,
            'size_bytes' => filesize($path),
            'width' => $width,
            'height' => $height,
            'checksum_sha256' => hash_file('sha256', $path),
            'processing_status' => MediaFile::STATUS_PENDING,
            'uploaded_by_admin_id' => $by?->getKey(),
        ]));

        $processNow
            ? GenerateImageVariants::dispatchSync($media->getKey())
            : GenerateImageVariants::dispatch($media->getKey());

        return $media->refresh();
    }

    /**
     * Documento PDF (imprensa). Fica no disco privado e é servido por rota pública só
     * quando um item de imprensa o usa (DocumentController).
     *   storage/app/private/documents/{aa}/{uuid}.pdf
     */
    public function storeUploadedDocument(UploadedFile $file, ?Admin $by = null): MediaFile
    {
        $path = $file->getRealPath();
        $mime = mime_content_type($path) ?: '';
        $handle = fopen($path, 'rb');
        $header = $handle ? fread($handle, 5) : '';
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($mime !== 'application/pdf' || ! str_starts_with((string) $header, '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Envie um arquivo PDF válido.']);
        }

        $uuid = (string) Str::uuid();
        $relative = sprintf('documents/%s/%s.pdf', substr($uuid, 0, 2), $uuid);
        $stream = fopen($path, 'rb');
        Storage::disk('local')->put($relative, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return MediaFile::create([
            'uuid' => $uuid,
            'kind' => 'document',
            'disk' => 'local',
            'original_path' => $relative,
            'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => 'application/pdf',
            'size_bytes' => filesize($path),
            'checksum_sha256' => hash_file('sha256', $path),
            'processing_status' => MediaFile::STATUS_READY,
            'uploaded_by_admin_id' => $by?->getKey(),
        ]);
    }

    /** Apaga original e variantes (só quando a mídia não está em uso). */
    public function delete(MediaFile $media): void
    {
        Storage::disk($media->disk)->delete($media->original_path);
        Storage::disk('public')->deleteDirectory(sprintf('media/%s/%s', substr($media->uuid, 0, 2), $media->uuid));
        $media->delete();
    }
}
