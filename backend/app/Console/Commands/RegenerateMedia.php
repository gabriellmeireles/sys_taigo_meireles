<?php

namespace App\Console\Commands;

use App\Jobs\GenerateImageVariants;
use App\Models\MediaFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Regera as versões otimizadas das imagens a partir dos originais (docs/05 §6.8).
 * Usado depois de restaurar um backup (que guarda só os originais) ou de mudar as larguras.
 * Por padrão só as que estão sem versões no disco; --all refaz todas.
 */
class RegenerateMedia extends Command
{
    protected $signature = 'media:regenerate {--all : refaz todas, mesmo as que já têm versões}';

    protected $description = 'Regera as versões otimizadas (WebP/JPEG) das imagens a partir dos originais';

    public function handle(): int
    {
        $queued = 0;
        $missing = 0;
        MediaFile::with('variants')->where('kind', 'image')->orderBy('id')->each(function (MediaFile $media) use (&$queued, &$missing) {
            if (! Storage::disk($media->disk)->exists($media->original_path)) {
                $missing++;
                $this->warn("Original ausente: #{$media->id} {$media->original_filename}");

                return;
            }
            $complete = $media->variants->isNotEmpty()
                && $media->variants->every(fn ($v) => Storage::disk('public')->exists($v->path));
            if ($complete && ! $this->option('all')) {
                return;
            }
            $media->forceFill(['processing_status' => MediaFile::STATUS_PENDING, 'processing_error' => null])->save();
            GenerateImageVariants::dispatch($media->id);
            $queued++;
        });

        $this->info("{$queued} imagem(ns) na fila para gerar as versões.".($missing ? " {$missing} sem original." : ''));

        return self::SUCCESS;
    }
}
