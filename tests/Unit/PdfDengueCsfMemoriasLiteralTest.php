<?php

namespace Tests\Unit;

use App\Support\Artigos\EnriquecerHtmlLiteralDoPdf;
use App\Support\Artigos\ExtrairTextoPdf;
use App\Support\Artigos\MontarArtigoLiteralDoPdf;
use App\Support\Artigos\NormalizarMetadadosEditoriaisPdf;
use App\Support\Artigos\RefinarMetadadosExtracaoPdf;
use PHPUnit\Framework\TestCase;

/**
 * Validação literal e minuciosa do PDF Memórias 8325 (dengue CSF Amazonia)
 * contra o pipeline de fallback (sem Gemini).
 */
class PdfDengueCsfMemoriasLiteralTest extends TestCase
{
    private string $pdfPath;

    /** @var array<string, mixed> */
    private array $extracao;

    private string $resumoHtml;

    private string $corpoHtml;

    private string $corpoPlano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdfPath = dirname(__DIR__).'/Fixtures/pdfs/8325-dengue-csf-amazonia.pdf';

        if (! is_file($this->pdfPath)) {
            $this->markTestSkipped('Fixture PDF ausente: tests/Fixtures/pdfs/8325-dengue-csf-amazonia.pdf');
        }

        $textoPdf = (new ExtrairTextoPdf)->deArquivo($this->pdfPath);
        $metadados = (new RefinarMetadadosExtracaoPdf)->refinar($textoPdf, []);
        $this->extracao = (new MontarArtigoLiteralDoPdf)->montar($textoPdf, $metadados);

        $normalizar = new NormalizarMetadadosEditoriaisPdf;
        $enriquecer = new EnriquecerHtmlLiteralDoPdf;

        $this->resumoHtml = $enriquecer->polirCampoRico((string) ($this->extracao['resumo'] ?? ''));
        $this->extracao['endereco_instituicoes'] = $normalizar->enderecoInstituicoes((string) ($this->extracao['endereco_instituicoes'] ?? ''));
        $this->extracao['autor_correspondente'] = $normalizar->autorCorrespondente((string) ($this->extracao['autor_correspondente'] ?? ''));
        $this->corpoHtml = $enriquecer->polir((string) ($this->extracao['conteudo_html'] ?? ''), [], []);
        $this->corpoPlano = $this->plano($this->corpoHtml);
    }

    public function test_titulo_doi_autores_e_keywords_sao_literais_do_pdf(): void
    {
        $this->assertSame(
            'Importance of cerebrospinal fluid investigation during dengue infection in Brazilian Amazonia Region',
            $this->extracao['titulo'],
        );
        $this->assertSame('10.1590/0074-02760180450', $this->extracao['doi']);

        $this->assertSame([
            ['nome' => 'Michele de Souza Bastos', 'marcadores' => '1/+'],
            ['nome' => 'Valquiria do Carmo Alves Martins', 'marcadores' => '2'],
            ['nome' => 'Natália Lessa da Silva', 'marcadores' => '1'],
            ['nome' => 'Samya Jezine', 'marcadores' => '1'],
            ['nome' => 'Sérgio Pinto', 'marcadores' => '1'],
            ['nome' => 'Valderjane Aprigio', 'marcadores' => '1'],
            ['nome' => 'Rossicleia Lins Monte', 'marcadores' => '1'],
            ['nome' => 'Silvio Fragoso', 'marcadores' => '1'],
            ['nome' => 'Marzia Puccioni-Sohler', 'marcadores' => '3'],
        ], $this->extracao['autores']);

        $this->assertSame([
            'flavivirus',
            'cerebrospinal fluid',
            'dengue virus',
            'immunoglobulin IgM',
            'meningitis/encephalitis',
        ], $this->extracao['palavras_chave']);
    }

    public function test_instituicoes_e_correspondente_preservam_literais_e_quebra_editorial(): void
    {
        $inst = (string) $this->extracao['endereco_instituicoes'];
        $corr = (string) $this->extracao['autor_correspondente'];

        $this->assertStringContainsString('<sup>1</sup>Fundação de Medicina Tropical Dr Heitor Vieira Dourado, Manaus, AM, Brasil', $inst);
        $this->assertStringContainsString('<sup>2</sup>Fundação Centro de Controle de Oncologia do Estado do Amazonas, Manaus, AM, Brasil', $inst);
        $this->assertStringContainsString('<sup>3</sup>Universidade Federal do Estado do Rio de Janeiro/Universidade Federal do Rio de Janeiro, Rio de Janeiro, RJ, Brasil', $inst);
        $this->assertSame(2, substr_count($inst, '<br>'));
        $this->assertSame(3, substr_count($inst, '<sup>'));

        $this->assertStringContainsString('Financial support: MCTI/CNPQ/Universal 14/2014, FAPEAM Universal Amazonas 021/2012, FAPERJ (Edital Programa Pesquisa em Zika, Chikungunya e Dengue - No. 18/2015, Brazil).', $corr);
        $this->assertStringContainsString('michele@fmt.am.gov.br', $corr);
        $this->assertStringContainsString('Received 24 September 2018', $corr);
        $this->assertStringContainsString('Accepted 21 November 2018', $corr);
        $this->assertGreaterThanOrEqual(3, substr_count($corr, '<br>'));
    }

    public function test_resumo_tem_cinco_paragrafos_estruturados_literais(): void
    {
        $this->assertSame(5, substr_count($this->resumoHtml, '<p>'));
        $this->assertDoesNotMatchRegularExpression('/<h[1-6][^>]*>\s*(?:<[^>]+>\s*)*Abstract/iu', $this->resumoHtml);
        $this->assertDoesNotMatchRegularExpression('/Key words?\s*:/iu', $this->resumoHtml);

        $this->assertStringContainsString('<p><strong>BACKGROUND</strong> Amazon, the largest tropical forest of the world, has suffered from dengue outbreaks since 1998.', $this->resumoHtml);
        $this->assertStringContainsString('<p><strong>OBJECTIVE</strong> To evaluate the importance of CSF investigation in patients with acute dengue virus (DENV) infection of CNS.</p>', $this->resumoHtml);
        $this->assertStringContainsString('<p><strong>METHODS</strong> CSF samples of 700 patients were analysed by reverse transcription polymerase chain reaction (RT-PCR)', $this->resumoHtml);
        $this->assertStringContainsString('<p><strong>FINDINGS</strong> DENV infection was detected in 4.3% of the CSF samples; 85.7% (24/28) by DENV IgM and 14.3% (4/28) by viral RNA.', $this->resumoHtml);
        $this->assertStringContainsString('DENV-2 (three patients) and DENV-1 (one patient)', $this->resumoHtml);
        $this->assertStringContainsString('<em>Mycobacterium tuberculosis</em>', $this->resumoHtml);
        $this->assertStringContainsString('<p><strong>CONCLUSIONS</strong> We found intense inflammatory CSF that is unusual in CNS disorders caused by dengue infection.', $this->resumoHtml);
        $this->assertStringContainsString('Amerindian Brazilian population', $this->resumoHtml);
    }

    public function test_corpo_respeita_inicio_costura_de_coluna_e_paragrafos_do_pdf(): void
    {
        $this->assertStringStartsWith(
            'Dengue virus (DENV) is a sense stranded RNA virus, belonging to genus Flavivirus a member of Flaviviridae family',
            $this->corpoPlano,
        );
        $this->assertStringContainsString('followed by DENV-2 in 2001, DENV-3 in 2002, and DENV-', $this->corpoPlano);
        $this->assertDoesNotMatchRegularExpression('/(?<!fol)lowed by DENV-2/u', $this->corpoPlano);
        $this->assertStringNotContainsString('Financial support', $this->corpoPlano);
        $this->assertStringNotContainsString('Michele de SUBJECTS', $this->corpoPlano);
        $this->assertDoesNotMatchRegularExpression('/et al\.\s*\d+\|\d+/u', $this->corpoPlano);
        $this->assertDoesNotMatchRegularExpression('/isasense|Itisavector|Dengueisanendemic/u', $this->corpoPlano);

        $this->assertStringContainsString('Half of the world’s population is at risk of dengue infection', $this->corpoPlano);
        $this->assertStringContainsString('Amazonia is the largest tropical forest of the world and majority of it is located in Amazonas state, Brazil', $this->corpoPlano);
        $this->assertStringContainsString('highest Amerindian ancestral influence observed in Brazil', $this->corpoPlano);
        $this->assertStringContainsString('Dengue infection is often oligosymptomatic', $this->corpoPlano);
        $this->assertStringContainsString('Guillain Barré syndrome, and neuromyelitis optica', $this->corpoPlano);
        $this->assertStringContainsString('In this study, we have evaluated the frequency of dengue infection in CSF samples', $this->corpoPlano);

        preg_match_all('/<(p|h2)\b[^>]*>(.*?)<\/\1>/is', $this->corpoHtml, $m, PREG_SET_ORDER);
        $blocos = array_map(fn (array $b): string => $this->plano($b[2]), $m);

        $primeiro = $this->primeiroBlocoQueComecaCom($blocos, 'Dengue virus (DENV) is a sense');
        $this->assertStringStartsWith('Dengue virus (DENV) is a sense stranded RNA virus, belonging to genus Flavivirus a member of Flaviviridae family, and has four distinct serotypes (DENV 1-4). It is a vector-borne disease mainly transmitted by the mosquito Aedes aegypti. Dengue is an endemic disease that causes about 50 to 100 million infections annually in more than 100 countries. Half of the world’s population is at risk of dengue infection.', $primeiro);
        $this->assertMatchesRegularExpression('/infection\.\s*\(1\)\s*$/u', $primeiro);
        $this->assertStringStartsWith('Amazonia is the largest tropical forest of the world', $this->primeiroBlocoQueComecaCom($blocos, 'Amazonia is the largest'));
        $this->assertStringStartsWith('Dengue infection is often oligosymptomatic', $this->primeiroBlocoQueComecaCom($blocos, 'Dengue infection is often'));

        $iDenv = $this->indiceBloco($blocos, 'Dengue virus (DENV) is a sense');
        $iAmazonia = $this->indiceBloco($blocos, 'Amazonia is the largest');
        $iOligo = $this->indiceBloco($blocos, 'Dengue infection is often');
        $iSubjects = $this->indiceBloco($blocos, 'SUBJECTS AND METHODS');
        $iStudy = $this->indiceBloco($blocos, 'Study design, population and period');

        $this->assertLessThan($iAmazonia, $iDenv);
        $this->assertLessThan($iOligo, $iAmazonia);
        $this->assertLessThan($iSubjects, $iOligo);
        $this->assertSame($iSubjects + 1, $iStudy);
        $this->assertSame('SUBJECTS AND METHODS', $blocos[$iSubjects]);
        $this->assertStringContainsString('<h2><strong>SUBJECTS AND METHODS</strong></h2>', $this->corpoHtml);
    }

    public function test_costura_hyperproteinorrachia_partida_pela_table_e_cabecalho(): void
    {
        $this->assertStringContainsString(
            'Nineteen patients (67.8%) had hyperproteinorrachia (> 45 mg/dL), which was very pronounced in nine patients (47.4%, 9/19)',
            $this->corpoPlano,
        );
        $this->assertDoesNotMatchRegularExpression('/^45 mg\/dL\)/u', $this->corpoPlano);
        $this->assertStringNotContainsString('<p>45 mg/dL)', $this->corpoHtml);
        $this->assertStringContainsString('median level of protein in CSF was 68.3 mg/dL', $this->corpoPlano);
    }

    public function test_subjects_ethics_e_referencias_iniciais_literais(): void
    {
        $this->assertStringContainsString(
            'Study design, population and period - A retrospective study was conducted at the Tropical Medicine Foundation (FMT-HVD)',
            $this->corpoPlano,
        );
        $this->assertStringContainsString('emergency department of FMT-HVD during period 2011-2017', $this->corpoPlano);
        $this->assertStringContainsString(
            'Ethics - This study was part of an ongoing nervous system viral infection surveillance program approved by the Ethical Review Board of the Fundação de Medicina Tropical Dr Heitor Vieira Dourado',
            $this->corpoPlano,
        );

        $refs = $this->extracao['referencias'] ?? [];
        $this->assertIsArray($refs);
        $this->assertGreaterThanOrEqual(28, count($refs));
        $this->assertStringContainsString(
            'WHO - World Health Organization. Dengue guidelines for diagnosis, treatment, prevention and control',
            (string) $refs[0],
        );
        $this->assertStringContainsString(
            'Santos SEB, Guerreiro JF. The indigenous contribution to the formation of the population of the Brazilian Amazon region',
            (string) $refs[1],
        );
    }

    /**
     * @param  list<string>  $blocos
     */
    private function primeiroBlocoQueComecaCom(array $blocos, string $prefixo): string
    {
        foreach ($blocos as $bloco) {
            if (str_starts_with($bloco, $prefixo)) {
                return $bloco;
            }
        }

        $this->fail('Nenhum bloco começa com: '.$prefixo);
    }

    /**
     * @param  list<string>  $blocos
     */
    private function indiceBloco(array $blocos, string $prefixo): int
    {
        foreach ($blocos as $i => $bloco) {
            if ($bloco === $prefixo || str_starts_with($bloco, $prefixo)) {
                return $i;
            }
        }

        $this->fail('Bloco não encontrado: '.$prefixo);
    }

    private function plano(string $html): string
    {
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }
}
