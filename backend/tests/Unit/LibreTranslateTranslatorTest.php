<?php

namespace Tests\Unit;

use App\Domain\Content\FormattedText;
use App\Domain\Localization\LibreTranslateTranslator;
use App\Domain\Localization\TranslationFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LibreTranslateTranslatorTest extends TestCase
{
    public function test_envia_os_textos_em_lote_com_codigos_do_libretranslate(): void
    {
        Http::fake(['lt.test/translate' => Http::response(['translatedText' => ['Tiger I', 'Oil on canvas.']])]);

        $out = (new LibreTranslateTranslator('http://lt.test'))->translate(
            ['title' => 'Tigre I', 'empty' => '  ', 'description' => 'Óleo sobre tela.'],
            'pt-BR', 'en',
        );

        $this->assertSame(['title' => 'Tiger I', 'description' => 'Oil on canvas.'], $out);
        Http::assertSent(fn (Request $r) => $r['source'] === 'pt' && $r['target'] === 'en'
            && $r['q'] === ['Tigre I', 'Óleo sobre tela.'] && $r['format'] === 'html');
    }

    public function test_mantem_titulos_listas_paragrafos_negrito_e_italico(): void
    {
        // Respostas como as do LibreTranslate real: espaços dentro das tags e entidades HTML
        Http::fake(['lt.test/translate' => Http::response(['translatedText' => [
            'Taigo is a <b> visual artist</b> &amp; painter.',
            'He lives in <i>São Paulo</i>.',
            'Training',
            '<b>Oil</b> painting',
            'Drawing',
        ]])]);

        $out = (new LibreTranslateTranslator('http://lt.test'))->translate(['body' => implode("\n", [
            'Taigo é um **artista plástico** & pintor.',
            'Vive em *São Paulo*.',
            '',
            '## Formação',
            '- Pintura a **óleo**',
            '- Desenho',
        ])], 'pt-BR', 'en');

        $this->assertSame(implode("\n", [
            'Taigo is a **visual artist** & painter.',
            'He lives in *São Paulo*.',
            '',
            '## Training',
            '- **Oil** painting',
            '- Drawing',
        ]), $out['body']);
        Http::assertSent(fn (Request $r) => $r['q'] === [
            '<span translate="no" id="k0">Taigo</span> é um <b>artista plástico</b> &amp; pintor.',
            'Vive em <i>São Paulo</i>.',
            'Formação',
            'Pintura a <b>óleo</b>',
            'Desenho',
        ]);
    }

    public function test_texto_simples_sai_sem_marcadores(): void
    {
        $this->assertSame("Título\nUm *x* e\n2 * 3", FormattedText::plain("## Título\n- Um \\*x\\* e\n2 * 3"));
        $this->assertSame("Título\nUm forte e leve.", FormattedText::plain("## Título\n- Um **forte** e *leve*."));
        $this->assertSame("Veja o site.\num\nPintar", FormattedText::plain("Veja [o site](https://a.com/?x=1&y=2).\n1. um\n> Pintar"));
    }

    public function test_mantem_links_listas_numeradas_e_citacoes(): void
    {
        Http::fake(['lt.test/translate' => Http::response(['translatedText' => [
            'See <a href="https://a.com/?x=1&amp;y=2"> the <b>site</b></a>.',
            'first',
            'To paint is to <i>remember</i>.',
        ]])]);

        $out = (new LibreTranslateTranslator('http://lt.test'))->translate(['body' => implode("\n", [
            'Veja [o **site**](https://a.com/?x=1&y=2).',
            '1. primeiro',
            '> Pintar é *lembrar*.',
            '>',
        ])], 'pt-BR', 'en');

        $this->assertSame(implode("\n", [
            'See [the **site**](https://a.com/?x=1&y=2).',
            '1. first',
            '> To paint is to *remember*.',
            '>',
        ]), $out['body']);
        Http::assertSent(fn (Request $r) => $r['q'][0] === 'Veja <a href="https://a.com/?x=1&amp;y=2">o <b>site</b></a>.'
            && $r['q'][1] === 'primeiro' && $r['q'][2] === 'Pintar é <i>lembrar</i>.');
    }

    public function test_nome_emails_e_enderecos_nao_sao_traduzidos(): void
    {
        // Como o LibreTranslate real responde: o que está em translate="no" volta igual, o resto é traduzido
        // (e sem a proteção ele trocava "contato@" por "contact@", "taigomeireles.com" por "taigomeireles. Com.")
        Http::fake(['lt.test/translate' => function (Request $r) {
            return Http::response(['translatedText' => array_map(fn ($q) => strtr($q, [
                'Fale com ' => 'Talk to ', ' pelo ' => ' at ', ' ou ' => ' or ', 'Veja ' => 'See ', 'o site' => 'the site',
            ]), $r['q'])]);
        }]);

        $out = (new LibreTranslateTranslator('http://lt.test'))->translate(['body' => implode("\n", [
            'Fale com Taigo Meireles pelo contato@taigomeireles.com ou taigomeireles.com.',
            'Veja [o site](https://taigomeireles.com/pt/obras) ou https://taigomeireles.com/pt/obras?x=1&y=2.',
        ])], 'pt-BR', 'en');

        $this->assertSame(implode("\n", [
            'Talk to Taigo Meireles at contato@taigomeireles.com or taigomeireles.com.',
            'See [the site](https://taigomeireles.com/pt/obras) or https://taigomeireles.com/pt/obras?x=1&y=2.',
        ]), $out['body']);
        Http::assertSent(fn (Request $r) => $r['q'] === [
            'Fale com <span translate="no" id="k0">Taigo Meireles</span> pelo <span translate="no" id="k1">contato@taigomeireles.com</span>'
                .' ou <span translate="no" id="k2">taigomeireles.com</span>.',
            'Veja <a href="https://taigomeireles.com/pt/obras">o site</a> ou <span translate="no" id="k3">https://taigomeireles.com/pt/obras?x=1&amp;y=2</span>.',
        ]);
    }

    public function test_erro_do_servico_vira_falha_de_traducao(): void
    {
        Http::fake(['lt.test/translate' => Http::response('erro', 500)]);

        $this->expectException(TranslationFailed::class);
        (new LibreTranslateTranslator('http://lt.test'))->translate(['t' => 'Olá'], 'pt-BR', 'es');
    }

    public function test_nada_para_traduzir_nao_chama_o_servico(): void
    {
        Http::fake();

        $this->assertSame([], (new LibreTranslateTranslator('http://lt.test'))->translate(['t' => ''], 'pt-BR', 'en'));
        Http::assertNothingSent();
    }
}
