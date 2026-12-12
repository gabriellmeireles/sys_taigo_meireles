<?php

namespace App\Http\Controllers\Public;

use App\Domain\Site\PublicCatalog;
use App\Domain\Site\PublicPresenter;
use App\Domain\Site\SiteContent;
use App\Models\Exhibition;
use App\Models\MediaFile;
use App\Models\StudioItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Início (tela 3.1) num único pedido: destaque, seções editáveis, obras recentes e contagem
 * de disponíveis. Seções sem conteúdo simplesmente não vêm (o site as oculta).
 * Instagram fica para a integração (P-22).
 */
class HomeController extends PublicController
{
    public function __construct(
        private PublicCatalog $catalog,
        private PublicPresenter $presenter,
        private SiteContent $content,
    ) {}

    public function show(Request $request, ContentController $content): JsonResponse
    {
        $locale = $this->locale($request);

        // Destaque: a obra escolhida no painel; sem escolha, a primeira da galeria.
        $heroId = $this->content->heroArtworkId();
        $hero = ($heroId ? $this->catalog->visible()->find($heroId) : null)
            ?? $this->catalog->ordered($this->catalog->visible())->first();
        $heroSection = collect($this->content->sections('home', $locale))->firstWhere('type', 'hero_artwork');

        // Obras recentes: as do último ano com obras (e do anterior), até 4.
        $latestYear = $this->catalog->visible()->max('year');
        $recent = $latestYear === null ? collect() : $this->catalog->visible()
            ->where('year', '>=', $latestYear - 1)
            ->with(PublicPresenter::CARD_RELATIONS)
            ->orderByDesc('year')->orderBy('sort_order')->orderByDesc('id')
            ->limit(4)->get();

        // Na ordem do painel; a "Obra em destaque" fica na lista para o site saber a posição dela
        $sections = collect($this->content->sections('home', $locale))
            ->map(function ($s) use ($locale) {
                $media = $s['media_file_id'] ? MediaFile::with(['variants', 'translations'])->find($s['media_file_id']) : null;
                $s['image'] = $media ? $this->presenter->image($media, $locale) : null;

                return $s;
            })->values();

        // Exposições: em cartaz/próxima em destaque e as 3 anteriores mais recentes
        $exhibitions = Exhibition::with(['translations', 'cover.variants', 'cover.translations', 'images.variants', 'images.translations'])
            ->orderByDesc('start_date')->get();
        $byWhen = $exhibitions->groupBy(fn ($e) => $e->when());
        $featured = $byWhen->get('current', collect())->first() ?? $byWhen->get('upcoming', collect())->last();

        // Ateliê: a primeira foto (chamada "Entre no ateliê")
        $studio = StudioItem::with(['media.variants', 'media.translations'])->where('item_type', 'photo')
            ->whereHas('media', fn ($q) => $q->where('processing_status', 'ready'))
            ->orderByRaw("layout_hint = 'wide' desc")->orderBy('sort_order')->first();

        return $this->cached(response()->json(['data' => [
            'exhibitions' => [
                'featured' => $featured ? $content->exhibitionCard($featured, $locale) : null,
                'past' => $byWhen->get('past', collect())->take(3)->map(fn ($e) => $content->exhibitionCard($e, $locale))->values(),
            ],
            'studio' => $studio ? ['image' => $this->presenter->image($studio->media, $locale)] : null,
            'hero' => $hero ? [
                'artwork' => $this->presenter->card($hero->load(PublicPresenter::CARD_RELATIONS), $locale),
                'tone' => $heroSection['settings']['tone'] ?? 'light',
            ] : null,
            'sections' => $sections,
            'recent' => $recent->map(fn ($a) => $this->presenter->card($a, $locale))->values(),
            'available_count' => $this->catalog->visible()->where('status', 'available')->count(),
        ]]));
    }
}
