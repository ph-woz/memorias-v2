@php
    /** @var \App\Models\TipoArtigo|null $tipoArtigo */
@endphp

<div class="space-y-6">
    <div>
        <x-input-label for="nome" :value="__('Nome')" />
        <x-text-input
            id="nome"
            name="nome"
            type="text"
            class="mt-1 block w-full"
            :value="old('nome', $tipoArtigo->nome ?? '')"
            required
            autofocus
        />
        <x-input-error class="mt-2" :messages="$errors->get('nome')" />
    </div>

    <label class="flex items-center gap-3 rounded-md border border-gray-200 px-4 py-3">
        <input
            type="checkbox"
            name="ativo"
            value="1"
            class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
            @checked((bool) old('ativo', $tipoArtigo->ativo ?? true))
        >
        <span>
            <span class="block text-sm font-medium text-gray-900">{{ __('Ativo') }}</span>
            <span class="block text-xs text-gray-500">{{ __('Disponível para uso nos artigos') }}</span>
        </span>
    </label>
    <x-input-error class="mt-2" :messages="$errors->get('ativo')" />
</div>
