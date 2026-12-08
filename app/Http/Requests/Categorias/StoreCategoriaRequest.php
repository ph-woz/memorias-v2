<?php

namespace App\Http\Requests\Categorias;

use App\Models\Categoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCategoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Categoria::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categorias', 'id')->whereNull('deleted_at'),
            ],
            'nome' => ['required', 'string', 'max:255', Rule::unique('categorias', 'nome')],
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('categorias', 'slug'),
            ],
            'foto' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
            'conteudo' => ['nullable', 'string'],
            'seo_titulo' => ['nullable', 'string', 'max:70'],
            'seo_descricao' => ['nullable', 'string', 'max:160'],
            'seo_palavras_chave' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'parent_id' => 'categoria pai',
            'nome' => 'nome',
            'slug' => 'slug',
            'foto' => 'foto',
            'conteudo' => 'conteúdo',
            'seo_titulo' => 'título SEO',
            'seo_descricao' => 'descrição SEO',
            'seo_palavras_chave' => 'palavras-chave SEO',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('parent_id')) {
                return;
            }

            $parentId = $this->integer('parent_id');

            if ($parentId <= 0) {
                return;
            }

            $parent = Categoria::query()->find($parentId);

            if ($parent === null) {
                return;
            }

            if ($parent->ehSubcategoria()) {
                $validator->errors()->add(
                    'parent_id',
                    __('Só é possível criar subcategorias em categorias principais.'),
                );
            }
        });
    }
}
