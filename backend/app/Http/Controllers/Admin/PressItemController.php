<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\TranslationWriter;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminContent;
use App\Models\Locale;
use App\Models\PressItem;
use App\Models\YoutubeVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Tela 4.11 — Imprensa: matérias, entrevistas, vídeos, PDFs e links; kit de imprensa. */
class PressItemController extends Controller
{
    public function __construct(private TranslationWriter $writer) {}

    public function index(): JsonResponse
    {
        $items = PressItem::with(['translations', 'cover.variants', 'document'])
            ->orderByDesc('published_on')->orderBy('sort_order')->orderByDesc('id')->get();

        return response()->json(['data' => $items->map(fn ($i) => $this->payload($i))->values()]);
    }

    public function show(PressItem $pressItem): JsonResponse
    {
        return response()->json(['data' => $this->payload($pressItem)]);
    }

    public function store(Request $request): JsonResponse
    {
        $item = $this->save(new PressItem(), $this->validated($request), $request);

        return response()->json(['data' => $this->payload($item)], 201);
    }

    public function update(Request $request, PressItem $pressItem): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->save($pressItem, $this->validated($request), $request))]);
    }

    public function destroy(PressItem $pressItem): Response
    {
        $pressItem->delete(); // o PDF continua na biblioteca, mas deixa de ser público

        return response()->noContent();
    }

    private function save(PressItem $item, array $data, Request $request): PressItem
    {
        return DB::transaction(function () use ($item, $data, $request) {
            $item->fill([
                'item_type' => $data['item_type'],
                'outlet_name' => $data['outlet_name'] ?? null,
                'published_on' => $data['published_on'] ?? null,
                'external_url' => $data['external_url'] ?? null,
                'youtube_video_id' => YoutubeVideo::idFromUrl($data['video_url'] ?? null),
                'document_media_id' => $data['document_media_id'] ?? null,
                'document_locale' => isset($data['document_media_id']) ? ($data['document_locale'] ?? null) : null,
                'cover_media_id' => $data['cover_media_id'] ?? null,
                'is_press_kit' => (bool) ($data['is_press_kit'] ?? false),
            ])->save();
            $this->writer->save($item, $data['translations'], $request->user());

            return $item->fresh();
        });
    }

    private function validated(Request $request): array
    {
        $rules = [
            'item_type' => ['required', Rule::in(PressItem::TYPES)],
            'outlet_name' => ['nullable', 'string', 'max:160'],
            'published_on' => ['nullable', 'date'],
            'external_url' => ['nullable', 'url:http,https', 'max:500'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'document_media_id' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'document')],
            'document_locale' => ['nullable', Rule::in(Locale::ALL)],
            'cover_media_id' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image')],
            'is_press_kit' => ['boolean'],
            'translations' => ['required', 'array'],
            'translations.'.Locale::SOURCE.'.title' => ['required', 'string', 'max:250'],
        ];
        foreach (Locale::ALL as $l) {
            $rules["translations.{$l}.title"] ??= ['nullable', 'string', 'max:250'];
            $rules["translations.{$l}.summary"] = ['nullable', 'string', 'max:5000'];
        }

        $validator = validator($request->all(), $rules, [
            'translations.'.Locale::SOURCE.'.title.required' => 'Informe o título.',
            'external_url.url' => 'Informe o endereço completo, com https://.',
        ]);
        $validator->after(function (Validator $v) use ($request) {
            $url = trim((string) $request->input('video_url'));
            if ($url !== '' && YoutubeVideo::parseId($url) === null) {
                $v->errors()->add('video_url', 'Informe um link válido do YouTube.');
            }
            // Cada item precisa levar a algum lugar (CHECK ck_press_content)
            if (! $request->filled('external_url') && $url === '' && ! $request->filled('document_media_id')) {
                $v->errors()->add('external_url', 'Informe o link, o vídeo ou envie o PDF.');
            }
            $type = $request->input('item_type');
            if ($type === 'video' && $url === '') {
                $v->errors()->add('video_url', 'Informe o link do vídeo no YouTube.');
            }
            if ($type === 'document' && ! $request->filled('document_media_id')) {
                $v->errors()->add('document_media_id', 'Envie o PDF.');
            }
        });

        return $validator->validate();
    }

    private function payload(PressItem $i): array
    {
        $i->loadMissing(['translations', 'cover.variants', 'document', 'video']);
        $doc = $i->document;

        return [
            'id' => $i->id,
            'item_type' => $i->item_type,
            'title' => $i->translation(Locale::SOURCE)?->title,
            'outlet_name' => $i->outlet_name,
            'published_on' => $i->published_on?->toDateString(),
            'external_url' => $i->external_url,
            'video_url' => $i->video?->watchUrl(),
            'document' => $doc ? [
                'id' => $doc->id,
                'original_filename' => $doc->original_filename,
                'size_bytes' => $doc->size_bytes,
                'url' => url("/api/v1/public/documents/{$doc->uuid}"),
            ] : null,
            'document_locale' => $i->document_locale,
            'cover' => AdminContent::media($i->cover),
            'is_press_kit' => $i->is_press_kit,
            ...AdminContent::translations($i),
            'updated_at' => $i->updated_at?->toIso8601String(),
        ];
    }
}
