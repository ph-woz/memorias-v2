<?php

namespace Tests\Unit;

use App\Support\Artigos\VinculaCitacoesNoConteudo;
use PHPUnit\Framework\TestCase;

class VinculaCitacoesNoConteudoTest extends TestCase
{
    public function test_envolve_superscript_com_numeros_em_botao_clicavel(): void
    {
        $html = '<p>Texto<sup>30, 31</sup> continua.</p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('class="citacao-ref"', $resultado);
        $this->assertStringContainsString('data-refs="30,31"', $resultado);
        $this->assertStringContainsString('<sup>30, 31</sup>', $resultado);
    }

    public function test_nao_altera_superscript_sem_numeros(): void
    {
        $html = '<p>Nota<sup>*</sup></p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertSame($html, $resultado);
    }

    public function test_nao_usa_anos_bibliograficos_como_referencia(): void
    {
        $html = '<p>Brazil.<sup>(77, 1977, 2009, 9, 1, 123, 8, 78, 2017, 176, 364, 72)</sup> However,</p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('data-refs="77,78"', $resultado);
        $this->assertStringContainsString('<sup>77, 78</sup>', $resultado);
        $this->assertStringNotContainsString('1977', $resultado);
        $this->assertStringNotContainsString('data-refs="77,1977', $resultado);
    }

    public function test_nao_aninha_botao_quando_ja_vinculado(): void
    {
        $html = '<p>Texto<button type="button" class="citacao-ref" data-refs="2" aria-label="Abrir referência 2"><sup>2</sup></button> fim.</p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertSame(1, substr_count($resultado, 'citacao-ref'));
        $this->assertSame($html, $resultado);
    }

    public function test_citacao_limpa_do_legado_mantem_rotulo_literal_com_parenteses_e_intervalo(): void
    {
        $vincular = new VinculaCitacoesNoConteudo;

        $resultado = $vincular('<p>Texto.<sup>(1)</sup> Outro<sup>(3-5)</sup> e<sup>(6, 7)</sup></p>');

        $this->assertStringContainsString('data-refs="1" aria-label="Abrir referência 1"><sup>(1)</sup></button>', $resultado);
        $this->assertStringContainsString('data-refs="3,4,5" aria-label="Abrir referência 3, 4, 5"><sup>(3-5)</sup></button>', $resultado);
        $this->assertStringContainsString('data-refs="6,7"', $resultado);
        $this->assertStringContainsString('<sup>(6, 7)</sup></button>', $resultado);
    }

    public function test_citacao_do_legado_partida_em_dois_sup_mantem_parenteses(): void
    {
        $resultado = (new VinculaCitacoesNoConteudo)('<p>leptospirosis.<sup>(</sup><sup>7,13,14)</sup></p>');

        $this->assertStringContainsString('data-refs="7,13,14"', $resultado);
        $this->assertStringContainsString('<sup>(7,13,14)</sup></button>', $resultado);
    }

    public function test_citacao_sem_referencia_cadastrada_fica_como_texto_como_no_legado(): void
    {
        $html = '<p>Contentious.<sup>(235)</sup> Severe.<sup>(50, 51)</sup> Other<sup>(2)</sup></p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html, [1, 2, 50]);

        $this->assertStringContainsString('Contentious.<sup>(235)</sup>', $resultado);
        $this->assertStringContainsString('data-refs="50" aria-label="Abrir referência 50"><sup>(50, 51)</sup>', $resultado);
        $this->assertStringContainsString('data-refs="2"', $resultado);
        $this->assertStringNotContainsString('data-refs="235"', $resultado);
    }

    public function test_junta_citacao_partida_em_varios_sup_sem_perder_parenteses(): void
    {
        $html = '<p>Fim.<sup>(11</sup><sup>)</sup> Outro.<sup>(1</sup><sup>3)</sup> Mais.<sup>(</sup><sup>7,13)</sup></p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('data-refs="11" aria-label="Abrir referência 11"><sup>(11)</sup></button>', $resultado);
        $this->assertStringContainsString('data-refs="13" aria-label="Abrir referência 13"><sup>(13)</sup></button>', $resultado);
        $this->assertStringContainsString('data-refs="7,13" aria-label="Abrir referência 7, 13"><sup>(7,13)</sup></button>', $resultado);
    }

    public function test_texto_com_citacoes_entre_parenteses_preserva_sobrescritos_numericos(): void
    {
        $html = '<p>Proteins.<sup>(6)</sup> FAK at Tyr<sup>397</sup> (pY<sup>397</sup>), σ<sup>54</sup>-dependent, 10 cm<sup>2</sup>.</p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('data-refs="6"', $resultado);
        $this->assertStringContainsString('Tyr<sup>397</sup> (pY<sup>397</sup>), σ<sup>54</sup>-dependent, 10 cm<sup>2</sup>.', $resultado);
    }

    public function test_expoente_de_notacao_cientifica_nao_vira_citacao(): void
    {
        $html = '<p>Shown before.<sup>5</sup> E-value 4.70e-<sup>05</sup>, 5 &times; 10<sup>7</sup> cells, 1.2x10<sup>-3</sup> M.</p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('data-refs="5"', $resultado);
        $this->assertStringContainsString('4.70e-<sup>05</sup>', $resultado);
        $this->assertStringContainsString('10<sup>7</sup> cells', $resultado);
        $this->assertStringContainsString('1.2x10<sup>-3</sup> M', $resultado);
    }

    public function test_lista_entre_parenteses_exibe_virgula_e_espaco_como_no_legado(): void
    {
        $html = '<p>Um.<sup>(1,2,3)</sup> Dois.<sup>(4, 5)</sup> Tres.<sup>(6-8)</sup></p>';

        $resultado = (new VinculaCitacoesNoConteudo)($html);

        $this->assertStringContainsString('data-refs="1,2,3" aria-label="Abrir referência 1, 2, 3"><sup>(1, 2, 3)</sup>', $resultado);
        $this->assertStringContainsString('<sup>(4, 5)</sup>', $resultado);
        $this->assertStringContainsString('<sup>(6-8)</sup>', $resultado);
    }

    public function test_citacao_sem_referencia_cadastrada_tambem_exibe_virgula_e_espaco(): void
    {
        $resultado = (new VinculaCitacoesNoConteudo)('<p>febre.<sup>(32,33)</sup> Fim.<sup>(1)</sup></p>', [1]);

        $this->assertStringContainsString('febre.<sup>(32, 33)</sup> Fim.', $resultado);
        $this->assertStringContainsString('data-refs="1"', $resultado);
    }

    public function test_citacao_com_espaco_inicial_fica_como_gravada_e_lista_com_espaco_final_e_formatada(): void
    {
        $resultado = (new VinculaCitacoesNoConteudo)('<p>A.<sup>(2,4) </sup>B<sup> (9)</sup> C.<sup>(16) </sup>D</p>', [2, 4, 9, 16]);

        $this->assertStringContainsString('<sup>(2, 4) </sup></button>B', $resultado);
        $this->assertStringContainsString('<sup> (9)</sup></button> C.', $resultado);
        $this->assertStringContainsString('<sup>(16) </sup></button>D', $resultado);
    }

    public function test_numero_com_referencias_repetidas_e_numero_de_quatro_digitos_como_no_legado(): void
    {
        $resultado = (new VinculaCitacoesNoConteudo)('<p>A.<sup>(2)</sup> B.<sup>(4,1819,5)</sup></p>', [2, 2, 2, 4, 5]);

        $this->assertStringContainsString('<sup>(2, 2, 2)</sup>', $resultado);
        $this->assertStringContainsString('<sup>(4, 1819, 5)</sup>', $resultado);
    }

    public function test_sup_vazio_depois_de_citacao_completa_nao_e_juntado(): void
    {
        $resultado = (new VinculaCitacoesNoConteudo)('<p>IL-18.<sup>(19,20)</sup><sup> </sup></p>', [19, 20]);

        $this->assertStringContainsString('<sup>(19, 20)</sup></button><sup> </sup>', $resultado);
    }
}
