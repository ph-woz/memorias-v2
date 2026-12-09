<?php

namespace Tests\Unit;

use App\Support\Artigos\HtmlInlineSeguro;
use PHPUnit\Framework\TestCase;

class HtmlInlineSeguroTest extends TestCase
{
    public function test_mantem_tipografia_inline_e_remove_blocos_atributos_e_scripts(): void
    {
        $this->assertSame(
            '<em>M. brisbanense</em> &amp; <sup>2</sup> alert(1)',
            HtmlInlineSeguro::limpar('<p><em style="x" onclick="y">M. brisbanense</em> &amp; <sup>2</sup> <script>alert(1)</script></p>'),
        );
    }

    public function test_decodifica_marcacao_que_o_legado_guardou_codificada(): void
    {
        $this->assertSame('sterol C14α demethylase', HtmlInlineSeguro::limpar('&lt;p&gt;sterol C14&alpha;&amp;nbsp;&lt;span&gt;demethylase &lt;/span&gt;&lt;/p&gt;'));
        $this->assertSame(
            '<em>Paracoccidioides venezuelensis</em>',
            HtmlInlineSeguro::limpar('&lt;p&gt;&amp;lt;p&amp;gt;&lt;em&gt;Paracoccidioides venezuelensis&lt;/em&gt;&amp;lt;/p&amp;gt;&lt;/p&gt;'),
        );
        $this->assertSame('a &lt; b', HtmlInlineSeguro::limpar('a &lt; b'));
    }
}
