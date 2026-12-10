@extends('layouts.site')

@section('title', ($termo !== '' ? __('Busca: :termo', ['termo' => $termo]) : __('Buscar artigos')).' — Memórias')

@section('content')
    <div class="pt-28 sm:pt-32">
        <div class="mx-auto max-w-site px-5 sm:px-8 lg:px-10">
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.22em] text-accent-deep">{{ __('Acervo') }}</p>
            <h1 class="mt-3 font-display text-display-sm font-semibold tracking-tight text-ink">
                {{ __('Buscar artigos') }}
            </h1>
            <p class="mt-4 max-w-2xl text-base text-ink-muted">
                {{ __('Pesquise por título, resumo, autor, DOI, palavra-chave ou área temática.') }}
            </p>

            @php
                $classeSelect = 'mt-1.5 block w-full border border-ink/15 bg-paper py-2.5 pl-3 pr-8 text-sm text-ink focus:border-accent-deep focus:ring-0';
            @endphp

            <form method="GET" action="{{ route('site.busca') }}" class="mt-10" role="search">
                <div class="flex max-w-xl items-center border border-ink/15 bg-paper transition focus-within:border-accent-deep">
                    <span class="pointer-events-none pl-3 text-ink/40" aria-hidden="true">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/>
                        </svg>
                    </span>
                    <label for="busca-artigos-pagina" class="sr-only">{{ __('Buscar artigos') }}</label>
                    <input
                        id="busca-artigos-pagina"
                        type="search"
                        name="q"
                        value="{{ $termo }}"
                        maxlength="120"
                        placeholder="{{ __('Buscar artigos…') }}"
                        class="w-full border-0 bg-transparent py-3.5 pl-2 pr-3 text-base text-ink placeholder:text-ink/40 focus:ring-0"
                    >
                    <button type="submit" class="shrink-0 px-4 py-3 text-xs font-semibold uppercase tracking-[0.14em] text-accent-deep transition hover:text-ink">
                        {{ __('Buscar') }}
                    </button>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label for="filtro-volume" class="text-[0.7rem] font-semibold uppercase tracking-[0.14em] text-ink-muted">{{ __('Volume / edição') }}</label>
                        <select id="filtro-volume" name="volume" class="{{ $classeSelect }}" onchange="this.form.requestSubmit()">
                            <option value="">{{ __('Todos') }}</option>
                            @foreach ($volumes as $volume)
                                <option value="{{ $volume->id }}" @selected($filtros['volume'] === $volume->id)>{{ $volume->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filtro-tipo" class="text-[0.7rem] font-semibold uppercase tracking-[0.14em] text-ink-muted">{{ __('Tipo de artigo') }}</label>
                        <select id="filtro-tipo" name="tipo" class="{{ $classeSelect }}" onchange="this.form.requestSubmit()">
                            <option value="">{{ __('Todos') }}</option>
                            @foreach ($tipos as $tipo)
                                <option value="{{ $tipo->id }}" @selected($filtros['tipo'] === $tipo->id)>{{ $tipo->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filtro-area" class="text-[0.7rem] font-semibold uppercase tracking-[0.14em] text-ink-muted">{{ __('Área temática') }}</label>
                        <select id="filtro-area" name="area" class="{{ $classeSelect }}" onchange="this.form.requestSubmit()">
                            <option value="">{{ __('Todas') }}</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected($filtros['area'] === $area->id)>{{ $area->nome }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filtro-ordem" class="text-[0.7rem] font-semibold uppercase tracking-[0.14em] text-ink-muted">{{ __('Ordenar por') }}</label>
                        <select id="filtro-ordem" name="ordem" class="{{ $classeSelect }}" onchange="this.form.requestSubmit()">
                            @foreach ($ordenacoes as $valor => $rotulo)
                                <option value="{{ $valor }}" @selected($ordem === $valor)>{{ __($rotulo) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>

            <div class="mt-14">
                    <div class="mb-8 flex flex-wrap items-end justify-between gap-3 border-b border-ink/10 pb-6">
                        <p class="text-sm text-ink-muted">
                            @if ($termo !== '')
                                {{ trans_choice(
                                    ':count resultado para “:termo”|:count resultados para “:termo”',
                                    $artigos->total(),
                                    ['count' => number_format($artigos->total(), 0, ',', '.'), 'termo' => $termo]
                                ) }}
                            @else
                                {{ trans_choice(':count artigo|:count artigos', $artigos->total(), ['count' => number_format($artigos->total(), 0, ',', '.')]) }}
                            @endif
                            @if ($incluirRascunhos)
                                <span class="text-ink/40">· {{ __('incluindo rascunhos') }}</span>
                            @endif
                        </p>
                        @if ($filtrando)
                            <a href="{{ route('site.busca') }}" class="text-xs font-semibold uppercase tracking-[0.14em] text-accent-deep transition hover:text-ink">{{ __('Limpar filtros') }}</a>
                        @endif
                    </div>

                    <div class="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                        @forelse ($artigos as $artigo)
                            <x-site.artigo-card :artigo="$artigo" />
                        @empty
                            <p class="col-span-full border border-dashed border-ink/15 px-6 py-16 text-center text-sm text-ink-muted">
                                {{ $termo !== ''
                                    ? __('Nenhum artigo encontrado para “:termo”.', ['termo' => $termo])
                                    : __('Nenhum artigo encontrado com esses filtros.') }}
                            </p>
                        @endforelse
                    </div>

                    <div class="mt-12">
                        {{ $artigos->links() }}
                    </div>
            </div>
        </div>
    </div>
@endsection
