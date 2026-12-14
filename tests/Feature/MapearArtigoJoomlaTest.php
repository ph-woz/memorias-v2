<?php

namespace Tests\Feature;

use App\Support\Importacao\MapearArtigoJoomla;
use Tests\TestCase;

class MapearArtigoJoomlaTest extends TestCase
{
    public function test_texto_do_html_tira_marcacao_do_nome_site_do_legado(): void
    {
        $mapper = app(MapearArtigoJoomla::class);

        $this->assertSame('Helminthiasis *', $mapper->textoDoHtml('<p>Helminthiasis *</p>'));
        $this->assertSame('Disease control', $mapper->textoDoHtml("&lt;p&gt;Disease&amp;nbsp;control&lt;/p&gt;\n"));
        $this->assertSame('Vaccine', $mapper->textoDoHtml('Vaccine'));
        $this->assertNull($mapper->textoDoHtml('<p> </p>'));
    }

    public function test_desfaz_utf8_gravado_duas_vezes_sem_mexer_em_texto_correto(): void
    {
        $mapper = app(MapearArtigoJoomla::class);

        $this->assertSame('Maranhão', $mapper->desfazerMojibake('MaranhÃ£o'));
        $this->assertSame('teste com espaçoo', $mapper->desfazerMojibake('teste com espaÃ§oo'));
        $this->assertSame('SÃO PAULO', $mapper->desfazerMojibake('SÃO PAULO'));
        $this->assertSame('Pará', $mapper->desfazerMojibake('Pará'));
        $this->assertNull($mapper->desfazerMojibake(null));
    }

    public function test_fecha_html_truncado_sem_alterar_o_texto(): void
    {
        $mapper = app(MapearArtigoJoomla::class);

        $this->assertSame('<p>confirmation assay</p>', $mapper->fecharHtml('<p>confirmation assay<'));
        $this->assertSame('<p>factor 1&lt;</p>', $mapper->fecharHtml('<p>factor 1<', manterMenorQueFinal: true));
        $this->assertSame('<p>Phlebotominae)</p>', $mapper->fecharHtml('<p>Phlebotominae)</p'));
        $this->assertSame('<p>TNF-<span>a</span><span> blockade </span></p>', $mapper->fecharHtml('<p>TNF-<span>a</span><span> blockade </s'));
        $this->assertSame('<p><i>Aedes aegypti</i> e <b>outros</b></p>', $mapper->fecharHtml('<p><i>Aedes aegypti</i> e <b>outros'));
        $this->assertSame('<p>p<0.05 e <br> fim<img src="x.jpg"></p>', $mapper->fecharHtml('<p>p<0.05 e <br> fim<img src="x.jpg">'));
        $this->assertSame('<p>completo</p>', $mapper->fecharHtml('<p>completo</p>'));
        $this->assertNull($mapper->fecharHtml(null));
    }
}
