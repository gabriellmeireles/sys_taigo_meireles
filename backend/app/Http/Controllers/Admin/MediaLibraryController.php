<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Media\ImageVariantGenerator;
use App\Domain\Media\MediaLibrary;
use App\Domain\Media\MediaUsage;
use App\Http\Controllers\Controller;
use App\Http\Resources\MediaResource;
use App\Jobs\GenerateImageVariants;
use App\Models\Locale;
use App\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Biblioteca de mídia (tela 4.12): grade com busca e filtros, detalhe com onde é usada,
 * texto alternativo e legenda por idioma (escritos à mão), reprocessar e excluir sem uso.
 */
class MediaLibraryController extends Controller
{
    public function index(Request $request, MediaUsage $usage): JsonResponse
    {
        $f = $request->validate([
            'kind' => ['nullable', Rule::in(['image', 'document'])],
            'filter' => ['nullable', Rule::in(['unused', 'no_alt', 'failed'])],
            'used_in' => ['nullable', Rule::in(['any', ...MediaUsage::PLACES])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = MediaFile::query()
            ->with(['variants', 'translations'])
            ->when($f['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where('original_filename', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when(($f['filter'] ?? null) === 'unused', fn ($q) => $q->whereNotIn('id', $usage->usedIdsQuery()))
            ->when($f['used_in'] ?? null, fn ($q, $place) => $q->whereIn('id', $usage->usedIdsQuery($place === 'any' ? null : $place)))
            ->when(($f['filter'] ?? null) === 'failed', fn ($q) => $q->where('processing_status', MediaFile::STATUS_FAILED))
            ->when(($f['filter'] ?? null) === 'no_alt', fn ($q) => $q->where('kind', 'image')->whereNotExists(fn ($s) => $s
                ->from('media_file_translations as t')->whereColumn('t.media_file_id', 'media_files.id')
                ->where('t.locale_code', Locale::SOURCE)->whereNotNull('t.alt_text')->where('t.alt_text', '<>', '')))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(40);

        $counts = $usage->counts(collect($page->items())->pluck('id')->all());

        return response()->json([
            'data' => collect($page->items())->map(fn (MediaFile $m) => [
                ...(new MediaResource($m))->resolve(),
                'kind' => $m->kind,
                'created_at' => $m->created_at?->toIso8601String(),
                'usage_count' => $counts[$m->id] ?? 0,
                'has_alt' => (bool) $m->translations->firstWhere('locale_code', Locale::SOURCE)?->alt_text,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function details(MediaFile $media, MediaUsage $usage): JsonResponse
    {
        return response()->json(['data' => $this->detailPayload($media, $usage)]);
    }

    /** Texto alternativo e legenda por idioma. Vazio em EN/ES: o site usa o português. */
    public function update(Request $request, MediaFile $media, MediaUsage $usage): JsonResponse
    {
        $data = $request->validate([
            'translations' => ['required', 'array'],
            'translations.*.alt_text' => ['nullable', 'string', 'max:300'],
            'translations.*.caption' => ['nullable', 'string', 'max:500'],
        ], [
            'translations.*.alt_text.max' => 'Até 300 caracteres.',
            'translations.*.caption.max' => 'Até 500 caracteres.',
        ]);

        DB::transaction(function () use ($media, $data) {
            foreach (Locale::ALL as $locale) {
                if (! isset($data['translations'][$locale])) {
                    continue;
                }
                $alt = trim((string) ($data['translations'][$locale]['alt_text'] ?? ''));
                $caption = trim((string) ($data['translations'][$locale]['caption'] ?? ''));
                if ($alt === '' && $caption === '') {
                    DB::table('media_file_translations')->where(['media_file_id' => $media->id, 'locale_code' => $locale])->delete();

                    continue;
                }
                DB::table('media_file_translations')->updateOrInsert(
                    ['media_file_id' => $media->id, 'locale_code' => $locale],
                    ['alt_text' => $alt ?: null, 'caption' => $caption ?: null, 'translation_status' => 'manual', 'is_outdated' => false],
                );
            }
        });

        return response()->json(['data' => $this->detailPayload($media->refresh(), $usage)]);
    }

    /** Gera de novo as versões otimizadas (ex.: depois de uma falha). */
    public function reprocess(MediaFile $media, MediaUsage $usage): JsonResponse
    {
        if ($media->kind !== 'image') {
            throw ValidationException::withMessages(['media' => 'Só imagens têm versões otimizadas.']);
        }
        $media->forceFill(['processing_status' => MediaFile::STATUS_PENDING, 'processing_error' => null])->save();
        GenerateImageVariants::dispatch($media->id);

        return response()->json(['data' => $this->detailPayload($media->refresh(), $usage)]);
    }

    /**
     * Substituir arquivo (tela 4.12): mesmo registro, então obras, exposições e páginas que
     * usam a mídia passam a mostrar o arquivo novo sem reescolher. A imagem é processada na
     * hora: se falhar, o arquivo atual continua.
     */
    public function replace(Request $request, MediaFile $media, MediaUsage $usage, MediaLibrary $library, ImageVariantGenerator $generator): JsonResponse
    {
        $maxMb = config('platform.media_max_upload_mb');
        $isImage = $media->isImage();
        $request->validate([
            'file' => ['required', 'file', 'max:'.($maxMb * 1024),
                'mimetypes:'.($isImage ? implode(',', MediaLibrary::IMAGE_MIMES) : 'application/pdf')],
        ], [
            'file.required' => 'Escolha o arquivo novo.',
            'file.max' => "O arquivo passa do limite de {$maxMb} MB.",
            'file.mimetypes' => $isImage ? 'Substitua por uma imagem JPG, PNG, TIFF ou WebP.' : 'Substitua por um arquivo PDF.',
        ]);

        // Uma foto grande pode levar mais que o tempo padrão do PHP para gerar as versões
        set_time_limit(180);
        $library->replace($media, $request->file('file'), $generator, $request->user());

        return response()->json(['data' => $this->detailPayload($media->refresh(), $usage)]);
    }

    public function destroy(MediaFile $media, MediaUsage $usage, MediaLibrary $library): Response
    {
        $used = $usage->of($media->id);
        if ($used) {
            throw ValidationException::withMessages([
                'media' => 'Este arquivo está em uso ('.collect($used)->pluck('title')->unique()->take(3)->implode(', ')
                    .(count($used) > 3 ? '…' : '').'). Tire-o desses lugares antes de excluir.',
            ]);
        }
        $library->delete($media);

        return response()->noContent();
    }

    private function detailPayload(MediaFile $media, MediaUsage $usage): array
    {
        $media->load(['variants', 'translations']);
        $translations = [];
        foreach (Locale::ALL as $locale) {
            $t = $media->translations->firstWhere('locale_code', $locale);
            $translations[$locale] = ['alt_text' => $t?->alt_text, 'caption' => $t?->caption];
        }

        return [
            ...(new MediaResource($media))->resolve(),
            'kind' => $media->kind,
            'created_at' => $media->created_at?->toIso8601String(),
            'optimized_bytes' => (int) $media->variants->where('format', 'webp')->sum('size_bytes'),
            'translations' => $translations,
            'usage' => $usage->of($media->id),
        ];
    }
}
