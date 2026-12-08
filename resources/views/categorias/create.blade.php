@php
    /** @var \App\Models\Categoria|null $parent */
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="truncate text-lg font-semibold leading-tight text-gray-800">
            {{ $parent ? __('Nova subcategoria') : __('Nova categoria') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
            @if ($parent)
                <div class="rounded-md border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-800">
                    {{ __('Subcategoria de') }}
                    <a href="{{ route('categorias.edit', $parent) }}" class="font-semibold underline hover:text-indigo-950">
                        {{ $parent->nome }}
                    </a>
                </div>
            @endif

            <div class="rounded-lg bg-white p-6 shadow-sm sm:p-8">
                <form method="POST" action="{{ route('categorias.store') }}" enctype="multipart/form-data" class="space-y-6">
                    @csrf

                    @if ($parent)
                        <input type="hidden" name="parent_id" value="{{ $parent->id }}">
                    @endif

                    @include('categorias.partials.form')

                    <div class="flex items-center justify-end gap-3">
                        <a
                            href="{{ $parent ? route('categorias.edit', $parent) : route('categorias.index') }}"
                            class="text-sm text-gray-600 hover:text-gray-900"
                        >
                            {{ __('Cancelar') }}
                        </a>
                        <x-primary-button>
                            {{ $parent ? __('Salvar subcategoria') : __('Salvar categoria') }}
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
