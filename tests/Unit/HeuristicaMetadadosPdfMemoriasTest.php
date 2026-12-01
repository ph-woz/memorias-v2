<?php

namespace Tests\Unit;

use App\Support\Artigos\HeuristicaMetadadosPdfMemorias;
use PHPUnit\Framework\TestCase;

class HeuristicaMetadadosPdfMemoriasTest extends TestCase
{
    public function test_completa_metadados_do_layout_memorias(): void
    {
        $texto = <<<'TXT'
Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 116: e210015, 2021 1|10online | memorias.ioc.fiocruz.br
REVIEW
Do the new triatomine species pose new challenges or strategies
for monitoring Chagas disease? An overview from 1979-2021
Jane Costa
1
/
+
, Carolina Dale
1
, Cleber Galvão
2
, Carlos Eduardo Almeida
3,4
, Jean Pierre Dujardin
5
1
Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo Cruz, Laboratório de Biodiversidade Entomológica, Rio de Janeiro, RJ, Brasil
2
Institut de Recherche pour le Développement, Montpellier, France
3
Universidade Federal do Pará, Belém, PA, Brasil
4
Universidade Federal do Rio de Janeiro, Rio de Janeiro, RJ, Brasil
5
Institut de Recherche pour le Développement, Montpellier, France
Chagas disease persists as one of the most important, and yet most neglected, diseases in the world, and several changes in
its epidemiological aspects have been recorded since its discovery. Currently, some of the most relevant changes are related to
the reduction in the incidence of the endemic due to the control of the most important vectors.
Key words: American Trypanosomiasis - vectors - Triatominae subfamily
doi: 10.1590/0 074 - 02760210 015
Financial support: CNPq, FAPESP.
+ Corresponding author: jcosta@ioc.fiocruz.br
https://orcid.org/0000-0001-6664-1394
Received 14 January 2021
Accepted 04 May 2021
Despite the great achievements in controlling Chagas disease, also known as American Trypanosomiasis, major problems remain.
REFERENCES
1. Lent H, Wygodzinsky P. Revision of the Triatominae. 1979.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertStringContainsString('Do the new triatomine species pose new challenges', $resultado['titulo']);
        $this->assertSame('10.1590/0074-02760210015', $resultado['doi']);
        $this->assertSame([
            ['nome' => 'Jane Costa', 'marcadores' => '1/+'],
            ['nome' => 'Carolina Dale', 'marcadores' => '1'],
            ['nome' => 'Cleber Galvão', 'marcadores' => '2'],
            ['nome' => 'Carlos Eduardo Almeida', 'marcadores' => '3,4'],
            ['nome' => 'Jean Pierre Dujardin', 'marcadores' => '5'],
        ], $resultado['autores']);
        $this->assertContains('American Trypanosomiasis', $resultado['palavras_chave']);
        $this->assertStringStartsWith('Chagas disease persists', $resultado['resumo']);
        $correspondente = (string) $resultado['autor_correspondente'];
        $this->assertStringStartsWith('Financial support:', $correspondente);
        $this->assertStringContainsString('jcosta@ioc.fiocruz.br', $correspondente);
        $this->assertStringContainsString('https://orcid.org/0000-0001-6664-1394', $correspondente);
        $this->assertStringContainsString('Received 14 January 2021', $correspondente);
        $this->assertStringContainsString('Accepted 04 May 2021', $correspondente);
        $instituicoes = (string) $resultado['endereco_instituicoes'];
        $this->assertStringContainsString('Fundação Oswaldo Cruz-Fiocruz', $instituicoes);
        $this->assertStringContainsString('Institut de Recherche pour le Développement', $instituicoes);
        $this->assertStringNotContainsString('1 / +', $instituicoes);
        $this->assertStringNotContainsString('Carolina Dale', $instituicoes);
        $this->assertStringContainsString('Despite the great achievements', $resultado['marcador_inicio_corpo']);
        $this->assertSame('REFERENCES', $resultado['marcador_inicio_referencias']);
    }

    public function test_titulo_para_antes_de_autores_com_particulas(): void
    {
        $texto = <<<'TXT'
Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 114: e180450, 2019 1|7online | memorias.ioc.fiocruz.br
ORIGINAL ARTICLE
Importance of cerebrospinal fluid investigation
during dengue infection in Brazilian Amazonia Region
Michele de Souza Bastos
1
/
+
, Valquiria do Carmo Alves Martins
2
, Natália Lessa da Silva
1
, Samya Jezine
1
, Marzia Puccioni-Sohler
3
1
Fundação de Medicina Tropical Dr Heitor Vieira Dourado, Manaus, AM, Brasil
2
Fundação Centro de Controle de Oncologia do Estado do Amazonas, Manaus, AM, Brasil
3
Universidade Federal do Estado do Rio de Janeiro, Rio de Janeiro, RJ, Brasil
BACKGROUND Amazon, the largest tropical forest of the world, has suffered from dengue outbreaks since 1998.
OBJECTIVE To evaluate the importance of CSF investigation.
METHODS CSF samples of 700 patients were analysed.
FINDINGS DENV infection was detected in 4.3% of the CSF samples.
Key words: dengue - cerebrospinal fluid - Amazonia
doi: 10.1590/0074-02760180450
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertSame(
            'Importance of cerebrospinal fluid investigation during dengue infection in Brazilian Amazonia Region',
            $resultado['titulo'],
        );
        $this->assertStringNotContainsString('Michele', $resultado['titulo']);
        $this->assertStringNotContainsString('Bastos', $resultado['titulo']);
        $this->assertSame('importance-of-cerebrospinal-fluid-investigation-during-dengue-infection-in-brazilian-amazonia-region', $resultado['slug']);
        $this->assertSame([
            ['nome' => 'Michele de Souza Bastos', 'marcadores' => '1/+'],
            ['nome' => 'Valquiria do Carmo Alves Martins', 'marcadores' => '2'],
            ['nome' => 'Natália Lessa da Silva', 'marcadores' => '1'],
            ['nome' => 'Samya Jezine', 'marcadores' => '1'],
            ['nome' => 'Marzia Puccioni-Sohler', 'marcadores' => '3'],
        ], $resultado['autores']);
        $this->assertSame(['dengue', 'cerebrospinal fluid', 'Amazonia'], $resultado['palavras_chave']);
    }

    public function test_extrai_doi_mesmo_quando_cola_na_silaba_da_coluna(): void
    {
        $texto = <<<'TXT'
REVIEW
Importance of cerebrospinal fluid investigation during dengue infection in Brazilian Amazonia Region
Michele de Souza Bastos
1
Key words: flavivirus - cerebrospinal fluid
The population has suffered due to several dengue outbreaks with the introduction of DENV-1 in 1998, foldoi: 10.1590/0074-02760180450
Financial support: CNPq.
Accepted 21 November 2018
lowed by DENV-2 in 2001.
Despite the great achievements in controlling dengue remain as a public health challenge for amazonian populations.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertSame('10.1590/0074-02760180450', $resultado['doi']);
    }

    public function test_extrai_key_words_em_mais_de_uma_linha(): void
    {
        $texto = <<<'TXT'
CONCLUSIONS CSF examination is an important diagnostic support tool.
Key words: flavivirus - cerebrospinal fluid -
dengue virus - immunoglobulin IgM - meningitis/encephalitis
doi: 10.1590/0074-02760180450
Dengue virus (DENV) is a sense stranded RNA virus, belonging to genus Flavivirus.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, [
            'titulo' => 'Importance of cerebrospinal fluid investigation during dengue infection',
        ]);

        $this->assertSame([
            'flavivirus',
            'cerebrospinal fluid',
            'dengue virus',
            'immunoglobulin IgM',
            'meningitis/encephalitis',
        ], $resultado['palavras_chave']);
        $this->assertSame(
            'flavivirus, cerebrospinal fluid, dengue virus, immunoglobulin IgM, meningitis/encephalitis',
            $resultado['seo_palavras_chave'],
        );
    }

    public function test_corrige_titulo_que_ja_veio_com_autores_misturados(): void
    {
        $texto = <<<'TXT'
ORIGINAL ARTICLE
Importance of cerebrospinal fluid investigation
during dengue infection in Brazilian Amazonia Region
Michele de Souza Bastos
1
/
+
, Valquiria do Carmo Alves Martins
2
1
Fundação de Medicina Tropical Dr Heitor Vieira Dourado, Manaus, AM, Brasil
BACKGROUND Amazon forest has suffered from dengue outbreaks since 1998.
OBJECTIVE To evaluate CSF investigation.
METHODS CSF samples were analysed.
FINDINGS DENV was detected.
Key words: dengue - cerebrospinal fluid
doi: 10.1590/0074-02760180450
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, [
            'titulo' => 'Importance of cerebrospinal fluid investigation during dengue infection in Brazilian Amazonia Region Michele de Souza Bastos 1 / + , Valquiria do Carmo Alves Martins 2',
            'slug' => 'importance-of-cerebrospinal-fluid-investigation-during-dengue-infection-in-brazilian-amazonia-region-michele-de-souza-bastos-1',
        ]);

        $this->assertSame(
            'Importance of cerebrospinal fluid investigation during dengue infection in Brazilian Amazonia Region',
            $resultado['titulo'],
        );
        $this->assertSame(
            'importance-of-cerebrospinal-fluid-investigation-during-dengue-infection-in-brazilian-amazonia-region',
            $resultado['slug'],
        );
    }

    public function test_fundir_marcadores_quando_gemini_retorna_nomes_sem_indices(): void
    {
        $texto = <<<'TXT'
REVIEW
Do the new triatomine species pose new challenges or strategies
for monitoring Chagas disease? An overview from 1979-2021
Jane Costa
1
/
+
, Carolina Dale
1
1
Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo Cruz, Laboratório de Biodiversidade Entomológica, Rio de Janeiro, RJ, Brasil
Chagas disease persists as one of the most important neglected diseases.
Key words: American Trypanosomiasis - vectors
doi: 10.1590/0074-02760210015
Accepted 04 May 2021
Despite the great achievements in controlling Chagas disease remain.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, [
            'autores' => ['Jane Costa', 'Carolina Dale'],
        ]);

        $this->assertSame([
            ['nome' => 'Jane Costa', 'marcadores' => '1/+'],
            ['nome' => 'Carolina Dale', 'marcadores' => '1'],
        ], $resultado['autores']);
    }

    public function test_substitui_email_isolado_pelo_bloco_editorial_completo(): void
    {
        $texto = <<<'TXT'
doi: 10.1590/0074-02760210015
Financial support: CNPq, FAPESP (process no. 2016/08176-9), FAPERJ.
JC, CEA and CG are CNPq Research Productivity Granted - PQ-2 (303363/2017-7, 306357/2019-4, and 305182/2019-6).
+ Corresponding author: jcosta@ioc.fiocruz.br
https://orcid.org/0000-0001-6664-1394
Received 14 January 2021
Accepted 04 May 2021
Despite the great achievements in controlling Chagas disease.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, [
            'autor_correspondente' => 'jcosta@ioc.fiocruz.br',
        ]);

        $correspondente = (string) $resultado['autor_correspondente'];
        $this->assertStringContainsString('Financial support: CNPq, FAPESP (process no. 2016/08176-9), FAPERJ.', $correspondente);
        $this->assertStringContainsString('PQ-2 (303363/2017-7, 306357/2019-4, and 305182/2019-6)', $correspondente);
        $this->assertStringContainsString('+ Corresponding author: jcosta@ioc.fiocruz.br', $correspondente);
        $this->assertStringContainsString('https://orcid.org/0000-0001-6664-1394', $correspondente);
        $this->assertStringContainsString('Received 14 January 2021', $correspondente);
        $this->assertStringContainsString('Accepted 04 May 2021', $correspondente);
    }

    public function test_completa_abstract_estruturado_e_corpo_apos_key_words(): void
    {
        $texto = <<<'TXT'
Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 121: e250109, 2026 1|17online | memorias.ioc.fiocruz.br
RESEARCH ARTICLE
Extracellular vesicles isolated from the plasma of COVID-19 and sepsis
patients: characterisation and association with clinical outcomes
Ana Souza
1
/
+
, Bruno Lima
2
1
Universidade Federal de São Paulo, São Paulo, SP, Brasil
2
Fundação Oswaldo Cruz-Fiocruz, Belo Horizonte, MG, Brasil
BACKGROUND
 Extracellular vesicles (EVs) are involved in the pathogenesis of SARS-CoV-2 infection.
OBJECTIVES We analysed concentration and size of EVs in plasma samples.
METHODS Plasma samples from COVID-19 patients were analysed by NTA and flow cytometry.
FINDINGS NTA showed an increased concentration of microparticles in patients.
MAIN CONCLUSIONS Our findings suggest that patients EVs likely harboured viral components.
Key words: extracellular vesicles - SARS-CoV-2 - COVID-19 - sepsis
Since 2003, coronaviruses have been the cause of serious and fatal diseases in humans worldwide.
doi: 10.1590/0074-02760250109
Financial support: FAPESP.
+ Corresponding authors: ana@example.com
Received 29 April 2025
Accepted 26 September 2025
How to cite: Souza A, Lima B. Extracellular vesicles. Mem Inst Oswaldo Cruz. 2026; 121: e250109.
Handling editor: Adeilton Alves Brandão
More body continues after the sidebar noise with clinical outcomes discussed.
REFERENCES
1. Tay MZ. The trinity of COVID-19. 2020.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertStringContainsString('Extracellular vesicles isolated from the plasma', $resultado['titulo']);
        $this->assertSame('10.1590/0074-02760250109', $resultado['doi']);
        $this->assertStringStartsWith('BACKGROUND', $resultado['resumo']);
        $this->assertStringContainsString('MAIN CONCLUSIONS', $resultado['resumo']);
        $this->assertContains('extracellular vesicles', $resultado['palavras_chave']);
        $this->assertStringStartsWith('Since 2003, coronaviruses', $resultado['marcador_inicio_corpo']);
        $this->assertStringNotContainsString('How to cite', $resultado['marcador_inicio_corpo']);
    }

    public function test_extrai_titulo_e_autor_de_editorial_sem_indices_no_topo(): void
    {
        $texto = <<<'TXT'
Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 118: e230001, 2023 1|2online | memorias.ioc.fiocruz.br
EDITORIAL
doi: 10.1590/0074-02760230001
Editorial
Some remarks on peer review and preprints
In 2013 the biomedical research community saw the birth of its first preprint server, the bioRxiv.
The science dissemination through article editing and publishing is grounded on peer review.
Adeilton Alves Brandão | Editor in chief
Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo Cruz, Rio de Janeiro, RJ, Brasil
Corresponding author: adeilton.brandao@fiocruz.br
https://orcid.org/0000-0001-5877-607X
Received 05 June 2023
Accepted 06 June 2023
REFERENCES
1. Baldwin M. Credibility, peer review, and Nature. 2015.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertSame('Some remarks on peer review and preprints', $resultado['titulo']);
        $this->assertSame('10.1590/0074-02760230001', $resultado['doi']);
        $this->assertSame([
            ['nome' => 'Adeilton Alves Brandão', 'marcadores' => null],
        ], $resultado['autores']);
        $this->assertStringStartsWith('In 2013 the biomedical research community', $resultado['marcador_inicio_corpo']);
        $this->assertStringContainsString('adeilton.brandao@fiocruz.br', (string) $resultado['autor_correspondente']);
        $this->assertSame('REFERENCES', $resultado['marcador_inicio_referencias']);
    }

    public function test_extrai_perspective_com_sobrenome_hifenizado_e_particula(): void
    {
        $texto = <<<'TXT'
Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 118: e220197, 2023 1|10online | memorias.ioc.fiocruz.br
PERSPECTIVE
Impact of gut-peripheral nervous system axis on the development
of diabetic neuropathy
Thalita Mázala-de-Oliveira
1
, Yago Amigo Pinho Jannini de Sá
2
, Vinicius de Frias Carvalho
1,3
/
+
1
Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo cruz, Rio de Janeiro, RJ, Brasil
2
Cedars-Sinai Medical Center, Medicine Department, Los Angeles, CA, United States of America
3
Instituto Nacional de Ciência e Tecnologia em Neuroimunomodulação, Rio de Janeiro, RJ, Brasil
Diabetes is a chronic metabolic disease caused by a reduction in the production and/or action of insulin.
Key words: diabetes - dysbiosis - gut microbiota - inflammation - neuropathy
Diabetes is a chronic metabolic disease characterized by hyperglycemia due to a reduction in insulin.
doi: 10.1590/0074-02760220197
+ Corresponding author: vfrias@ioc.fiocruz.br
Accepted 21 November 2022
REFERENCES
1. Autor A. Titulo. 2018.
TXT;

        $resultado = (new HeuristicaMetadadosPdfMemorias)->completar($texto, []);

        $this->assertSame(
            'Impact of gut-peripheral nervous system axis on the development of diabetic neuropathy',
            $resultado['titulo'],
        );
        $this->assertSame('10.1590/0074-02760220197', $resultado['doi']);
        $this->assertSame('Thalita Mázala-de-Oliveira', $resultado['autores'][0]['nome'] ?? null);
        $this->assertSame('1', $resultado['autores'][0]['marcadores'] ?? null);
        $this->assertCount(3, $resultado['autores']);
        $this->assertStringNotContainsString('Thalita', $resultado['titulo']);
    }
}
