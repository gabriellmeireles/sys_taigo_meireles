<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\PublicCatalog;
use App\Domain\Site\PublicPresenter;
use App\Models\Artwork;
use App\Models\ArtworkTranslation;
use App\Models\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Galeria, obras disponíveis, página da obra e filtros (telas 3.3, 3.4 e 3.5). */
class ArtworkController extends PublicController
{
    public function __construct(private PublicCatalog $catalog, private PublicPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        return $this->list($request, onlyAvailable: false);
    }

    public function available(Request $request): JsonResponse
    {
        return $this->list($request, onlyAvailable: true);
    }

    public function filters(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $request->validate(['series' => ['nullable', 'string', 'max:180']]);

        return $this->cached(response()->json([
            'data' => $this->catalog->filterOptions(
                $locale, $request->boolean('available'), $request->query('series') ?: null,
            ),
        ]));
    }

    /** Página Galeria: séries com capa e quantidade de obras (e "Outras obras", quando houver). */
    public function series(Request $request): JsonResponse
    {
        return $this->cached(response()->json([
            'data' => $this->catalog->seriesOverview($this->locale($request), $this->presenter),
        ]));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $locale = $this->locale($request);
        $artwork = $this->findBySlug($slug, $locale);
        abort_unless($artwork, 404, 'Obra não encontrada.');

        $artwork->load(PublicPresenter::DETAIL_RELATIONS);

        return $this->cached(response()->json(['data' => $this->presenter->detail($artwork, $locale)]));
    }

    /** Outras obras da mesma série; completa com a mesma técnica (até 4). */
    public function related(Request $request, string $slug): JsonResponse
    {
        $locale = $this->locale($request);
        $artwork = $this->findBySlug($slug, $locale);
        abort_unless($artwork, 404, 'Obra não encontrada.');

        $limit = 4;
        $related = $this->catalog->ordered($this->catalog->visible()
            ->where('series_id', $artwork->series_id)->whereKeyNot($artwork->id))
            ->with(PublicPresenter::CARD_RELATIONS)->limit($limit)->get();

        if ($related->count() < $limit) {
            $more = $this->catalog->ordered($this->catalog->visible()
                ->where('technique_id', $artwork->technique_id)
                ->whereKeyNot([$artwork->id, ...$related->modelKeys()]))
                ->with(PublicPresenter::CARD_RELATIONS)->limit($limit - $related->count())->get();
            $related = $related->concat($more);
        }

        return $this->cached(response()->json([
            'data' => $related->map(fn ($a) => $this->presenter->card($a, $locale))->values(),
        ]));
    }

    private function list(Request $request, bool $onlyAvailable): JsonResponse
    {
        $locale = $this->locale($request);
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:500'],
            'technique' => ['nullable', 'string', 'max:500'],
            'series' => ['nullable', 'string', 'max:500'],
            'year' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $list = fn (string $key) => array_values(array_filter(array_map('trim', explode(',', (string) ($input[$key] ?? ''))), 'strlen'));
        $filters = [
            'q' => $input['q'] ?? null,
            'category' => $list('category'),
            'technique' => $list('technique'),
            'series' => $list('series'),
            'year' => array_map('intval', array_filter($list('year'), 'ctype_digit')),
            'status' => $onlyAvailable ? ['available'] : array_values(array_intersect($list('status'), ['available', 'reserved', 'sold'])),
        ];

        $page = $this->catalog->filtered($filters, $locale)
            ->with(PublicPresenter::CARD_RELATIONS)
            ->paginate(config('platform.gallery_per_page'));

        return $this->cached(response()->json([
            'data' => collect($page->items())->map(fn ($a) => $this->presenter->card($a, $locale))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]), 30);
    }

    /** Slug do idioma pedido; aceita também o do idioma de origem (P-11). */
    private function findBySlug(string $slug, string $locale): ?Artwork
    {
        $id = ArtworkTranslation::query()
            ->whereIn('locale_code', array_unique([$locale, Locale::SOURCE]))
            ->where('slug', $slug)
            ->orderByRaw('locale_code = ? desc', [$locale])
            ->value('artwork_id');

        return $id ? $this->catalog->visible()->find($id) : null;
    }
}
