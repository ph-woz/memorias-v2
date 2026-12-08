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
}
