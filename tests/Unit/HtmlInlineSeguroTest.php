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

    public function test_preserva_menor_que_de_doi_sici(): void
    {
        $this->assertSame(
            'ChemBioChem. doi:10.1002/1439-7633(20010601)2:6&lt;392::aid-cbic392&gt;3.0.co;2-n. <em>x</em>',
            HtmlInlineSeguro::limpar('<p>ChemBioChem. doi:10.1002/1439-7633(20010601)2:6<392::aid-cbic392>3.0.co;2-n. <em>x</em></p>'),
        );
    }
}
