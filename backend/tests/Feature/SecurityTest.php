<?php

namespace Tests\Feature;

use App\Domain\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\InteractsWithAdmins;
use Tests\Concerns\InteractsWithCatalog;
use Tests\TestCase;

/** Cabeçalhos de segurança e proteções de envio de arquivos. */
class SecurityTest extends TestCase
{
    use InteractsWithAdmins, InteractsWithCatalog, RefreshDatabase;

    public function test_api_publica_tem_cabecalhos_de_seguranca_e_csp_restritiva(): void
    {
        $this->seed(\Database\Seeders\ContactSettingsSeeder::class);
        $resp = $this->getJson('/api/v1/public/site')->assertOk();

        $resp->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringContainsString("default-src 'none'", $resp->headers->get('Content-Security-Policy'));
        $this->assertFalse($resp->headers->has('Strict-Transport-Security'), 'sem HTTPS não manda HSTS');
    }

    public function test_html_do_site_nao_recebe_a_csp_da_api(): void
    {
        $resp = $this->get('/_shell/pt')->assertOk();
        $resp->assertHeader('X-Frame-Options', 'DENY');
        $this->assertFalse($resp->headers->has('Content-Security-Policy'), 'a CSP de JSON quebraria a página');
    }

    public function test_respostas_do_painel_nao_ficam_em_cache_e_https_ganha_hsts(): void
    {
        $this->actingAs($this->makeAdmin(), 'web');
        $resp = $this->fromPanel()->getJson('/api/v1/admin/admins')->assertOk();
        $this->assertStringContainsString('no-store', $resp->headers->get('Cache-Control'));

        $secure = $this->fromPanel()->getJson('https://localhost/api/v1/admin/admins')->assertOk();
        $this->assertStringContainsString('max-age=31536000', $secure->headers->get('Strict-Transport-Security'));
    }

    public function test_imagem_com_dimensoes_gigantes_e_recusada_antes_de_processar(): void
    {
        $this->fakeDisks();
        $this->actingAs($this->makeAdmin(), 'web');

        // PNG minúsculo que declara 20.000 × 20.000 px (400 MP): "bomba de descompressão"
        $ihdr = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr))
            .pack('N', 0).'IEND'.pack('N', crc32('IEND'));
        $path = tempnam(sys_get_temp_dir(), 'bomb');
        file_put_contents($path, $png);
        $file = new UploadedFile($path, 'bomba.png', 'image/png', null, true);

        $this->fromPanel()->post('/api/v1/admin/media', ['file' => $file], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_pdf_falso_e_recusado(): void
    {
        $this->fakeDisks();
        $this->actingAs($this->makeAdmin(), 'web');
        $fake = UploadedFile::fake()->createWithContent('documento.pdf', '<script>alert(1)</script>');

        $this->fromPanel()->post('/api/v1/admin/media/documents', ['file' => $fake], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_download_do_original_mantem_acentos_e_tira_caracteres_perigosos(): void
    {
        $this->fakeDisks();
        $this->actingAs($this->makeAdmin(), 'web');
        $media = $this->makeImage();
        $media->forceFill(['original_filename' => "Ateliê \"x\"\r\n/../a.jpg"])->save();

        $resp = $this->fromPanel()->get("/api/v1/admin/media/{$media->id}/original")->assertOk();
        $disposition = (string) $resp->headers->get('Content-Disposition');

        $this->assertStringContainsString("filename*=utf-8''Ateli%C3%AA", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertStringNotContainsString('/', rawurldecode(explode("filename*=utf-8''", $disposition)[1]));
    }
}
