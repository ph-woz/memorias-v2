<x-app-layout>
    <x-slot name="header">
        <h2 class="truncate text-lg font-semibold leading-tight text-gray-800">
            {{ __('Importando artigo do PDF') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div
            class="mx-auto max-w-2xl space-y-4 px-4 sm:px-6 lg:px-8"
            x-data="{
                statusUrl: @js(route('artigos.importacoes.status', $importacao)),
                cancelUrl: @js(route('artigos.importacoes.cancelar', $importacao)),
                createUrl: @js(route('artigos.create')),
                status: @js($importacao->status->value),
                progresso: @js((int) $importacao->progresso),
                etapa: @js($importacao->etapa ?: __('Na fila...')),
                aviso: @js(str_contains((string) ($importacao->etapa ?? ''), 'IA indisponível')
                    ? __('A IA está indisponível (limite ou falha). A importação continua pelo layout do PDF.')
                    : ''),
                erro: @js($importacao->erro ?? ''),
                cancelando: false,
                timer: null,
                get finalizada() {
                    return this.status === 'concluida' || this.status === 'falhou' || this.status === 'cancelada';
                },
                get falhou() {
                    return this.status === 'falhou';
                },
                get cancelada() {
                    return this.status === 'cancelada';
                },
                get emAndamento() {
                    return ! this.finalizada;
                },
                get percentual() {
                    return Math.max(0, Math.min(100, Number(this.progresso) || 0));
                },
                iniciar() {
                    if (this.finalizada) {
                        return;
                    }
                    this.timer = setInterval(() => this.consultar(), 1500);
                },
                pararPolling() {
                    if (this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                },
                async consultar() {
                    try {
                        const resposta = await fetch(this.statusUrl, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        if (! resposta.ok) {
                            return;
                        }
                        const dados = await resposta.json();
                        this.status = dados.status;
                        this.progresso = dados.progresso ?? this.progresso;
                        this.etapa = dados.etapa || this.etapa;
                        if (dados.aviso) {
                            this.aviso = dados.aviso;
                        }
                        this.erro = dados.erro || '';
                        if (dados.status === 'concluida' && dados.edit_url) {
                            this.pararPolling();
                            this.progresso = 100;
                            this.etapa = @js(__('Concluída'));
                            window.location.href = dados.edit_url;
                        }
                        if (dados.status === 'falhou' || dados.status === 'cancelada') {
                            this.pararPolling();
                        }
                    } catch (e) {}
                },
                async cancelar() {
                    if (this.cancelando || this.finalizada) {
                        return;
                    }
                    if (! window.confirm(@js(__('Cancelar esta importação?')))) {
                        return;
                    }
                    this.cancelando = true;
                    try {
                        const resposta = await fetch(this.cancelUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                            },
                        });
                        const dados = await resposta.json().catch(() => ({}));
                        if (! resposta.ok && resposta.status !== 422) {
                            this.cancelando = false;
                            return;
                        }
                        this.status = dados.status || 'cancelada';
                        this.etapa = dados.etapa || @js(__('Cancelada'));
                        this.erro = '';
                        this.pararPolling();
                    } catch (e) {
                        this.cancelando = false;
                    } finally {
                        this.cancelando = false;
                    }
                },
            }"
            x-init="iniciar()"
        >
            <div class="rounded-lg bg-white p-6 shadow-sm sm:p-8">
                <p class="text-sm text-gray-600">
                    {{ __('Arquivo:') }}
                    <span class="font-medium text-gray-900">{{ $importacao->pdf_nome_original }}</span>
                </p>

                <div class="mt-6" x-show="emAndamento || falhou">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <svg
                                x-show="emAndamento"
                                class="h-5 w-5 shrink-0 animate-spin text-indigo-600"
                                xmlns="http://www.w3.org/2000/svg"
                                fill="none"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <p class="truncate text-sm font-medium text-gray-900" x-text="etapa"></p>
                        </div>
                        <p class="shrink-0 text-sm font-semibold tabular-nums text-indigo-600" x-show="emAndamento">
                            <span x-text="percentual"></span>%
                        </p>
                    </div>

                    <div
                        class="mt-4 h-2.5 overflow-hidden rounded-full bg-gray-100"
                        role="progressbar"
                        :aria-valuenow="percentual"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="etapa"
                    >
                        <div
                            class="h-full rounded-full transition-all duration-500 ease-out"
                            :class="falhou ? 'bg-red-500' : 'bg-indigo-600'"
                            :style="`width: ${falhou ? Math.max(percentual, 8) : percentual}%`"
                        ></div>
                    </div>

                    <p class="mt-3 text-sm text-gray-500" x-show="emAndamento && !aviso">
                        {{ __('A IA está lendo o PDF e preenchendo as abas do artigo. Isso pode levar alguns minutos.') }}
                    </p>

                    <div
                        class="mt-3 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900"
                        x-show="aviso && emAndamento"
                        x-cloak
                    >
                        <p class="font-medium">{{ __('IA indisponível') }}</p>
                        <p class="mt-1" x-text="aviso"></p>
                    </div>
                </div>

                <div class="mt-6 rounded-md bg-red-50 px-4 py-3 text-sm text-red-700" x-show="falhou" x-cloak>
                    <p class="font-medium">{{ __('A importação falhou.') }}</p>
                    <p class="mt-1" x-text="erro"></p>
                </div>

                <div class="mt-6 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800" x-show="cancelada" x-cloak>
                    <p class="font-medium">{{ __('Importação cancelada.') }}</p>
                    <p class="mt-1">{{ __('Nenhum artigo foi criado. Você pode enviar outro PDF quando quiser.') }}</p>
                </div>

                <div class="mt-8 flex items-center justify-between gap-3 border-t border-gray-100 pt-6">
                    <a href="{{ route('artigos.create') }}" class="text-sm text-gray-600 hover:text-gray-900">
                        {{ __('Voltar') }}
                    </a>

                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="rounded-md border border-red-200 bg-white px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-60"
                            x-show="emAndamento"
                            x-cloak
                            :disabled="cancelando"
                            @click="cancelar()"
                        >
                            <span x-show="!cancelando">{{ __('Cancelar importação') }}</span>
                            <span x-show="cancelando" x-cloak>{{ __('Cancelando...') }}</span>
                        </button>

                        <a
                            href="{{ route('artigos.create') }}"
                            class="text-sm font-medium text-indigo-600 hover:text-indigo-500"
                            x-show="falhou || cancelada"
                            x-cloak
                        >
                            {{ __('Tentar outro PDF') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
