<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\PublicCatalog;
use App\Domain\Site\PublicPresenter;
use App\Domain\Site\PublicRoutes;
use App\Domain\Site\SiteContent;
use App\Models\Exhibition;
use App\Models\ExhibitionTranslation;
use App\Models\Locale;
use App\Models\MediaFile;
use App\Models\PressItem;
use App\Models\StudioItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sobre, Exposições, Ateliê, Imprensa e páginas legais (telas 3.2, 3.6, 3.7, 3.8, 3.10). */
class ContentController extends PublicController
{
    public function __construct(
        private SiteContent $content,
        private PublicPresenter $presenter,
        private PublicRoutes $routes,
        private PublicCatalog $catalog,
    ) {}

    /** Página fixa no idioma, com as seções visíveis (Sobre) e a data de atualização (legais). */
    public function page(Request $request, string $key): JsonResponse
    {
        $locale = $this->locale($request);
        $page = $this->content->page($key, $locale);
        abort_unless($page, 404);

        $page['sections'] = $this->sections($key, $locale);

        return $this->cached(response()->json(['data' => $page]));
    }

    /** Seções com imagens resolvidas (blocos do Sobre e do Início). */
    public function sections(string $key, string $locale): array
    {
        $sections = $this->content->sections($key, $locale);
        $ids = collect($sections)->flatMap(fn ($s) => [$s['media_file_id'], $s['media_file_id_2']])->filter()->unique();
        $media = MediaFile::with(['variants', 'translations'])->whereIn('id', $ids)->where('processing_status', 'ready')->get()->keyBy('id');

        return array_map(function ($s) use ($media, $locale) {
            $s['image'] = isset($media[$s['media_file_id']]) ? $this->presenter->image($media[$s['media_file_id']], $locale) : null;
            $s['image_2'] = isset($media[$s['media_file_id_2']]) ? $this->presenter->image($media[$s['media_file_id_2']], $locale) : null;
            unset($s['media_file_id'], $s['media_file_id_2']);

            return $s;
        }, $sections);
    }

    /** Exposições separadas pelas datas: em cartaz, próximas e anteriores. */
    public function exhibitions(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $all = Exhibition::with(['translations', 'cover.variants', 'cover.translations', 'images.variants', 'images.translations'])
            ->orderByDesc('start_date')->orderByDesc('id')->get();

        $groups = ['current' => [], 'upcoming' => [], 'past' => []];
        foreach ($all as $e) {
            $groups[$e->when()][] = $this->exhibitionCard($e, $locale);
        }
        // Próximas: a mais perto primeiro
        $groups['upcoming'] = array_reverse($groups['upcoming']);

        return $this->cached(response()->json(['data' => $groups]));
    }

    public function exhibition(Request $request, string $slug): JsonResponse
    {
        $locale = $this->locale($request);
        $id = ExhibitionTranslation::whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
            ->where('slug', $slug)->orderByRaw('locale_code = ? desc', [$locale])->value('exhibition_id');
        $e = $id ? Exhibition::with(['translations', 'cover.variants', 'cover.translations', 'images.variants', 'images.translations', 'video.translations'])->find($id) : null;
        abort_unless($e, 404, 'Exposição não encontrada.');

        $t = $e->translation($locale);
        $artworkIds = $e->artworks()->pluck('artworks.id');
        $artworks = $this->catalog->visible()->whereIn('id', $artworkIds)->with(PublicPresenter::CARD_RELATIONS)->get()
            ->sortBy(fn ($a) => $artworkIds->search($a->id))->values();

        $alternates = [];
        foreach ($this->routes->locales() as $code) {
            if ($s = $e->translation($code)?->slug) {
                $alternates[$code] = $this->routes->exhibitionPath($s, $code);
            }
        }

        return $this->cached(response()->json(['data' => [
            ...$this->exhibitionCard($e, $locale),
            'description' => $t?->description,
            'location_note' => $t?->location_note,
            'venue_url' => $e->venue_url,
            'images' => $e->images->where('processing_status', 'ready')
                ->map(fn ($m) => $this->presenter->image($m, $locale, $t?->title))->values(),
            'video' => $e->video ? ['youtube_id' => $e->video->youtube_id, 'title' => $e->video->translation($locale)?->title ?? $t?->title] : null,
            'artworks' => $artworks->map(fn ($a) => $this->presenter->card($a, $locale))->values(),
            'alternates' => $alternates,
        ]]));
    }

    /** Ateliê: 18 por página, filtro por tema (docs/02 §3.7). */
    public function studio(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $theme = $request->validate(['theme' => ['nullable', Rule::in(StudioItem::THEMES)]])['theme'] ?? null;

        $page = StudioItem::with(['translations', 'media.variants', 'media.translations', 'video.translations'])
            ->when($theme, fn ($q) => $q->where('theme', $theme))
            ->where(fn ($q) => $q->where('item_type', 'video')
                ->orWhereHas('media', fn ($m) => $m->where('processing_status', 'ready')))
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(18);

        return $this->cached(response()->json([
            'data' => collect($page->items())->map(function (StudioItem $i) use ($locale) {
                $t = $i->translation($locale);

                return [
                    'id' => $i->id,
                    'type' => $i->item_type,
                    'theme' => $i->theme,
                    'layout' => $i->layout_hint,
                    'title' => $t?->title,
                    'caption' => $t?->caption,
                    'image' => $i->media ? $this->presenter->image($i->media, $locale, $t?->caption ?? $t?->title) : null,
                    'video' => $i->video ? ['youtube_id' => $i->video->youtube_id, 'title' => $t?->title ?? $i->video->translation($locale)?->title] : null,
                ];
            })->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]));
    }

    /** Imprensa: lista por data e o kit de imprensa (itens marcados). */
    public function press(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $type = $request->validate(['type' => ['nullable', Rule::in(PressItem::TYPES)]])['type'] ?? null;

        $items = PressItem::with(['translations', 'cover.variants', 'cover.translations', 'document', 'video'])
            ->orderByDesc('published_on')->orderBy('sort_order')->orderByDesc('id')->get();

        $present = fn (PressItem $i) => [
            'id' => $i->id,
            'type' => $i->item_type,
            'title' => $i->translation($locale)?->title,
            'summary' => $i->translation($locale)?->summary,
            'outlet_name' => $i->outlet_name,
            'published_on' => $i->published_on?->toDateString(),
            'external_url' => $i->external_url,
            'video' => $i->video ? ['youtube_id' => $i->video->youtube_id] : null,
            'document' => $i->document ? [
                'url' => url("/api/v1/public/documents/{$i->document->uuid}"),
                'size_bytes' => $i->document->size_bytes,
                'locale' => $i->document_locale,
            ] : null,
            'cover' => $i->cover?->processing_status === 'ready' ? $this->presenter->image($i->cover, $locale) : null,
        ];

        return $this->cached(response()->json(['data' => [
            'items' => $items->reject->is_press_kit->when($type, fn ($c) => $c->where('item_type', $type))->map($present)->values(),
            'press_kit' => $items->filter->is_press_kit->map($present)->values(),
            'types' => $items->reject->is_press_kit->pluck('item_type')->unique()->values(),
        ]]));
    }

    public function exhibitionCard(Exhibition $e, string $locale): array
    {
        $t = $e->translation($locale);
        $cover = $e->cover?->processing_status === 'ready' ? $e->cover : $e->images->firstWhere('processing_status', 'ready');

        return [
            'id' => $e->id,
            'slug' => $t?->slug,
            'path' => $t ? $this->routes->exhibitionPath($t->slug, $locale) : null,
            'title' => $t?->title,
            'summary' => $t?->summary,
            'venue_name' => $e->venue_name,
            'city' => $e->city,
            'country_code' => $e->country_code,
            'start_date' => $e->start_date->toDateString(),
            'end_date' => $e->end_date?->toDateString(),
            'when' => $e->when(),
            'image' => $cover ? $this->presenter->image($cover, $locale, $t?->title) : null,
        ];
    }
}
