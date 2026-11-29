<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Content\TranslationWriter;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminContent;
use App\Models\Locale;
use App\Models\StudioItem;
use App\Models\YoutubeVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Tela 4.10 — Ateliê: fotos e vídeos com tema, legenda traduzível e ordem. */
class StudioItemController extends Controller
{
    public function __construct(private TranslationWriter $writer) {}

    public function index(): JsonResponse
    {
        $items = StudioItem::with(['translations', 'media.variants', 'video'])->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $items->map(fn ($i) => $this->payload($i))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $item = DB::transaction(function () use ($data, $request) {
            $item = StudioItem::create($this->attributes($data) + ['sort_order' => (int) StudioItem::max('sort_order') + 1]);
            $this->writer->save($item, $data['translations'] ?? [], $request->user());

            return $item;
        });

        return response()->json(['data' => $this->payload($item->fresh())], 201);
    }

    public function update(Request $request, StudioItem $studioItem): JsonResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($studioItem, $data, $request) {
            $studioItem->update($this->attributes($data));
            $this->writer->save($studioItem, $data['translations'] ?? [], $request->user());
        });

        return response()->json(['data' => $this->payload($studioItem->fresh())]);
    }

    public function destroy(StudioItem $studioItem): Response
    {
        $studioItem->delete();

        return response()->noContent();
    }

    public function order(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                StudioItem::whereKey($id)->update(['sort_order' => $i]);
            }
        });

        return $this->index();
    }

    private function attributes(array $data): array
    {
        $isPhoto = $data['item_type'] === 'photo';

        return [
            'item_type' => $data['item_type'],
            'theme' => $data['theme'],
            'layout_hint' => $data['layout_hint'] ?? 'normal',
            'media_file_id' => $isPhoto ? $data['media_file_id'] : null,
            'youtube_video_id' => $isPhoto ? null : YoutubeVideo::idFromUrl($data['video_url']),
        ];
    }

    private function validated(Request $request): array
    {
        $rules = [
            'item_type' => ['required', Rule::in(['photo', 'video'])],
            'theme' => ['required', Rule::in(StudioItem::THEMES)],
            'layout_hint' => ['nullable', Rule::in(['normal', 'wide', 'tall'])],
            'media_file_id' => ['nullable', 'required_if:item_type,photo', 'integer', Rule::exists('media_files', 'id')->where('kind', 'image')],
            'video_url' => ['nullable', 'required_if:item_type,video', 'string', 'max:500'],
            'translations' => ['array'],
        ];
        foreach (Locale::ALL as $l) {
            $rules["translations.{$l}.title"] = ['nullable', 'string', 'max:200'];
            $rules["translations.{$l}.caption"] = ['nullable', 'string', 'max:500'];
        }

        $validator = validator($request->all(), $rules, [
            'media_file_id.required_if' => 'Envie a foto.',
            'video_url.required_if' => 'Informe o link do YouTube.',
        ]);
        $validator->after(function (Validator $v) use ($request) {
            $url = trim((string) $request->input('video_url'));
            if ($request->input('item_type') === 'video' && $url !== '' && YoutubeVideo::parseId($url) === null) {
                $v->errors()->add('video_url', 'Informe um link válido do YouTube.');
            }
        });

        return $validator->validate();
    }

    private function payload(StudioItem $i): array
    {
        $i->loadMissing(['translations', 'media.variants', 'video']);

        return [
            'id' => $i->id,
            'item_type' => $i->item_type,
            'theme' => $i->theme,
            'layout_hint' => $i->layout_hint,
            'sort_order' => $i->sort_order,
            'media' => AdminContent::media($i->media),
            'video_url' => $i->video?->watchUrl(),
            'youtube_id' => $i->video?->youtube_id,
            ...AdminContent::translations($i),
        ];
    }
}
