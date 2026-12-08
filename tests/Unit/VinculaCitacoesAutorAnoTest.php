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
        $this->assertStringContainsString('<sup>8</sup></button></em>)', $resultado);
    }

    public function test_rotulo_mais_longo_tem_prioridade_e_nao_altera_tags(): void
    {
        $html = '<p title="Canals et al.">(Canals et al. 2017a; Canals et al. 1993)</p>';

        $resultado = (new VinculaCitacoesAutorAno)($html, [1 => 'Canals et al.', 2 => 'Canals et al. 2017a']);

        $this->assertStringStartsWith('<p title="Canals et al.">', $resultado);
        $this->assertStringContainsString('<em>Canals et al. 2017a <button type="button" class="citacao-ref" data-refs="2"', $resultado);
        $this->assertStringContainsString('<em>Canals et al. <button type="button" class="citacao-ref" data-refs="1"', $resultado);
    }

    public function test_sem_rotulos_retorna_html_intacto(): void
    {
        $html = '<p>(Padhye et al.1992)</p>';

        $this->assertSame($html, (new VinculaCitacoesAutorAno)($html, [1 => null, 2 => '  ', 3 => 'Padhye et al. 1992']));
    }
}
