<?php

namespace App\Domain\Content;

/**
 * Formatação dos textos do painel (mesmas regras de frontend/projects/ui/src/lib/rich-text):
 * **negrito**, *itálico*, [texto](endereço), "## " título, "### " subtítulo, "- " lista,
 * "1. " lista numerada, "> " citação, linha em branco = parágrafo.
 * O texto é guardado assim, como texto simples; o site monta a formatação sem interpretar HTML.
 */
class FormattedText
{
    // O marcador não encosta em espaço por dentro ("2 * 3 * 4" continua texto); \* é asterisco literal.
    private const BOLD_ITALIC = '/(?<!\\\\)\*\*\*(?=\S)(.+?)(?<=[^\s\\\\])\*\*\*/su';

    private const BOLD = '/(?<!\\\\)\*\*(?=\S)(.+?)(?<=[^\s\\\\])\*\*/su';

    private const ITALIC = '/(?<!\\\\)\*(?=[^\s*])(.+?)(?<=[^\s\\\\*])\*/su';

    /** [texto](endereço) — só web, e-mail e caminhos do site (o resto fica como texto). */
    private const LINK = '/(?<!\\\\)\[([^\]\n]+)\]\(((?:https?:\/\/|mailto:)[^\s<>()]+|[\/#][^\s<>()]*)\)/iu';

    /** Prefixo de bloco de uma linha ("## ", "- ", "1. ", "> "…) e o texto que vem depois. */
    public static function splitLine(string $line): array
    {
        preg_match('/^(\s*(?:#{2,3}\s+|[-•]\s+|\*\s+|\d{1,3}[.)]\s+|>\s?)?)(.*?)(\s*)$/su', $line, $m);

        return [$m[1] ?? '', $m[2] ?? $line, $m[3] ?? ''];
    }

    /** Marcadores → <b>/<i>/<a>, para o tradutor manter a formatação no lugar certo. */
    public static function inlineToHtml(string $text): string
    {
        $html = htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
        $html = preg_replace_callback(self::LINK, fn ($m) => '<a href="'.htmlspecialchars($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8', false).'">'.$m[1].'</a>', $html);
        $html = preg_replace(self::BOLD_ITALIC, '<b><i>$1</i></b>', $html);
        $html = preg_replace(self::BOLD, '<b>$1</b>', $html);

        return preg_replace(self::ITALIC, '<i>$1</i>', $html);
    }

    /** Volta do tradutor: <b>/<i>/<a> → marcadores, o resto do HTML some. */
    public static function inlineFromHtml(string $html): string
    {
        $html = preg_replace('#<(/?)(strong)\b[^>]*>#i', '<$1b>', $html);
        $html = preg_replace('#<(/?)(em)\b[^>]*>#i', '<$1i>', $html);
        // Espaços que o tradutor pôs dentro da marcação vão para fora ("<b> x </b>" → " <b>x</b> ")
        for ($i = 0; $i < 2; $i++) {
            $html = preg_replace('#<(b|i|a\b[^>]*)>(\s+)#u', '$2<$1>', $html);
            $html = preg_replace('#(\s+)</(b|i|a)>#u', '</$2>$1', $html);
        }
        $html = preg_replace('#<(b|i)>\s*</\1>#u', '', $html);
        $html = preg_replace('/[ \t]{2,}/u', ' ', $html);
        // Links: o endereço volta como estava (decodificado); texto do link sem as tags de dentro do <a>
        $html = preg_replace_callback('#<a\b[^>]*\bhref\s*=\s*"([^"]*)"[^>]*>(.*?)</a>#isu', function ($m) {
            $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $inner = $m[2];

            return '['.$inner.']('.str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $href).')';
        }, $html);
        $html = preg_replace(['#</?b>#i', '#</?i>#i'], ['**', '*'], $html);
        $html = preg_replace('#<br\s*/?>#i', ' ', $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Sem marcadores (meta description, dados estruturados). */
    public static function plain(?string $text): string
    {
        $lines = preg_split('/\R/u', (string) $text);
        $lines = array_map(fn ($l) => self::splitLine($l)[1], $lines);
        $out = implode("\n", $lines);
        $out = preg_replace(self::LINK, '$1', $out);
        $out = preg_replace(self::BOLD_ITALIC, '$1', $out);
        $out = preg_replace(self::BOLD, '$1', $out);
        $out = preg_replace(self::ITALIC, '$1', $out);

        return preg_replace('/\\\\([*\[\]])/', '$1', $out);
    }
}
