<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\TranslationWriter;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminContent;
use App\Models\Exhibition;
use App\Models\Locale;
use App\Models\YoutubeVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Tela 4.9 — Exposições. Atual/futura/passada é calculado pelas datas. */
class ExhibitionController extends Controller
{
    public function __construct(private TranslationWriter $writer) {}

    public function index(Request $request): JsonResponse
    {
        $when = $request->validate(['when' => ['nullable', Rule::in(['current', 'upcoming', 'past'])]])['when'] ?? null;

        $items = Exhibition::with(['translations', 'cover.variants'])->orderByDesc('start_date')->orderByDesc('id')->get()
            ->map(fn (Exhibition $e) => [
                'id' => $e->id,
                'title' => $e->translation(Locale::SOURCE)?->title,
                'venue_name' => $e->venue_name,
                'city' => $e->city,
                'start_date' => $e->start_date->toDateString(),
                'end_date' => $e->end_date?->toDateString(),
                'when' => $e->when(),
                'cover' => AdminContent::media($e->cover),
                'translation_states' => AdminContent::translations($e)['translation_states'],
            ])
            ->when($when, fn ($c) => $c->where('when', $when))->values();

        return response()->json(['data' => $items]);
    }

    public function show(Exhibition $exhibition): JsonResponse
    {
        return response()->json(['data' => $this->payload($exhibition)]);
    }

    public function store(Request $request): JsonResponse
    {
        $exhibition = $this->save(new Exhibition(), $this->validated($request), $request);

        return response()->json(['data' => $this->payload($exhibition)], 201);
    }

    public function update(Request $request, Exhibition $exhibition): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->save($exhibition, $this->validated($request), $request))]);
    }

    public function destroy(Exhibition $exhibition): Response
    {
        $exhibition->delete(); // vínculos de imagens e obras saem em cascata; as mídias ficam

        return response()->noContent();
    }

    private function save(Exhibition $exhibition, array $data, Request $request): Exhibition
    {
        return DB::transaction(function () use ($exhibition, $data, $request) {
            $exhibition->fill([
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'venue_name' => $data['venue_name'],
                'city' => $data['city'] ?? null,
                'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
                'venue_url' => $data['venue_url'] ?? null,
                'cover_media_id' => $data['cover_media_id'] ?? null,
                'youtube_video_id' => YoutubeVideo::idFromUrl($data['video_url'] ?? null),
            ])->save();

            $exhibition->images()->sync(collect($data['images'] ?? [])->values()
                ->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
            $exhibition->artworks()->sync(collect($data['artwork_ids'] ?? [])->values()
                ->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());

            $this->writer->save($exhibition, $data['translations'], $request->user());

            return $exhibition->fresh();
        });
    }

    private function validated(Request $request): array
    {
        $rules = [
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'venue_name' => ['required', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'venue_url' => ['nullable', 'url:http,https', 'max:500'],
            'cover_media_id' => ['nullable', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image')],
            'video_url' => ['nullable', 'string', 'max:500'],
            'images' => ['nullable', 'array', 'max:60'],
            'images.*' => ['integer', 'distinct', Rule::exists('media_files', 'id')->where('kind', 'image')],
            'artwork_ids' => ['nullable', 'array', 'max:200'],
            'artwork_ids.*' => ['integer', 'distinct', 'exists:artworks,id'],
            'translations' => ['required', 'array'],
            'translations.'.Locale::SOURCE.'.title' => ['required', 'string', 'max:200'],
        ];
        foreach (Locale::ALL as $l) {
            $p = "translations.{$l}.";
            $rules[$p.'title'] ??= ['nullable', 'string', 'max:200'];
            $rules[$p.'summary'] = ['nullable', 'string', 'max:400'];
            $rules[$p.'description'] = ['nullable', 'string', 'max:20000'];
            $rules[$p.'location_note'] = ['nullable', 'string', 'max:200'];
            $rules[$p.'seo_title'] = ['nullable', 'string', 'max:70'];
            $rules[$p.'seo_description'] = ['nullable', 'string', 'max:170'];
            $rules[$p.'og_title'] = ['nullable', 'string', 'max:100'];
            $rules[$p.'og_description'] = ['nullable', 'string', 'max:200'];
        }

        $validator = validator($request->all(), $rules, [
            'translations.'.Locale::SOURCE.'.title.required' => 'Informe o título da exposição.',
            'start_date.required' => 'Informe a data de início.',
            'end_date.after_or_equal' => 'O fim não pode ser antes do início.',
            'venue_name.required' => 'Informe o local.',
            'venue_url.url' => 'Informe o endereço completo, com https://.',
            'country_code.size' => 'Use o código de 2 letras do país (ex.: BR).',
        ]);
        $validator->after(function (Validator $v) use ($request) {
            $url = trim((string) $request->input('video_url'));
            if ($url !== '' && YoutubeVideo::parseId($url) === null) {
                $v->errors()->add('video_url', 'Informe um link válido do YouTube.');
            }
        });

        return $validator->validate();
    }

    private function payload(Exhibition $e): array
    {
        $e->load(['translations', 'cover.variants', 'images.variants', 'artworks.translations', 'artworks.primaryImage.media.variants', 'video']);

        return [
            'id' => $e->id,
            'start_date' => $e->start_date->toDateString(),
            'end_date' => $e->end_date?->toDateString(),
            'when' => $e->when(),
            'venue_name' => $e->venue_name,
            'city' => $e->city,
            'country_code' => $e->country_code,
            'venue_url' => $e->venue_url,
            'cover' => AdminContent::media($e->cover),
            'video_url' => $e->video?->watchUrl(),
            'images' => $e->images->map(fn ($m) => AdminContent::media($m))->values(),
            'artworks' => $e->artworks->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title(Locale::SOURCE),
                'year' => $a->year,
                'thumbnail_url' => $a->primaryImage?->media?->variants->first(fn ($v) => $v->variant === 'thumb' && $v->format === 'webp')?->url(),
            ])->values(),
            ...AdminContent::translations($e),
            'updated_at' => $e->updated_at?->toIso8601String(),
        ];
    }
}
