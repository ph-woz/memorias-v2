<?php

namespace App\Http\Requests\Artigos;

use App\Enums\StatusArtigo;
use App\Http\Requests\Artigos\Concerns\NormalizaDadosArtigo;
use App\Http\Requests\Artigos\Concerns\ValidaDocumentosArtigo;
use App\Models\Artigo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateArtigoRequest extends FormRequest
{
    use NormalizaDadosArtigo;
    use ValidaDocumentosArtigo;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('artigo')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Artigo $artigo */
        $artigo = $this->route('artigo');

        return [
            'titulo' => ['required', 'string', 'max:50000'],
            'referencia_interna' => ['nullable', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('artigos', 'slug')->ignore($artigo->id),
            ],
            'doi' => ['nullable', 'string', 'max:255'],
            'tipo_artigo_id' => [
                'nullable',
                'integer',
                Rule::exists('tipos_artigos', 'id')->where(function ($query) use ($artigo): void {
                    $query->whereNull('deleted_at')
                        ->where(function ($tipos) use ($artigo): void {
                            $tipos->where('ativo', true);

                            if ($artigo->tipo_artigo_id !== null) {
                                $tipos->orWhere('id', $artigo->tipo_artigo_id);
                            }
                        });
                }),
            ],
            'resumo' => ['nullable', 'string', 'max:50000'],
            'conteudo' => ['required', 'string'],
            'endereco_instituicoes' => ['nullable', 'string', 'max:50000'],
            'autor_correspondente' => ['nullable', 'string', 'max:50000'],
            'status' => ['required', Rule::enum(StatusArtigo::class)],
            'artigos_aceitos' => ['required', 'boolean'],
            'categorias' => ['nullable', 'array'],
            'categorias.*' => ['integer', 'exists:categorias,id'],
            'autores_html' => ['required', 'string', 'max:50000'],
            'palavras_chave' => ['nullable', 'array'],
            'palavras_chave.*' => ['required', 'string', 'max:255'],
            'areas_tematicas' => ['nullable', 'array'],
            'areas_tematicas.*' => ['required', 'string', 'max:255'],
            'etiquetas' => ['nullable', 'array'],
            'etiquetas.*' => ['required', 'string', 'max:255'],
            'referencias' => ['nullable', 'array'],
            'referencias.*' => ['required', 'string', 'max:2000'],
            ...$this->regrasDocumentos(),
            'seo_titulo' => ['nullable', 'string', 'max:70'],
            'seo_descricao' => ['nullable', 'string', 'max:160'],
            'seo_palavras_chave' => ['nullable', 'string', 'max:255'],
            'publicado_em' => ['nullable', 'date'],
            'foto' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
            'acao' => ['nullable', 'string', Rule::in(['ver_no_site'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'titulo' => 'título',
            'referencia_interna' => 'referência interna',
            'slug' => 'slug',
            'doi' => 'DOI',
            'tipo_artigo_id' => 'tipo de artigo',
            'resumo' => 'resumo',
            'conteudo' => 'conteúdo',
            'endereco_instituicoes' => 'endereço das instituições',
            'autor_correspondente' => 'autor correspondente',
            'status' => 'status',
            'artigos_aceitos' => 'Accepted Articles',
            'categorias' => 'categorias',
            'categorias.*' => 'categoria',
            'autores_html' => 'autores',
            'palavras_chave' => 'palavras-chave',
            'palavras_chave.*' => 'palavra-chave',
            'areas_tematicas' => 'áreas temáticas',
            'areas_tematicas.*' => 'área temática',
            'etiquetas' => 'etiquetas',
            'etiquetas.*' => 'etiqueta',
            'referencias' => 'referências',
            'referencias.*' => 'referência',
            ...$this->atributosDocumentos(),
            'seo_titulo' => 'título SEO',
            'seo_descricao' => 'descrição SEO',
            'seo_palavras_chave' => 'palavras-chave SEO',
            'publicado_em' => 'data de publicação',
            'foto' => 'foto',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        /** @var Artigo $artigo */
        $artigo = $this->route('artigo');

        $validator->after(fn (Validator $validator): mixed => $this->validarOrigemDocumentos($validator, $artigo));
    }
}
