@extends('layouts.site')

@section('title', ($categoria->seo_titulo ?: $categoria->nome).' — Memórias')

@section('meta')
    @if ($categoria->seo_descricao)
        <meta name="description" content="{{ $categoria->seo_descricao }}">
    @endif
@endsection

@section('content')
    <div class="pt-24">
        @if ($categoria->url_foto)
            <div class="relative mb-12 aspect-[21/8] w-full overflow-hidden bg-ink">
                <img
                    src="{{ $categoria->url_foto }}"
                    alt=""
                    class="h-full w-full object-cover opacity-80"
                >
                <div class="absolute inset-0 bg-gradient-to-t from-ink/70 to-transparent"></div>
            </div>
        @endif

        <div class="mx-auto max-w-site px-5 sm:px-8 lg:px-10">
            <p class="text-[0.7rem] font-semibold uppercase tracking-[0.2em] text-accent-deep">
                @if ($categoria->parent)
                    <a href="{{ route('site.categorias.show', $categoria->parent) }}" class="hover:text-ink">
                        {{ $categoria->parent->nome }}
                    </a>
                    <span class="text-ink-muted"> · </span>
                    {{ __('Subcategoria') }}
                @else
                    {{ __('Categoria') }}
                @endif
            </p>
            <h1 class="mt-3 font-display text-display font-semibold tracking-tight text-ink">
                {{ $categoria->nome }}
            </h1>

            @if ($categoria->seo_descricao)
                <p class="mt-5 max-w-2xl text-lg text-ink-muted">{{ $categoria->seo_descricao }}</p>
            @endif

            @auth
                <a href="{{ route('categorias.edit', $categoria) }}" class="mt-4 inline-block text-sm font-medium text-accent-deep hover:text-ink">
                    {{ __('Editar no painel') }}
                </a>
            @endauth

            @if (filled($categoria->conteudo))
                <div class="conteudo-rico prose prose-stone mt-10 max-w-none prose-headings:font-display prose-headings:tracking-tight prose-a:text-accent-deep">
                    {!! $categoria->conteudo !!}
                </div>
            @endif

            @if ($categoria->filhos->isNotEmpty())
                <div class="mt-8 flex flex-wrap gap-2">
                    @foreach ($categoria->filhos as $filho)
                        <a
                            href="{{ route('site.categorias.show', $filho) }}"
                            class="inline-flex items-center border border-ink/15 px-3 py-1.5 text-xs font-semibold uppercase tracking-[0.14em] text-ink transition hover:border-accent-deep hover:text-accent-deep"
                        >
                            {{ $filho->nome }}
                        </a>
                    @endforeach
                </div>
            @endif

            <div class="mt-14 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($artigos as $artigo)
                    <x-site.artigo-card :artigo="$artigo" />
                @empty
                    <p class="col-span-full border border-dashed border-ink/15 px-6 py-16 text-center text-sm text-ink-muted">
                        {{ __('Nenhum artigo publicado nesta categoria.') }}
                    </p>
                @endforelse
            </div>

            <div class="mt-12">
                {{ $artigos->links() }}
            </div>
        </div>
    </div>
@endsection
