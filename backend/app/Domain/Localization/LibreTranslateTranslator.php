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

    /** Nomes que nunca são traduzidos (o tradutor trocava "Taigo" por "Tago"). Do mais longo ao mais curto. */
    private const KEEP_NAMES = ['Taigo Meireles', 'Taigo'];

    /**
     * Trechos que vão intactos: endereços web, e-mails e domínios soltos ("taigomeireles.com"). O tradutor
     * trocava "contato@" por "contact@", "taigomeireles.com" por "taigomeireles. Com." e "/pt/obras" por "/en/works".
     */
    private const KEEP_PATTERNS = [
        '(?:https?:\/\/|www\.)[^\s<>"]*[^\s<>".,;:!?)\]]',
        '[\w.+-]+@[\w-]+(?:\.[\w-]+)+',
        '(?<![\w@.\/-])(?:[a-z0-9-]+\.)+(?:com|net|org|art|io|info|br)(?:\.br)?(?![\w-])(?:\/[^\s<>"]*[^\s<>".,;:!?)\]])?',
    ];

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
        $kept = [];
        foreach ($texts as $key => $text) {
            $plan = [];
            foreach (preg_split('/\R/u', $text) as $line) {
                [$prefix, $content, $suffix] = FormattedText::splitLine($line);
                if (trim($content) === '') {
                    $plan[] = $line;

                    continue;
                }
                $plan[] = [$prefix, count($segments), $suffix];
                $segments[] = $this->protect(FormattedText::inlineToHtml($content), $kept);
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
                : $part[0].trim(FormattedText::inlineFromHtml($this->restore((string) $translated[$part[1]], $kept))).$part[2],
            $plan,
        )), $plans);
    }

    /**
     * Põe nomes, e-mails e endereços dentro de <span translate="no"> (o LibreTranslate não mexe no que está
     * dentro). Só no texto, nunca dentro das tags (o href de um link já volta como estava).
     *
     * @param  list<string>  $kept  trechos originais, pelo número do span
     */
    private function protect(string $html, array &$kept): string
    {
        $names = implode('|', array_map(fn ($n) => preg_quote($n, '/'), self::KEEP_NAMES));
        $pattern = '/'.implode('|', self::KEEP_PATTERNS).'|(?<![\\w])(?:'.$names.')(?![\\w])/iu';
        $parts = preg_split('/(<[^>]*>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(function (string $part) use ($pattern, &$kept) {
            if (str_starts_with($part, '<')) {
                return $part;
            }

            return preg_replace_callback($pattern, function ($m) use (&$kept) {
                $kept[] = $m[0];

                return '<span translate="no" id="k'.(count($kept) - 1).'">'.$m[0].'</span>';
            }, $part);
        }, $parts));
    }

    /** Volta do tradutor: cada span protegido vira de novo o trecho original, exatamente como era. */
    private function restore(string $html, array $kept): string
    {
        return preg_replace_callback(
            '#<span\b[^>]*\bid\s*=\s*"k(\d+)"[^>]*>.*?</span>#isu',
            fn ($m) => $kept[(int) $m[1]] ?? $m[0],
            $html,
        );
    }

    public function name(): string
    {
        return 'LibreTranslate';
    }
}
