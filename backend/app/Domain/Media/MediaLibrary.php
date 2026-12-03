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
        [$mime, $width, $height] = $this->inspectImage($path);
        $uuid = (string) Str::uuid();
        $relative = $this->putOriginal($path, $this->originalPath($uuid, $mime));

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
        $this->assertPdf($path);

        $uuid = (string) Str::uuid();
        $relative = $this->putOriginal($path, sprintf('documents/%s/%s.pdf', substr($uuid, 0, 2), $uuid));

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

    /**
     * Substitui o arquivo mantendo o mesmo registro: todos os lugares que usam a mídia (obras,
     * exposições, páginas...) passam a mostrar o arquivo novo, e o texto alternativo e a legenda
     * continuam. Só troca imagem por imagem e PDF por PDF.
     *
     * Imagem: as versões otimizadas novas são geradas ANTES da troca, com outro uuid (outro
     * endereço, para o cache do navegador não mostrar a antiga); se o processamento falhar,
     * nada muda e o site continua com a imagem atual. PDF: o endereço público continua o mesmo.
     */
    public function replace(MediaFile $media, UploadedFile $file, ImageVariantGenerator $generator, ?Admin $by = null): MediaFile
    {
        $path = $file->getRealPath();
        $name = mb_substr($file->getClientOriginalName(), 0, 255);

        return $media->isImage()
            ? $this->replaceImage($media, $path, $name, $generator, $by)
            : $this->replaceDocument($media, $path, $name, $by);
    }

    /** Apaga original e variantes (só quando a mídia não está em uso). */
    public function delete(MediaFile $media): void
    {
        Storage::disk($media->disk)->delete($media->original_path);
        Storage::disk('public')->deleteDirectory($this->variantsDir($media->uuid));
        $media->delete();
    }

    private function replaceImage(MediaFile $media, string $path, string $name, ImageVariantGenerator $generator, ?Admin $by): MediaFile
    {
        if (in_array($media->processing_status, [MediaFile::STATUS_PENDING, MediaFile::STATUS_PROCESSING], true)) {
            throw ValidationException::withMessages(['file' => 'Esta imagem ainda está sendo processada. Aguarde terminar para substituí-la.']);
        }

        [$mime, $width, $height] = $this->inspectImage($path);
        $old = ['disk' => $media->disk, 'path' => $media->original_path, 'dir' => $this->variantsDir($media->uuid)];

        $uuid = (string) Str::uuid();
        $relative = $this->putOriginal($path, $this->originalPath($uuid, $mime));

        // Ainda sem salvar: o gerador grava as versões novas e salva estes campos na mesma transação
        $media->forceFill([
            'uuid' => $uuid,
            'disk' => 'local',
            'original_path' => $relative,
            'original_filename' => $name,
            'mime_type' => $mime,
            'size_bytes' => filesize($path),
            'width' => $width,
            'height' => $height,
            'checksum_sha256' => hash_file('sha256', $path),
            'uploaded_by_admin_id' => $by?->getKey() ?? $media->uploaded_by_admin_id,
        ]);

        try {
            $generator->generate($media);
        } catch (\Throwable $e) {
            $media->refresh(); // descarta os campos novos (nada foi salvo)
            Storage::disk('local')->delete($relative);
            Storage::disk('public')->deleteDirectory($this->variantsDir($uuid));
            report($e);

            throw ValidationException::withMessages(['file' => 'Não foi possível processar a nova imagem. O arquivo atual foi mantido.']);
        }

        Storage::disk($old['disk'])->delete($old['path']);
        Storage::disk('public')->deleteDirectory($old['dir']);

        return $media->refresh();
    }

    private function replaceDocument(MediaFile $media, string $path, string $name, ?Admin $by): MediaFile
    {
        $this->assertPdf($path);
        $old = ['disk' => $media->disk, 'path' => $media->original_path];

        // Mesmo uuid (o link público do PDF não muda); nome de arquivo novo no disco
        $relative = $this->putOriginal($path, sprintf('documents/%s/%s-%s.pdf', substr($media->uuid, 0, 2), $media->uuid, Str::lower(Str::random(8))));

        $media->forceFill([
            'disk' => 'local',
            'original_path' => $relative,
            'original_filename' => $name,
            'size_bytes' => filesize($path),
            'checksum_sha256' => hash_file('sha256', $path),
            'uploaded_by_admin_id' => $by?->getKey() ?? $media->uploaded_by_admin_id,
        ])->save();
        Storage::disk($old['disk'])->delete($old['path']);

        return $media->refresh();
    }

    /**
     * Tipo (pelo conteúdo, não pela extensão) e dimensões lidas do cabeçalho, sem decodificar.
     *
     * @return array{0: string, 1: int, 2: int}
     */
    private function inspectImage(string $path): array
    {
        $mime = mime_content_type($path) ?: '';
        if (! in_array($mime, self::IMAGE_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Formato não aceito. Envie JPG, PNG, TIFF ou WebP.',
            ]);
        }

        // Arquivo que não informa as dimensões é recusado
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

        return [$mime, $width, $height];
    }

    /** PDF de verdade: tipo pelo conteúdo e assinatura "%PDF-" no início. */
    private function assertPdf(string $path): void
    {
        $mime = mime_content_type($path) ?: '';
        $handle = fopen($path, 'rb');
        $header = $handle ? fread($handle, 5) : '';
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($mime !== 'application/pdf' || ! str_starts_with((string) $header, '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Envie um arquivo PDF válido.']);
        }
    }

    /** Copia o arquivo para o disco privado sem alterar nada. */
    private function putOriginal(string $path, string $relative): string
    {
        $stream = fopen($path, 'rb');
        Storage::disk('local')->put($relative, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return $relative;
    }

    private function originalPath(string $uuid, string $mime): string
    {
        return sprintf('media/originals/%s/%s.%s', substr($uuid, 0, 2), $uuid, self::EXTENSIONS[$mime]);
    }

    private function variantsDir(string $uuid): string
    {
        return sprintf('media/%s/%s', substr($uuid, 0, 2), $uuid);
    }
}
