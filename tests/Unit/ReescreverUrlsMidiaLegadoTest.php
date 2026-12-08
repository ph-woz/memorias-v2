<?php

namespace Tests\Unit;

use App\Support\Importacao\ReescreverUrlsMidiaLegado;
use Tests\TestCase;

class ReescreverUrlsMidiaLegadoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['memorias.legacy_public_url' => 'https://memorias.ioc.fiocruz.br']);
    }

    public function test_midia_relativa_e_absoluta_do_legado_vai_para_storage_local_com_mesmo_caminho(): void
    {
        $midias = new ReescreverUrlsMidiaLegado;

        $html = '<img src="images/revistas/2019/114/a b.jpg"><img src="/images/revistas/x.gif">'
            .'<a href="../images/revistas/f.jpg#b">fig</a>'
            .'<img src="https://memorias.ioc.fiocruz.br/media/com_memorias/imagens/c.png">';

        $resultado = $midias->html($html);

        $this->assertStringContainsString('src="/storage/legado/images/revistas/2019/114/a b.jpg"', $resultado);
        $this->assertStringContainsString('src="/storage/legado/images/revistas/x.gif"', $resultado);
        $this->assertStringContainsString('href="/storage/legado/images/revistas/f.jpg#b"', $resultado);
        $this->assertStringContainsString('src="/storage/legado/media/com_memorias/imagens/c.png"', $resultado);
        $this->assertSame($resultado, $midias->html($resultado), 'Reescrita deve ser idempotente.');
    }

    public function test_links_de_pagina_externos_e_ancoras_nao_viram_midia(): void
    {
        $midias = new ReescreverUrlsMidiaLegado;

        $resultado = $midias->html(
            '<a href="content/past-issues">x</a><a href="#back">+</a>'
            .'<a href="mailto:a@b.c">m</a><img src="http://www.scielo.br/img/revistas/a.gif">'
        );

        $this->assertStringContainsString('href="https://memorias.ioc.fiocruz.br/content/past-issues"', $resultado);
        $this->assertStringContainsString('href="#back"', $resultado);
        $this->assertStringContainsString('href="mailto:a@b.c"', $resultado);
        $this->assertStringContainsString('src="http://www.scielo.br/img/revistas/a.gif"', $resultado);
    }

    public function test_lista_arquivos_locais_decodificados_e_url_de_origem(): void
    {
        $midias = new ReescreverUrlsMidiaLegado;

        $arquivos = $midias->arquivosLocais('<img src="/storage/legado/images/a%20b.jpg#f1"><img src="/storage/legado/images/a%20b.jpg">');

        $this->assertSame(['legado/images/a b.jpg'], $arquivos);
        $this->assertSame('https://memorias.ioc.fiocruz.br/images/a%20b.jpg', $midias->urlDeOrigem('legado/images/a b.jpg'));
    }
}
