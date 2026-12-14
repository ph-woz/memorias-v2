<?php

namespace Tests\Unit;

use App\Support\Artigos\VinculaCitacoesAutorAno;
use PHPUnit\Framework\TestCase;

class VinculaCitacoesAutorAnoTest extends TestCase
{
    public function test_numera_todas_as_ocorrencias_do_rotulo_com_o_numero_da_referencia(): void
    {
        $resultado = (new VinculaCitacoesAutorAno)('<p>(Kauffman 2006), again (Kauffman 2006).</p>', [8 => 'Kauffman 2006']);

        $this->assertSame(2, substr_count($resultado, '<em>Kauffman 2006 <button type="button" class="citacao-ref" data-refs="8"'));
        $this->assertStringContainsString('<sup>8</sup></button></em> )', $resultado);
    }

    public function test_aplica_rotulos_na_ordem_das_referencias_como_o_legado(): void
    {
        $resultado = (new VinculaCitacoesAutorAno)('<p>(WHO 1985, 2008)</p>', [13 => 'WHO 1985, 2008', 12 => 'WHO 1985']);

        $this->assertStringContainsString('(<em>WHO 1985 <button type="button" class="citacao-ref" data-refs="12"', $resultado);
        $this->assertStringNotContainsString('data-refs="13"', $resultado);
    }

    public function test_nao_reprocessa_trecho_ja_vinculado_nem_altera_tags(): void
    {
        $html = '<p title="Canals et al.">(Canals et al. 2017a; Canals et al. 1993)</p>';

        $resultado = (new VinculaCitacoesAutorAno)($html, [1 => 'Canals et al. 2017a', 2 => 'Canals et al.']);

        $this->assertStringStartsWith('<p title="Canals et al.">', $resultado);
        $this->assertSame(1, substr_count($resultado, 'data-refs="1"'));
        $this->assertSame(1, substr_count($resultado, 'data-refs="2"'));
        $this->assertStringContainsString('; <em>Canals et al. <button type="button" class="citacao-ref" data-refs="2"', $resultado);
    }

    public function test_sem_rotulos_retorna_html_intacto(): void
    {
        $html = '<p>(Padhye et al.1992)</p>';

        $this->assertSame($html, (new VinculaCitacoesAutorAno)($html, [1 => null, 2 => '  ', 3 => 'Padhye et al. 1992']));
    }
}
