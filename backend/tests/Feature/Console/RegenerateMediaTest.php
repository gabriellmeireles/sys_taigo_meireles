<?php

namespace Tests\Feature\Console;

use App\Jobs\GenerateImageVariants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Depois de restaurar um backup (só originais), as versões otimizadas são regeradas. */
class RegenerateMediaTest extends TestCase
{
    use InteractsWithCatalog, RefreshDatabase;

    public function test_regera_so_as_imagens_sem_versoes_ou_todas_com_all(): void
    {
        $this->fakeDisks();
        $ok = $this->makeImage();
        $lost = $this->makeImage();
        // Simula a restauração: versões públicas de uma imagem sumiram
        Storage::disk('public')->deleteDirectory(sprintf('media/%s/%s', substr($lost->uuid, 0, 2), $lost->uuid));

        Queue::fake();
        $this->artisan('media:regenerate')->expectsOutputToContain('1 imagem(ns) na fila')->assertSuccessful();
        Queue::assertPushed(GenerateImageVariants::class, fn ($j) => $j->mediaFileId === $lost->id);
        Queue::assertNotPushed(GenerateImageVariants::class, fn ($j) => $j->mediaFileId === $ok->id);

        $this->artisan('media:regenerate', ['--all' => true])->expectsOutputToContain('2 imagem(ns) na fila')->assertSuccessful();
    }
}
