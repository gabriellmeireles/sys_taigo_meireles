<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Exposição. Atual / futura / passada é calculado pelas datas (S-10):
 * futura (início > hoje), atual (início ≤ hoje ≤ fim), passada (fim < hoje).
 * Sem data de fim = evento de um dia.
 */
class Exhibition extends Model
{
    use HasTranslations;

    protected string $translationModel = ExhibitionTranslation::class;
    protected string $translationForeignKey = 'exhibition_id';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'cover_media_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(YoutubeVideo::class, 'youtube_video_id');
    }

    public function images(): BelongsToMany
    {
        return $this->belongsToMany(MediaFile::class, 'exhibition_images', 'exhibition_id', 'media_file_id')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function artworks(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class, 'exhibition_artworks', 'exhibition_id', 'artwork_id')
            ->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** 'current' | 'upcoming' | 'past' na data informada (fuso do site). */
    public function when(?\DateTimeInterface $today = null): string
    {
        $today = ($today ? \Illuminate\Support\Carbon::instance($today) : now(config('platform.timezone')))->toDateString();
        $start = $this->start_date->toDateString();
        $end = ($this->end_date ?? $this->start_date)->toDateString();

        return match (true) {
            $start > $today => 'upcoming',
            $end < $today => 'past',
            default => 'current',
        };
    }
}
