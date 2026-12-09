<?php

namespace App\Domain\Localization;

use App\Domain\Content\FormattedText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** LibreTranslate auto-hospedado (contêiner "libretranslate"). */
class LibreTranslateTranslator implements Translator
{
    /** Códigos do site → códigos do LibreTranslate. */
    private const CODES = ['pt-BR' => 'pt', 'en' => 'en', 'es' => 'es'];

    public function __construct(
        private string $url,
        private ?string $apiKey = null,
        private int $timeout = 30,
    ) {}

    public function translate(array $texts, string $from, string $to): array
    {
        $texts = array_filter($texts, fn ($t) => is_string($t) && trim($t) !== '');
        if ($texts === []) {
            return [];
        }

        // A formatação do painel (FormattedText) não pode ir como texto: o LibreTranslate troca
        // "## Formação" por "# Formation #" e desmonta os "**". Então cada linha vai sozinha, sem o
        // prefixo de bloco (título, lista), com negrito/itálico como <b>/<i> no modo HTML; na volta o
        // texto é remontado com os mesmos prefixos e quebras de linha.
        $segments = [];
        $plans = [];
        foreach ($texts as $key => $text) {
            $plan = [];
            foreach (preg_split('/\R/u', $text) as $line) {
                [$prefix, $content, $suffix] = FormattedText::splitLine($line);
                if (trim($content) === '') {
                    $plan[] = $line;

                    continue;
                }
                $plan[] = [$prefix, count($segments), $suffix];
                $segments[] = FormattedText::inlineToHtml($content);
            }
            $plans[$key] = $plan;
        }

        try {
            $response = Http::timeout($this->timeout)
                ->acceptJson()
                ->post(rtrim($this->url, '/').'/translate', array_filter([
                    'q' => $segments,
                    'source' => self::CODES[$from] ?? $from,
                    'target' => self::CODES[$to] ?? $to,
                    'format' => 'html',
                    'api_key' => $this->apiKey,
                ]));
        } catch (ConnectionException $e) {
            throw new TranslationFailed('LibreTranslate indisponível: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new TranslationFailed("LibreTranslate respondeu {$response->status()}: ".mb_substr($response->body(), 0, 200));
        }

        $translated = $response->json('translatedText');
        if (! is_array($translated) || count($translated) !== count($segments)) {
            throw new TranslationFailed('Resposta inesperada do LibreTranslate.');
        }

        return array_map(fn (array $plan) => implode("\n", array_map(
            fn ($part) => is_string($part)
                ? $part
                : $part[0].trim(FormattedText::inlineFromHtml((string) $translated[$part[1]])).$part[2],
            $plan,
        )), $plans);
    }

    public function name(): string
    {
        return 'LibreTranslate';
    }
}
