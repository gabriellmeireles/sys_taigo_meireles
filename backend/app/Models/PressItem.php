<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item de Imprensa: matéria, entrevista, vídeo, documento (PDF) ou link. */
class PressItem extends Model
{
    use HasTranslations;

    public const TYPES = ['article', 'interview', 'video', 'document', 'link'];

    protected string $translationModel = PressItemTranslation::class;
    protected string $translationForeignKey = 'press_item_id';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'is_press_kit' => 'boolean'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'document_media_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'cover_media_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(YoutubeVideo::class, 'youtube_video_id');
    }
}
