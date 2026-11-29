<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item do Ateliê: foto OU vídeo (CHECK no banco), tema e legenda traduzível. */
class StudioItem extends Model
{
    use HasTranslations;

    public const THEMES = ['space', 'process', 'backstage'];

    protected string $translationModel = StudioItemTranslation::class;
    protected string $translationForeignKey = 'studio_item_id';

    protected $guarded = ['id'];

    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'media_file_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(YoutubeVideo::class, 'youtube_video_id');
    }
}
