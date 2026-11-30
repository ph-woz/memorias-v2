<?php

namespace Tests\Unit;

use App\Support\Artigos\MontarHtmlTabelaDeTextoPdf;
use PHPUnit\Framework\TestCase;

class MontarHtmlTabelaDeTextoPdfTest extends TestCase
{
    public function test_nao_trata_cytb_como_genus_nem_and_como_species(): void
    {
        $texto = <<<'TXT'
Genus
Species
Author
Year
Type locality
Distribution
Collection (Type)
Ecotope
DNA sequence
Rhodnius
barretti
Abad-Franch, Palomeque & Monteiro
2013
Puerto Asís (19)
Departament of Putumayo, Colombia
Herman Lent Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Attalea butyracea
and
Oenocarpus bataua
-
colombiensis
Mejia, Galvão & Jurberg
1999
Totarco (20)
Coyaima, Colombia
Herman Lent Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Attalea butyracea
Cytb, 16S, 18S
micki
Zhao, Galvão & Cai
2021
Santa Cruz, Saavedra (22)
Bolivia
Natural History Museum, UK
-
-
TXT;

        $html = (new MontarHtmlTabelaDeTextoPdf)->dePaginas([$texto]);

        $this->assertStringContainsString('tabela-pdf-scroll', $html);
        $this->assertStringNotContainsString('<td><em>Cytb</em></td>', $html);
        $this->assertDoesNotMatchRegularExpression('/<tr[^>]*>\s*<td[^>]*>\s*(?:<em>)?\s*and\s*</i', $html);
        $this->assertMatchesRegularExpression(
            '/<em>Rhodnius<\/em><\/td><td><em>colombiensis<\/em>/i',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/<em>Rhodnius<\/em><\/td><td><em>micki<\/em>/i',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/colombiensis<\/em><\/td><td>[^<]*Mejia[^<]*<\/td><td>1999<\/td>.*?Cytb, 16S, 18S/is',
            $html,
        );
        $this->assertStringContainsString('Attalea butyracea and Oenocarpus bataua', $html);
    }

    public function test_corrige_letras_espacadas_em_type_locality(): void
    {
        $texto = <<<'TXT'
Genus
Species
Author
Year
Type locality
Distribution
Collection (Type)
Ecotope
DNA sequence
Panstrongylus
lignarius
Walker
2013
Jacu nd á (1)
Pará, Brazil
Herman Lent Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Dwellings
-
Triatoma
dimidiata
Latreille
2011
Tole d o (3)
Belize
Herman Lent Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Near a cave
Cytb
TXT;

        $html = (new MontarHtmlTabelaDeTextoPdf)->dePaginas([$texto]);

        $this->assertStringContainsString('<td>Jacundá (1)</td>', $html);
        $this->assertStringContainsString('<td>Toledo (3)</td>', $html);
        $this->assertStringNotContainsString('Jacu nd', $html);
        $this->assertStringNotContainsString('Tole d', $html);
        $this->assertStringContainsString('Near a cave', $html);
    }

    public function test_aceita_anos_do_seculo_xix(): void
    {
        $texto = <<<'TXT'
Genus
Species
Author
Year
Type locality
Distribution
Collection (Type)
Ecotope
DNA sequence
Triatoma
dimidiata
Latreille
1811
Toledo (3)
Belize
Herman Lent Collection
Near a cave
Cytb
TXT;

        $html = (new MontarHtmlTabelaDeTextoPdf)->dePaginas([$texto]);

        $this->assertStringContainsString('<td>1811</td>', $html);
        $this->assertStringContainsString('<td>Toledo (3)</td>', $html);
    }

    public function test_preserva_ecotope_hifen_e_dna_multilinha_nas_ultimas_colunas(): void
    {
        $texto = <<<'TXT'
Genus
Species
Author
Year
Type locality
Distribution
Collection (Type)
Ecotope
DNA sequence
Triatoma
brailovskyi
Martínez, Carcavallo & Pelaez
1984
Colima (31)
Jalisco, Mexico
Rodolfo Carcavallo Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
-
Cytb, ITS-2
carcavalloi
Jurberg, Rocha & Lent
1998
Santana do Livramento (33)
Rio Grande do Sul, Brazil
Herman Lent Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Under rocks
Cytb, COI, COII,
16S, 18S
juazeirensis
Costa & Felix
2007
Juazeiro (39)
Bahia, Brazil
Instituto Oswaldo Cruz Entomological Collection, Rio de Janeiro, Brazil
-
Cytb, ITS-1 ITS-2
rosai
Alevi
et al.
2020
San Miguel (45)
Corrientes, Argentina
Dr. Jose Maria Soares Barata Triatominae Collection (CTJMSB) of the São Paulo State University
Fallen trunks, tree holes, bromeliads, palm trees, in
opossum holes and in dry cacti,
and domiciliary ecotopes
Cytb
vandae
Carcavallo, Jurberg, Rocha, Galvão, Noireau & Lent
2002
Itiquira (47)
Mato Grosso, Brazil
Rodolfo Carcavallo Collection, Instituto Oswaldo Cruz, Rio de Janeiro, Brazil
Stone walls
Cytb, COI, COII, 16S, 18S, 28S
TXT;

        $html = (new MontarHtmlTabelaDeTextoPdf)->dePaginas([$texto]);

        $this->assertMatchesRegularExpression(
            '/brailovskyi<\/em><\/td><td>[^<]*Martínez[^<]*<\/td><td>1984<\/td>.*?Brazil<\/td><td>-<\/td><td>Cytb, ITS-2<\/td>/is',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/carcavalloi<\/em>.*?Under rocks<\/td><td>Cytb, COI, COII, 16S, 18S<\/td>/is',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/juazeirensis<\/em>.*?Brazil<\/td><td>-<\/td><td>Cytb, ITS-1, ITS-2<\/td>/is',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/rosai<\/em>.*?Fallen trunks, tree holes, bromeliads, palm trees, in opossum holes and in dry cacti, and domiciliary ecotopes<\/td><td>Cytb<\/td>/is',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/vandae<\/em>.*?Stone walls<\/td><td>Cytb, COI, COII, 16S, 18S, 28S<\/td>/is',
            $html,
        );
        $this->assertStringNotContainsString('> - Cytb', $html);
        $this->assertStringNotContainsString('Brazil - Cytb', $html);
    }
}
