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
}
