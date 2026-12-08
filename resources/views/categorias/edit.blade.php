<x-app-layout>
    <x-slot name="header">
        <h2 class="truncate text-lg font-semibold leading-tight text-gray-800">
            {{ $categoria->ehSubcategoria() ? __('Editar subcategoria') : __('Editar categoria') }}
        </h2>
    </x-slot>

    <x-slot name="headerActions">
        <x-ver-no-site-button form="formulario-categoria" />
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
            <x-status-sucesso quando="categoria-criada" :mensagem="__('Categoria criada com sucesso.')" />
            <x-status-sucesso quando="subcategoria-criada" :mensagem="__('Subcategoria criada com sucesso.')" />
            <x-status-sucesso quando="categoria-atualizada" :mensagem="__('Categoria atualizada com sucesso.')" />

            @if ($categoria->parent)
                <div class="rounded-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                    {{ __('Subcategoria de') }}
                    <a href="{{ route('categorias.edit', $categoria->parent) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">
                        {{ $categoria->parent->nome }}
                    </a>
                </div>
            @endif

            <div class="rounded-lg bg-white p-6 shadow-sm sm:p-8">
                <form
                    id="formulario-categoria"
                    method="POST"
                    action="{{ route('categorias.update', $categoria) }}"
                    enctype="multipart/form-data"
                    class="space-y-6"
                >
                    @csrf
                    @method('PUT')

                    @include('categorias.partials.form', ['categoria' => $categoria])

                    <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-6">
                        <a
                            href="{{ $categoria->parent ? route('categorias.edit', $categoria->parent) : route('categorias.index') }}"
                            class="text-sm text-gray-600 hover:text-gray-900"
                        >
                            {{ __('Voltar') }}
                        </a>
                        <x-primary-button>
                            {{ $categoria->ehSubcategoria() ? __('Atualizar subcategoria') : __('Atualizar categoria') }}
                        </x-primary-button>
                    </div>
                </form>
            </div>

            @if ($categoria->ehRaiz())
                <div class="rounded-lg bg-white p-6 shadow-sm sm:p-8">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">{{ __('Subcategorias') }}</h3>
                            <p class="mt-1 text-sm text-gray-500">
                                {{ __('Crie subcategorias vinculadas a esta categoria.') }}
                            </p>
                        </div>

                        @can('create', App\Models\Categoria::class)
                            <a
                                href="{{ route('categorias.create', ['parent' => $categoria->id]) }}"
                                class="inline-flex items-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                            >
                                {{ __('Nova subcategoria') }}
                            </a>
                        @endcan
                    </div>

                    <div class="mt-6 overflow-hidden rounded-md border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left font-medium text-gray-500">{{ __('Nome') }}</th>
                                    <th class="px-4 py-3 text-left font-medium text-gray-500">{{ __('Slug') }}</th>
                                    <th class="px-4 py-3 text-left font-medium text-gray-500">{{ __('Artigos') }}</th>
                                    <th class="px-4 py-3 text-right font-medium text-gray-500">{{ __('Ações') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($categoria->filhos as $filho)
                                    <tr>
                                        <td class="px-4 py-3 font-medium text-gray-900">{{ $filho->nome }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-gray-500">{{ $filho->slug }}</td>
                                        <td class="px-4 py-3 text-gray-600">{{ $filho->artigos_count }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center justify-end gap-0.5">
                                                <a
                                                    href="{{ route('site.categorias.show', $filho) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex rounded-md p-1 text-gray-500 hover:bg-gray-50 hover:text-gray-700"
                                                    aria-label="{{ __('Abrir no site') }}"
                                                    title="{{ __('Abrir no site') }}"
                                                >
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                                                    </svg>
                                                </a>

                                                @can('update', $filho)
                                                    <a
                                                        href="{{ route('categorias.edit', $filho) }}"
                                                        class="inline-flex rounded-md p-1 text-indigo-600 hover:bg-indigo-50 hover:text-indigo-500"
                                                        aria-label="{{ __('Editar') }}"
                                                        title="{{ __('Editar') }}"
                                                    >
                                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                        </svg>
                                                    </a>
                                                @endcan

                                                @can('delete', $filho)
                                                    <x-delete-button
                                                        :action="route('categorias.destroy', $filho)"
                                                        :title="__('Excluir subcategoria?')"
                                                        :message="__('Tem certeza que deseja excluir “:nome”?', ['nome' => $filho->nome])"
                                                        aria-label="{{ __('Excluir') }}"
                                                        title="{{ __('Excluir') }}"
                                                    >
                                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                        </svg>
                                                    </x-delete-button>
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-8 text-center text-gray-500">
                                            {{ __('Nenhuma subcategoria cadastrada.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <x-abrir-site-apos-salvar />
</x-app-layout>
