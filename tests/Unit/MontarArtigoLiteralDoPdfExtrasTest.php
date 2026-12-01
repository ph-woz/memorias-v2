<?php

namespace Tests\Unit;

use App\Support\Artigos\MontarArtigoLiteralDoPdf;
use PHPUnit\Framework\TestCase;

class MontarArtigoLiteralDoPdfExtrasTest extends TestCase
{
    public function test_desifeniza_corpo_e_nao_parte_referencia_por_ano_entre_parenteses(): void
    {
        $texto = "Titulo Exato Do Artigo\nAna Souza\n"
            ."Accepted 04 May 2021\n"
            ."Despite the great achievements in controlling Cha-\ngas disease, also known as American Trypanosomiasis.\n"
            .'More body text about vectors and monitoring strategies.'
            .str_repeat(' Continuacao fiel do texto.', 20)
            ."\nREFERENCES\n"
            ."1. Lent H, Wygodzinsky P. Revision of the Triatominae. Bull Am Museum Nat Hist. 1979; 163(3): 123-520.\n"
            ."2. Autor B. Species description of N. flavida (Neiva,\n"
            ."1944) and N. flavida (Neiva, 1911). J Vector Ecol. 2018; 43(1): 148-57.\n"
            .'3. Weeks ENI et al. Community-based sampling. 2014.';

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo',
            'resumo' => '',
            'autores' => ['Ana Souza'],
            'marcador_inicio_corpo' => 'Despite the great achievements in controlling',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $this->assertStringContainsString('controlling Chagas disease', $resultado['conteudo_html']);
        $this->assertStringNotContainsString('Cha- gas', $resultado['conteudo_html']);
        $this->assertCount(3, $resultado['referencias']);
        $this->assertStringContainsString('1944) and N. flavida', $resultado['referencias'][1]);
        $this->assertStringStartsWith('Weeks', $resultado['referencias'][2]);
    }

    public function test_funde_fragmento_da_coluna_entre_key_words_e_accepted(): void
    {
        $texto = "Titulo Exato Do Artigo\nAna Souza\n"
            ."Abstract: Resumo literal do artigo para fidelidade completa ao original.\n"
            ."Key words: American Trypanosomiasis - vectors - Triatominae\n"
            .'Uruguay, various provinces in Argentina, and several regions in Paraguay. (8) '
            .'More recently the elimination of R. prolixus was recorded in Central America.'
            .str_repeat(' Continuacao do fragmento editorial.', 12)
            ."\ndoi: 10.1590/0 074 - 02760210 015\n"
            ."Financial support: CNPq.\n"
            ."Accepted 04 May 2021\n"
            .'Despite the great achievements in controlling Chagas disease, also known as American Trypanosomiasis. '
            .'The most remarkable achievement was the elimination of T. infestans populations in Brazil, Chile,'."\n"
            ."Jane Costa et al. 2|10\n"
            .'in the last years. Monitoring continues with native vectors.'
            .str_repeat(' Continuacao fiel do texto.', 20)
            ."\nTarget species\n"
            .'As previously mentioned the overview continues with vectors.'
            .str_repeat(' Continuacao fiel do texto.', 10)
            ."\nREFERENCES\n1. Lent H. Revision. 1979.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo',
            'doi' => '10.1590/0074-02760210015',
            'resumo' => 'Resumo literal do artigo para fidelidade completa ao original.',
            'autores' => ['Ana Souza'],
            'marcador_inicio_corpo' => 'Uruguay, various provinces in Argentina',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $textoCorpo = strip_tags($resultado['conteudo_html']);
        $this->assertStringStartsWith('Despite the great achievements', ltrim($textoCorpo));
        $this->assertStringContainsString('Brazil, Chile, Uruguay, various provinces', $textoCorpo);
        $this->assertStringContainsString('in the last years', $textoCorpo);
        $this->assertStringNotContainsString('074 - 02760210', $textoCorpo);
        $this->assertStringContainsString('Target species', $textoCorpo);
    }

    public function test_funde_coluna_direita_apos_corte_evolutionary_process(): void
    {
        $texto = "A short history of innate immunity\nYuri Chaves Martins\n"
            ."Abstract: Innate immunity is essential for survival of living organisms in nature.\n"
            ."Key words: immune response - inflammation - innate immunity - history - modern immunology\n"
            .'process, much earlier than the materialization of adaptive immunity around 450 million years ago in organisms resembling primitive jawed fishes.(2) '
            .'In fact, since classically innate immunity had no specificity and memory, it was considered totally independent.'
            .str_repeat(' Continuacao da coluna direita sobre vertebrados e patogenos.', 10)
            ." Accordingly, innate immunity can be subdivided into two main fields: (a) sensing; (b) effector. Each field can be further divided\n"
            ."doi: 10.1590/0074-02760230023\n"
            ."Financial support: CNPq.\n"
            ."+ Corresponding author: ychavesmartins@slu.edu\n"
            ."Received 07 February 2023\n"
            ."Accepted 03 April 2023\n"
            ."Innate immunity is one of the two major branches of modern immunology. Innate immune mechanisms are essential to secure cellular integrity.\n"
            .str_repeat(' Continuacao da coluna esquerda sobre defesa inata e homeostase.', 12)
            ." Therefore, innate immune systems appeared around 1 billion years ago in the evolutionary\n"
            ."Yuri Chaves Martins et al. 2|11\n"
            ."into physical or anatomic barriers, cellular and humoral components. Studies on both fields evolved in parallel.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre historia da imunidade inata.', 12)
            ."\nEarly years\n"
            ."Innate immunity has a strong focus on the big picture and big ideas that advanced the field.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre historia da imunidade inata.', 8)
            ."\nREFERENCES\n1. Autor A. Titulo. 2018.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'A short history of innate immunity',
            'doi' => '10.1590/0074-02760230023',
            'resumo' => 'Innate immunity is essential for survival of living organisms in nature.',
            'autores' => [['nome' => 'Yuri Chaves Martins', 'marcadores' => '1']],
            'palavras_chave' => ['immune response', 'inflammation', 'innate immunity'],
            'marcador_inicio_corpo' => 'Innate immunity is one of the two major branches',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $plano = html_entity_decode(strip_tags((string) $resultado['conteudo_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plano = trim(preg_replace('/\s+/u', ' ', $plano) ?? $plano);

        $this->assertStringContainsString('1 billion years ago in the evolutionary process, much earlier', $plano);
        $this->assertStringContainsString('450 million years ago', $plano);
        $this->assertStringContainsString('further divided into physical or anatomic barriers', $plano);
        $this->assertStringNotContainsString('evolutionary into physical', $plano);
        $this->assertStringContainsString('Early years', $plano);
    }

    public function test_ignora_marcador_da_ia_no_meio_do_artigo_quando_ha_accepted(): void
    {
        $texto = "Titulo Exato Do Artigo\nAna Souza\n"
            ."Chagas disease persists as one of the most important abstract sentences.\n"
            ."Accepted 04 May 2021\n"
            ."Despite the great achievements in controlling Chagas disease.\n"
            .'Target species'."\n"
            .'As previously mentioned the overview continues with vectors.'
            .str_repeat(' Continuacao fiel do texto.', 20)
            ."\nTriatomines have been known since the 18th century with more detail."
            .str_repeat(' Continuacao fiel do texto.', 10)
            ."\nREFERENCES\n1. Lent H. Revision. 1979.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo',
            'resumo' => 'Chagas disease persists as one of the most important abstract sentences.',
            'autores' => ['Ana Souza'],
            'marcador_inicio_corpo' => 'Triatomines have been known since the 18th century',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $textoCorpo = strip_tags($resultado['conteudo_html']);
        $this->assertStringStartsWith('Despite the great achievements', ltrim($textoCorpo));
        $this->assertStringNotContainsString('Chagas disease persists as one of the most important abstract', $textoCorpo);
        $this->assertStringContainsString('Target species', $textoCorpo);
        $this->assertStringContainsString('Triatomines have been known', $textoCorpo);
    }

    public function test_costura_hyperproteinorrachia_cortada_pela_table(): void
    {
        $texto = "Titulo Exato Dengue CSF\nMichele de Souza Bastos\n"
            ."BACKGROUND Amazon forest abstract text for fidelity validation against source document.\n"
            ."OBJECTIVE To evaluate CSF investigation in patients with dengue carefully.\n"
            ."METHODS CSF samples of patients were analysed carefully in the laboratory.\n"
            ."FINDINGS DENV infection was detected in several cerebrospinal fluid samples here.\n"
            ."CONCLUSIONS CSF examination is an important diagnostic support tool here.\n"
            ."Key words: flavivirus - cerebrospinal fluid - dengue virus\n"
            ."doi: 10.1590/0074-02760180450\n"
            ."Accepted 21 November 2018\n"
            .'Dengue virus (DENV) is a sense stranded RNA virus belonging to genus Flavivirus family.'
            .str_repeat(' Continuacao fiel do texto do autor sobre dengue e liquor.', 8)
            ."\nNineteen patients (67.8%) had hyperproteinorrachia (>\n"
            ."Mem Inst Oswaldo Cruz, Rio de Janeiro, Vol. 114, 2019 3|7\n"
            ."TABLE\nIndividual clinical and laboratory features of the 28 patients with dengue virus (DENV) infection in central nervous system (CNS)\n"
            ."Nº Age/ Sex Diagnosis\nWBC: white blood cells; Mycobacterium tuberculosis . “n.a.” = not available.\n"
            ."Michele de Souza Bastos et al. 4|7\n"
            ."45 mg/dL), which was very pronounced in nine patients (47.4%, 9/19) and was in range of 100-500 mg/dL.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre dengue e liquor.', 10)
            ."\nREFERENCES\n1. Autor A. Titulo. 2018.\n2. Autor B. Outro. 2019.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Dengue CSF',
            'doi' => '10.1590/0074-02760180450',
            'resumo' => 'BACKGROUND Amazon forest abstract text for fidelity validation against source document. OBJECTIVE To evaluate CSF investigation in patients with dengue carefully. METHODS CSF samples of patients were analysed carefully in the laboratory. FINDINGS DENV infection was detected in several cerebrospinal fluid samples here. CONCLUSIONS CSF examination is an important diagnostic support tool here.',
            'autores' => [['nome' => 'Michele de Souza Bastos', 'marcadores' => '1']],
            'palavras_chave' => ['flavivirus', 'cerebrospinal fluid', 'dengue virus'],
            'marcador_inicio_corpo' => 'Dengue virus (DENV) is a sense stranded RNA virus',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $plano = html_entity_decode(strip_tags((string) $resultado['conteudo_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plano = trim(preg_replace('/\s+/u', ' ', $plano) ?? $plano);

        $this->assertStringContainsString(
            'Nineteen patients (67.8%) had hyperproteinorrachia (> 45 mg/dL), which was very pronounced in nine patients (47.4%, 9/19)',
            $plano,
        );
        $this->assertStringNotContainsString('<p>45 mg/dL)', (string) $resultado['conteudo_html']);
        $this->assertStringNotContainsString('et al. 4|7', $plano);
    }

    public function test_remove_cabecalho_de_pagina_com_particula_e_promove_subjects(): void
    {
        $texto = "Titulo Exato Dengue CSF\nMichele de Souza Bastos\n"
            ."BACKGROUND Amazon forest abstract text for fidelity validation against source document.\n"
            ."OBJECTIVE To evaluate CSF investigation in patients with dengue carefully.\n"
            ."METHODS CSF samples of patients were analysed carefully in the laboratory.\n"
            ."FINDINGS DENV infection was detected in several cerebrospinal fluid samples here.\n"
            ."CONCLUSIONS CSF examination is an important diagnostic support tool here.\n"
            ."Key words: flavivirus - cerebrospinal fluid - dengue virus\n"
            ."doi: 10.1590/0074-02760180450\n"
            ."Accepted 21 November 2018\n"
            .'Dengue virus (DENV) is a sense stranded RNA virus belonging to genus Flavivirus family.'
            .str_repeat(' Continuacao fiel do texto do autor sobre dengue e liquor.', 12)
            ."\nMichele de Souza Bastos et al. 2|7\n"
            ."SUBJECTS AND METHODS\n"
            ."Study design, population and period - A retrospective study was conducted at the Tropical Medicine Foundation.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre dengue e liquor.', 10)
            ."\nREFERENCES\n1. Autor A. Titulo. 2018.\n2. Autor B. Outro. 2019.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Dengue CSF',
            'doi' => '10.1590/0074-02760180450',
            'resumo' => 'BACKGROUND Amazon forest abstract text for fidelity validation against source document. OBJECTIVE To evaluate CSF investigation in patients with dengue carefully. METHODS CSF samples of patients were analysed carefully in the laboratory. FINDINGS DENV infection was detected in several cerebrospinal fluid samples here. CONCLUSIONS CSF examination is an important diagnostic support tool here.',
            'autores' => [['nome' => 'Michele de Souza Bastos', 'marcadores' => '1']],
            'palavras_chave' => ['flavivirus', 'cerebrospinal fluid', 'dengue virus'],
            'marcador_inicio_corpo' => 'Dengue virus (DENV) is a sense stranded RNA virus',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $html = (string) $resultado['conteudo_html'];
        $plano = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('et al. 2|7', $plano);
        $this->assertStringNotContainsString('Michele de SUBJECTS', $plano);
        $this->assertStringContainsString('<h2><strong>SUBJECTS AND METHODS</strong></h2>', $html);
        $this->assertStringContainsString('Study design, population and period', $plano);
    }

    public function test_remove_cabecalho_com_sobrenome_hifenizado_e_particula(): void
    {
        $texto = "Impact of gut-peripheral nervous system axis\n"
            ."Thalita Mázala-de-Oliveira\n"
            ."doi: 10.1590/0074-02760220197\n"
            ."Pathogenesis of diabetic neuropathy In diabetic patients, the development of neuropathy is multifactorial.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre neuropatia diabetica e microbiota.', 12)
            ."\nThalita M?zala-de-Oliveira et al. 2|10\n"
            ."Gut microbiota dysbiosis in diabetes is associated with systemic inflammation.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre neuropatia diabetica e microbiota.', 10)
            ."\nREFERENCES\n1. Autor A. Titulo. 2018.\n2. Autor B. Outro. 2019.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Impact of gut-peripheral nervous system axis',
            'doi' => '10.1590/0074-02760220197',
            'autores' => [['nome' => 'Thalita Mázala-de-Oliveira', 'marcadores' => '1']],
            'marcador_inicio_corpo' => 'Pathogenesis of diabetic neuropathy In diabetic patients',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $plano = html_entity_decode(strip_tags((string) $resultado['conteudo_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('et al. 2|10', $plano);
        $this->assertStringNotContainsString('M?zala-de-Oliveira et al.', $plano);
        $this->assertStringContainsString('Gut microbiota dysbiosis in diabetes', $plano);
    }

    public function test_remove_cabecalho_editorial_sem_et_al_colado_na_prosa(): void
    {
        $texto = "Some remarks on peer review and preprints\n"
            ."Adeilton Alves Brandão\n"
            ."doi: 10.1590/0074-02760230001\n"
            ."In 2013 the biomedical research community saw the birth of its first preprint server, the bioRxiv.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre peer review e preprints.', 14)
            ." journals have lost the monopolistic function of first hand disseminator of scientific evidence.\n"
            ."Adeilton Alves Brand?o 2|2\n"
            ."Action (b) is obvious from the open science perspective: readers should know who has evaluated that manuscript.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre peer review e preprints.', 10)
            ."\nAdeilton Alves Brandão | Editor in chief\n"
            ."Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo Cruz, Rio de Janeiro, RJ, Brasil\n"
            ."Corresponding author: adeilton.brandao@fiocruz.br\n"
            ."https://orcid.org/0000-0001-5877-607X\n"
            ."Received 05 June 2023\n"
            ."Accepted 06 June 2023\n"
            ."REFERENCES\n1. Baldwin M. Credibility. 2015.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Some remarks on peer review and preprints',
            'doi' => '10.1590/0074-02760230001',
            'autores' => [['nome' => 'Adeilton Alves Brandão', 'marcadores' => null]],
            'marcador_inicio_corpo' => 'In 2013 the biomedical research community saw the birth',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $plano = html_entity_decode(strip_tags((string) $resultado['conteudo_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('2|2', $plano);
        $this->assertStringNotContainsString('Brand?o 2|2', $plano);
        $this->assertStringNotContainsString('Editor in chief', $plano);
        $this->assertStringNotContainsString('Corresponding author:', $plano);
        $this->assertStringNotContainsString('orcid.org/0000-0001-5877-607X', $plano);
        $this->assertStringNotContainsString('Fundação Oswaldo Cruz-Fiocruz, Instituto Oswaldo Cruz', $plano);
        $this->assertStringContainsString('Action (b) is obvious from the open science perspective', $plano);
        $this->assertStringContainsString('monopolistic function of first hand disseminator', $plano);
    }

    public function test_respeita_paragrafos_com_sidebar_no_meio_da_coluna(): void
    {
        $texto = "Titulo Exato Dengue CSF\nMichele de Souza Bastos\n"
            ."BACKGROUND Amazon forest abstract text for fidelity validation against source.\n"
            ."OBJECTIVE To evaluate CSF investigation in patients with dengue.\n"
            ."METHODS CSF samples of patients were analysed carefully in the lab.\n"
            ."FINDINGS DENV infection was detected in several cerebrospinal fluid samples.\n"
            ."CONCLUSIONS CSF examination is an important diagnostic support tool here.\n"
            ."Key words: flavivirus - cerebrospinal fluid - dengue virus\n"
            ."Dengue virus (DENV) is a sense stranded RNA virus, belonging to genus Flavivirus.\n"
            ."Half of the world’s population is at risk of dengue infection.\n"
            ."(1)\n"
            ."Amazonia is the largest tropical forest of the world and majority of it is located in Amazonas state, Brazil.\n"
            ."(2)\n"
            .' Manaus is the largest city in the state. The population has suffered due to several dengue outbreaks with the introduction of DENV-1 in 1998, fol'
            ."doi: 10.1590/0074-02760180450\n"
            ."Financial support: MCTI/CNPQ/Universal 14/2014, FAPEAM Universal Amazonas 021/2012.\n"
            ."+ Corresponding author: michele@fmt.am.gov.br\n"
            ."Received 24 September 2018\n"
            ."Accepted 21 November 2018\n"
            ."lowed by DENV-2 in 2001, DENV-3 in 2002, and DENV-4 in 2008.\n"
            ."(3)\n"
            ." Since then, severe cases of infection, mostly in children have increased with every outbreak.\n"
            ."(4)\n"
            ." A new outbreak with simultaneous circulation of the four dengue serotypes started in Manaus in 2011 resulting in increased morbidity and mortality.\n"
            ."(5)\n"
            ."Dengue infection is often oligosymptomatic, but may also lead to a wide range of clinical manifestations including warning signs.\n"
            ."The use of virological tests in combination with cerebrospinal fluid analysis may improve the sensitivity and specificity for neurological diagnosis.\n"
            ."In this study, we have evaluated the frequency of dengue infection in CSF samples of patients from a Brazilian population.\n"
            .str_repeat(' Continuacao fiel do texto do autor sobre dengue e liquor.', 15)
            ."\nREFERENCES\n1. Autor A. Titulo. 2018.\n2. Autor B. Outro. 2019.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Dengue CSF',
            'doi' => '10.1590/0074-02760180450',
            'resumo' => 'BACKGROUND Amazon forest abstract text for fidelity validation against source. OBJECTIVE To evaluate CSF investigation in patients with dengue. METHODS CSF samples of patients were analysed carefully in the lab. FINDINGS DENV infection was detected in several cerebrospinal fluid samples. CONCLUSIONS CSF examination is an important diagnostic support tool here.',
            'autores' => [['nome' => 'Michele de Souza Bastos', 'marcadores' => '1']],
            'palavras_chave' => ['flavivirus', 'cerebrospinal fluid', 'dengue virus'],
            'marcador_inicio_corpo' => 'Dengue virus (DENV) is a sense stranded RNA virus',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $html = (string) $resultado['conteudo_html'];
        $textoCorpo = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringStartsWith('Dengue virus (DENV) is a sense stranded RNA virus', ltrim($textoCorpo));
        $this->assertDoesNotMatchRegularExpression('/(?<!fol)lowed by DENV-2/u', $textoCorpo);
        $this->assertStringContainsString('followed by DENV-2', $textoCorpo);
        $this->assertStringNotContainsString('Financial support', $textoCorpo);
        $this->assertGreaterThanOrEqual(3, substr_count($html, '<p>'));
        $this->assertStringContainsString('</p><p>', $html);
        $this->assertMatchesRegularExpression('/infection\.\(1\)\s*<\/p><p>Amazonia is the largest/u', $html);
        $this->assertMatchesRegularExpression('/mortality\.\(5\)\s*<\/p><p>Dengue infection is often/u', $html);
    }

    public function test_corpo_comeca_apos_key_words_quando_accepted_precede_how_to_cite(): void
    {
        $texto = "Titulo Exato Do Artigo Moderno\nAna Souza\n"
            ."BACKGROUND Extracellular vesicles are involved in pathogenesis of infection.\n"
            ."OBJECTIVES We analysed concentration and size in plasma samples.\n"
            ."METHODS Plasma samples from patients were analysed carefully.\n"
            ."FINDINGS NTA showed an increased concentration of microparticles.\n"
            ."MAIN CONCLUSIONS Our findings suggest that EVs harboured viral components.\n"
            ."Key words: extracellular vesicles - SARS-CoV-2 - COVID-19\n"
            ."Since 2003, coronaviruses have been the cause of serious and fatal diseases.\n"
            .'Continuacao editorial sobre patogenese e desfechos clinicos.'
            .str_repeat(' Continuacao fiel do texto.', 25)
            ."\ndoi: 10.1590/0074-02760250109\n"
            ."Financial support: FAPESP.\n"
            ."+ Corresponding authors: ana@example.com\n"
            ."Received 29 April 2025\n"
            ."Accepted 26 September 2025\n"
            ."How to cite: Souza A. Extracellular vesicles. Mem Inst Oswaldo Cruz. 2026.\n"
            ."Handling editor: Adeilton Alves Brandão\n"
            .'More body text after sidebar remains part of the article discussion.'
            .str_repeat(' Continuacao fiel do texto.', 10)
            ."\nREFERENCES\n1. Tay MZ. The trinity of COVID-19. 2020.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo Moderno',
            'doi' => '10.1590/0074-02760250109',
            'resumo' => 'BACKGROUND Extracellular vesicles are involved in pathogenesis of infection. OBJECTIVES We analysed concentration and size in plasma samples. METHODS Plasma samples from patients were analysed carefully. FINDINGS NTA showed an increased concentration of microparticles. MAIN CONCLUSIONS Our findings suggest that EVs harboured viral components.',
            'autores' => ['Ana Souza'],
            'marcador_inicio_corpo' => 'Since 2003, coronaviruses have been the cause',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $textoCorpo = strip_tags($resultado['conteudo_html']);
        $this->assertStringStartsWith('Since 2003, coronaviruses', ltrim($textoCorpo));
        $this->assertStringNotContainsString('How to cite', $textoCorpo);
        $this->assertStringNotContainsString('Handling editor', $textoCorpo);
        $this->assertStringNotContainsString('Financial support', $textoCorpo);
        $this->assertStringContainsString('More body text after sidebar', $textoCorpo);
        $this->assertNotEmpty($resultado['referencias']);
    }

    public function test_nao_corta_artigo_em_palavra_references_minuscula(): void
    {
        $texto = "Titulo Exato Do Artigo\nAna Souza\n"
            ."Abstract: Resumo literal do artigo para fidelidade completa ao original.\n"
            .'INTRODUCTION The sequences were aligned with published references from GenBank.'
            .str_repeat(' Continuacao fiel do texto do autor.', 20)
            ."\nIn conclusion, the findings remain relevant for surveillance programs.\n"
            ."ACKNOWLEDGEMENTS\nTo the referees for valuable comments.\n"
            ."AUTHORS' CONTRIBUTION\nJC wrote the manuscript.\n"
            ."REFERENCES\n1. Autor A. Titulo. 2020.\n2. Autor B. Outro. 2021.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo',
            'resumo' => 'Resumo literal do artigo para fidelidade completa ao original.',
            'autores' => ['Ana Souza'],
            'marcador_inicio_corpo' => 'INTRODUCTION The sequences were aligned',
            'marcador_inicio_referencias' => 'references',
        ]);

        $corpo = html_entity_decode(strip_tags($resultado['conteudo_html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString('In conclusion, the findings remain relevant', $corpo);
        $this->assertStringContainsString('ACKNOWLEDGEMENTS', $corpo);
        $this->assertStringContainsString("AUTHORS' CONTRIBUTION", $corpo);
        $this->assertStringNotContainsString('Autor A. Titulo. 2020.', $corpo);
        $this->assertSame('REFERENCES', $resultado['marcador_inicio_referencias']);
        $this->assertSame(['Autor A. Titulo. 2020.', 'Autor B. Outro. 2021.'], $resultado['referencias']);
    }

    public function test_mantem_somente_linhas_de_endereco_literais_e_contiguas(): void
    {
        $texto = "Titulo Exato Do Artigo\nAna Souza\n"
            ."1 Fundação Alpha, Departamento de Virologia, Recife, PE, Brasil\n"
            ."Texto intercalado de coluna sobre autores e DOI 10.1590/0074-02760190000.\n"
            ."3 Universidade Beta, Instituto de Veterinária, Seropédica, RJ, Brasil\n"
            ."Abstract: Resumo literal do artigo para fidelidade completa ao original.\n"
            .'INTRODUCTION corpo do artigo comeca aqui e segue fiel ao texto do autor.'
            .str_repeat(' Continuacao fiel do texto.', 20)
            ."\nREFERENCES\n1. Autor A. Titulo. 2020.";

        $resultado = (new MontarArtigoLiteralDoPdf)->montar($texto, [
            'titulo' => 'Titulo Exato Do Artigo',
            'doi' => '10.1590/0074-02760190000',
            'resumo' => 'Resumo literal do artigo para fidelidade completa ao original.',
            'autores' => ['Ana Souza'],
            'endereco_instituicoes' => "1 Fundação Alpha, Departamento de Virologia, Recife, PE, Brasil\n"
                .'3 Universidade Beta, Instituto de Veterinária, Seropédica, RJ, Brasil',
            'marcador_inicio_corpo' => 'INTRODUCTION corpo do artigo comeca aqui',
            'marcador_inicio_referencias' => 'REFERENCES',
        ]);

        $this->assertSame(
            '1 Fundação Alpha, Departamento de Virologia, Recife, PE, Brasil',
            $resultado['endereco_instituicoes'],
        );
        $this->assertStringContainsString('INTRODUCTION corpo do artigo comeca aqui', $resultado['conteudo_html']);
        $this->assertSame('REFERENCES', $resultado['marcador_inicio_referencias']);
    }
}
