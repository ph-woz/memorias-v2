<?php

namespace Database\Seeders;

use App\Enums\StatusArtigo;
use App\Models\AreaTematica;
use App\Models\Artigo;
use App\Models\Categoria;
use App\Models\Etiqueta;
use App\Models\PalavraChave;
use App\Models\TipoArtigo;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ArtigoSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = User::query()->get();
        $categorias = Categoria::query()->get(['id', 'parent_id', 'slug']);
        $raizes = $categorias->whereNull('parent_id')->values();
        $filhosPorPai = $categorias->whereNotNull('parent_id')->groupBy('parent_id');
        $tiposArtigo = TipoArtigo::query()->ativos()->orderBy('nome')->get(['id', 'nome']);
        $palavrasChave = PalavraChave::query()->limit(500)->get(['id']);
        $etiquetas = Etiqueta::query()->get(['id']);
        $areasTematicas = AreaTematica::query()->get(['id']);

        if ($usuarios->isEmpty()) {
            return;
        }

        $titulos = [
            'Dietary Vitamin B6 deficiency affects Leishmania amazonensis infection via increase of CTLA-4 expression',
            'Chagas disease from the perspective of evolutionary medicine: foundations for information, education and health promotion strategies',
            'Selenium supplementation in chronic Chagas cardiomyopathy: translational evidence for a cardioprotective strategy',
            'Chagas express: evaluating a social technology for Chagas disease awareness',
            'Synthetic pheromone enhances the detection of Lutzomyia longipalpis, the sand fly vector of visceral leishmaniasis',
            'Genome highlights of Trypanosoma cruzi isolates from distinct Brazilian biomes',
            'Short communication: rapid diagnostics for visceral leishmaniasis in urban settings',
            'Perspectives on antimicrobial resistance in tropical infectious diseases',
            'Review: medical entomology approaches for sand fly surveillance',
            'Technical notes on molecular barcoding of triatomine vectors',
            'Letter to the editor: open science and scientific publishing metrics',
            'Opinion: vaccines and public health priorities in neglected tropical diseases',
            'Natural Product: bioactive compounds against Trypanosoma cruzi',
            'Editorial: 125 years of contributions to public health',
            'Foreword: celebrating scientific publishing at Memórias',
            'Readers\' opinion on chemotherapy strategies for Chagas disease',
            'Erratum: correction to dengue diagnostics protocol',
            'Full paper: ecology and evolution of mosquito-borne viruses',
            'Research Articles: immunology of cutaneous leishmaniasis',
            'Research Articles: tuberculosis biomarkers in endemic regions',
            'Perspectives: genomics for outbreak preparedness',
            'Review: pathology of schistosomiasis mansoni',
            'Short communication: zika virus surveillance update',
            'Technical notes: proteomics workflows for parasitology',
            'Opinion: disease control and community engagement',
            'Natural Product screening against Plasmodium falciparum',
            'Genome announcements and highlights: Leishmania infantum draft',
            'Letter to the editor: taxonomy of Cryptococcus species complex',
            'Research Articles: epidemiology of leptospirosis in Brazil',
            'Research Articles: vectors of Chagas disease in the Amazon',
            'Perspectives: therapy pipelines for neglected tropical diseases',
            'Review: medical malacology and schistosome transmission',
            'Short communication: hepatitis diagnostics in remote clinics',
            'Technical notes: methodology for field entomology trapping',
            'Editorial Review: science publishing metrics and open access',
        ];

        $fotos = [
            'https://images.unsplash.com/photo-1579154204601-01588f351e67?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1582719471384-894fbb16e074?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1532187863486-abf9dbad1b69?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1576091160399-112ba8d25d1d?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1581093588401-fbb62a02f120?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1576086213369-97a306d36557?auto=format&fit=crop&w=1200&q=80',
        ];

        foreach ($titulos as $index => $titulo) {
            $slug = Str::slug($titulo);
            $cadastrante = $usuarios[$index % $usuarios->count()];
            $publicado = $index % 4 !== 0;
            $tipoArtigo = $tiposArtigo->isNotEmpty()
                ? $tiposArtigo[$index % $tiposArtigo->count()]
                : null;

            $artigo = Artigo::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'cadastrante_id' => $cadastrante->id,
                    'tipo_artigo_id' => $tipoArtigo?->id,
                    'titulo' => $titulo,
                    'foto' => $fotos[$index % count($fotos)],
                    'resumo' => fake('en_US')->sentence(18),
                    'conteudo' => collect(range(1, fake()->numberBetween(3, 6)))
                        ->map(fn () => '<p>'.fake('en_US')->paragraph(5).'</p>')
                        ->implode(''),
                    'status' => $publicado ? StatusArtigo::Publicado : StatusArtigo::Rascunho,
                    'publicado_em' => $publicado ? now()->subDays(fake()->numberBetween(1, 120)) : null,
                    'artigos_aceitos' => $index % 5 === 0,
                ],
            );

            if ($artigo->wasRecentlyCreated || $artigo->autores()->count() === 0) {
                $nomesAutores = collect([$cadastrante->nome])
                    ->merge(
                        collect(range(1, fake()->numberBetween(0, 2)))
                            ->map(fn () => fake('en_US')->name()),
                    )
                    ->unique()
                    ->values();

                $artigo->sincronizarAutores($nomesAutores->all());
            }

            if ($raizes->isNotEmpty()) {
                $raiz = $raizes[$index % $raizes->count()];
                $ids = [$raiz->id];
                $filhos = $filhosPorPai->get($raiz->id, collect());

                if ($filhos->isNotEmpty()) {
                    $ids[] = $filhos[$index % $filhos->count()]->id;

                    if ($filhos->count() > 1 && $index % 3 === 0) {
                        $ids[] = $filhos[($index + 1) % $filhos->count()]->id;
                    }
                }

                $artigo->categorias()->sync(array_values(array_unique($ids)));
            }

            if ($palavrasChave->isNotEmpty()) {
                $artigo->palavrasChave()->sync(
                    $palavrasChave->random(min($palavrasChave->count(), fake()->numberBetween(2, 5)))->pluck('id')->all()
                );
            }

            if ($etiquetas->isNotEmpty()) {
                $artigo->etiquetas()->sync(
                    $etiquetas->random(min($etiquetas->count(), fake()->numberBetween(1, 3)))->pluck('id')->all()
                );
            }

            if ($areasTematicas->isNotEmpty()) {
                $artigo->areasTematicas()->sync(
                    $areasTematicas->random(min($areasTematicas->count(), fake()->numberBetween(1, 3)))->pluck('id')->all()
                );
            }
        }
    }
}
