<?php

namespace App\Domain\Site;

use App\Models\Artwork;
use App\Models\ArtworkStatus;
use App\Models\Locale;
use App\Models\MediaFile;
use App\Models\MediaVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Formato JSON das obras e imagens no site público, já resolvido para um idioma:
 * textos com fallback ao idioma de origem (P-11) e preço só quando a regra permite (§7.5).
 */
class PublicPresenter
{
    private ?bool $hidePriceUnlessAvailable = null;

    public function __construct(private PublicRoutes $routes) {}

    /** Relações necessárias para cards. */
    public const CARD_RELATIONS = [
        'translations',
        'primaryImage.media.variants',
        'primaryImage.media.translations',
        'technique.translations',
    ];

    public const DETAIL_RELATIONS = [
        'translations',
        'images.media.variants',
        'images.media.translations',
        'technique.translations',
        'category.translations',
        'series.translations',
        'video.translations',
    ];

    public function card(Artwork $artwork, string $locale): array
    {
        $t = $artwork->translation($locale);

        return [
            'id' => $artwork->id,
            'slug' => $t?->slug,
            'path' => $t ? $this->routes->artworkPath($t->slug, $locale) : null,
            'title' => $t?->title,
            'year' => $artwork->year,
            'technique' => $artwork->technique?->name($locale),
            'series_id' => $artwork->series_id,
            'status' => $artwork->status->value,
            ...$this->price($artwork, $locale),
            'image' => $artwork->primaryImage?->media ? $this->image($artwork->primaryImage->media, $locale, $t?->title) : null,
        ];
    }

    public function detail(Artwork $artwork, string $locale): array
    {
        $t = $artwork->translation($locale);
        $images = $artwork->images->filter(fn ($img) => $img->media?->processing_status === MediaFile::STATUS_READY);
        // Principal primeiro, depois a ordem do painel
        $images = $images->sortBy(fn ($img) => [$img->is_primary ? 0 : 1, $img->sort_order, $img->id])->values();

        $alternates = [];
        foreach ($this->routes->locales() as $code) {
            $slug = $artwork->translation($code)?->slug;
            if ($slug) {
                $alternates[$code] = $this->routes->artworkPath($slug, $code);
            }
        }

        $video = $artwork->video;

        return [
            ...$this->card($artwork, $locale),
            'description' => $t?->description,
            'dimensions' => [
                'height_cm' => $artwork->height_cm !== null ? (float) $artwork->height_cm : null,
                'width_cm' => $artwork->width_cm !== null ? (float) $artwork->width_cm : null,
                'depth_cm' => $artwork->depth_cm !== null ? (float) $artwork->depth_cm : null,
                'note' => $t?->dimensions_note,
            ],
            'category' => $this->taxonomy($artwork->category, $locale),
            'series' => $this->taxonomy($artwork->series, $locale),
            'images' => $images->map(fn ($img) => $this->image($img->media, $locale, $t?->title))->all(),
            'video' => $video ? [
                'youtube_id' => $video->youtube_id,
                'title' => $video->translation($locale)?->title ?? $t?->title,
            ] : null,
            'alternates' => $alternates,
        ];
    }

    /**
     * Imagem com as versões otimizadas: srcset WebP, JPEG de reserva, versão de zoom.
     * Original pequeno pode não ter todas as larguras (o gerador nunca amplia).
     */
    public function image(MediaFile $media, string $locale, ?string $fallbackAlt = null): array
    {
        /** @var Collection<int, MediaVariant> $variants */
        $variants = $media->variants->where('variant', '!=', 'og')->sortBy('width');
        $webp = $variants->where('format', 'webp')->unique('width')->values();
        $jpeg = $variants->where('format', 'jpeg')->unique('width')->values();
        $large = $jpeg->first(fn ($v) => $v->variant === 'large') ?? $jpeg->last();
        $zoomWebp = $webp->last();
        $og = $media->variants->firstWhere('variant', 'og');

        return [
            'id' => $media->id,
            'width' => $media->width,
            'height' => $media->height,
            'color' => $media->dominant_color,
            'alt' => $media->translation($locale)?->alt_text ?: $fallbackAlt,
            'caption' => $media->translation($locale)?->caption,
            'src' => $large?->url(),
            'srcset' => $webp->map(fn ($v) => $v->url().' '.$v->width.'w')->implode(', ') ?: null,
            'zoom' => $zoomWebp ? ['src' => $zoomWebp->url(), 'width' => $zoomWebp->width, 'height' => $zoomWebp->height] : null,
            'og' => $og?->url(),
        ];
    }

    /**
     * Preço visível segundo §7.5: exibir preço ligado, moeda do idioma e (padrão) obra disponível.
     * Quando oculto, os valores nem saem da API.
     */
    public function price(Artwork $artwork, string $locale): array
    {
        $currency = $locale === Locale::SOURCE ? 'BRL' : 'USD';
        $amount = $currency === 'BRL' ? $artwork->price_brl : $artwork->price_usd;
        $visible = $artwork->show_price
            && $amount !== null
            && (! $this->hidePriceUnlessAvailable() || $artwork->status === ArtworkStatus::Available);

        return [
            'show_price' => $visible,
            'price_brl' => $visible && $currency === 'BRL' ? (float) $amount : null,
            'price_usd' => $visible && $currency === 'USD' ? (float) $amount : null,
        ];
    }

    private function taxonomy($model, string $locale): ?array
    {
        if (! $model) {
            return null;
        }
        $t = $model->translation($locale);

        return ['id' => $model->id, 'name' => $t?->name, 'slug' => $t?->slug];
    }

    private function hidePriceUnlessAvailable(): bool
    {
        return $this->hidePriceUnlessAvailable ??= (bool) (DB::table('site_settings')->where('id', 1)->value('hide_price_unless_available') ?? true);
    }
}
