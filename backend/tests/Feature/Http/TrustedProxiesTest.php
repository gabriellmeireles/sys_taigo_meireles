<?php

namespace Tests\Feature\Http;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Atrás do Caddy (produção): IP do visitante e HTTPS vêm dos cabeçalhos X-Forwarded-*. */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_teste/origem', fn () => ['ip' => request()->ip(), 'https' => request()->secure()]);
    }

    private function viaProxy()
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-For' => '200.100.50.25', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/_teste/origem');
    }

    public function test_confia_no_proxy_configurado(): void
    {
        config(['platform.trusted_proxies' => '172.16.0.0/12,10.0.0.0/8']);

        $this->viaProxy()->assertJson(['ip' => '200.100.50.25', 'https' => true]);
    }

    public function test_sem_configuracao_ignora_os_cabecalhos(): void
    {
        config(['platform.trusted_proxies' => null]);

        $this->viaProxy()->assertJson(['ip' => '172.18.0.5', 'https' => false]);
    }

    public function test_cabecalhos_de_quem_nao_e_o_proxy_sao_ignorados(): void
    {
        config(['platform.trusted_proxies' => '10.0.0.0/8']);

        $this->viaProxy()->assertJson(['ip' => '172.18.0.5', 'https' => false]);
    }
}
