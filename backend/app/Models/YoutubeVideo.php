<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class YoutubeVideo extends Model
{
    use HasTranslations;

    protected string $translationModel = YoutubeVideoTranslation::class;
    protected string $translationForeignKey = 'youtube_video_id';

    protected $guarded = ['id'];

    /** Cadastra (ou reaproveita) o vídeo de um link; vazio → null. Link inválido deve ser barrado na validação. */
    public static function idFromUrl(?string $url): ?int
    {
        $url = trim((string) $url);
        $id = $url === '' ? null : self::parseId($url);

        return $id ? self::firstOrCreate(['youtube_id' => $id], ['original_url' => $url])->getKey() : null;
    }

    public function watchUrl(): string
    {
        return "https://www.youtube.com/watch?v={$this->youtube_id}";
    }

    /**
     * Extrai o ID de 11 caracteres de links do YouTube
     * (watch?v=, youtu.be/, embed/, shorts/, live/). Devolve null se não reconhecer.
     */
    public static function parseId(string $url): ?string
    {
        $url = trim($url);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
            return $url;
        }

        $pattern = '~^(?:https?://)?(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~i';

        return preg_match($pattern, $url, $m) ? $m[1] : null;
    }
}
