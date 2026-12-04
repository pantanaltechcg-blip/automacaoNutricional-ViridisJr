@extends('layouts.rotulonutri')

@section('title', 'Pendências Regulatórias — RótuloNutri')
@section('page', 'regulatory-pending')
@section('breadcrumb', 'Tabela Nutricional › Pendências Regulatórias')
@section('heading', 'Resolução de Pendências Regulatórias')
@section('subheading', 'Complementação técnica rastreável para liberar a rotulagem definitiva (RDC 429/2020 e IN 75/2020)')

@section('content')
<div id="regulatory-pending-app"
     data-recipe-id="{{ $recipe->id }}"
     data-diagnostics='@json($diagnostics)'
     data-table-url="{{ route('recipes.table', ['recipe' => $recipe->id]) }}"
     data-recipe-edit-url="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
     data-added-sugars-url="{{ route('recipes.added-sugars', ['recipe' => $recipe->id]) }}"
     class="flex flex-col gap-6">

    <div id="rp-feedback" class="hidden rounded-xl border px-4 py-3 text-sm" role="alert"></div>

    {{-- Cabeçalho da receita e metadados da avaliação técnica --}}
    <section class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-semibold text-rn-ink">{{ $recipe->name }}</h2>
                    @if ($diagnostics['summary']['is_label_ready'] ?? false)
                        <span class="inline-flex items-center rounded-full bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">
                            Apta à rotulagem definitiva
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-amber-50 border border-amber-300 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900">
                            Com pendências regulatórias
                        </span>
                    @endif
                </div>
                <p class="text-xs text-rn-muted mt-1">
                    Rendimento: {{ $recipe->yield_value }} {{ $recipe->yield_unit }}
                    @if (! empty($diagnostics['last_portion_context']))
                        · Última porção: {{ $diagnostics['last_portion_context']['portion_value'] }} {{ $diagnostics['last_portion_context']['portion_unit'] }}
                    @endif
                    @if (! empty($diagnostics['latest_resolution']))
                        · Última resolução técnica: v{{ $diagnostics['latest_resolution']['version_number'] }}
                        ({{ $diagnostics['latest_resolution']['validation_status'] ?? 'pendente' }})
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
                   class="rounded-xl border border-rn-border text-rn-ink hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2">
                    Voltar à receita
                </a>
                <a href="{{ route('recipes.table', ['recipe' => $recipe->id]) }}"
                   class="rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2">
                    Ver tabela nutricional
                </a>
            </div>
        </div>

        <div class="rounded-xl border border-rn-border bg-rn-surface-soft/70 px-4 py-3 text-xs text-rn-muted leading-relaxed">
            Os dados originais da <strong class="text-rn-ink">Tabela TACO</strong> permanecem intactos e imutáveis. Cada valor informado abaixo fica versionado com evidência documental, justificativa e assinatura do responsável técnico para uso na declaração nutricional.
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 border-t border-rn-border pt-4">
            <div class="flex flex-col gap-1">
                <label for="rp-registered-by" class="text-xs font-medium text-rn-ink">Responsável técnico *</label>
                <input id="rp-registered-by"
                       type="text"
                       value="{{ $diagnostics['latest_resolution']['registered_by'] ?? ($diagnostics['last_portion_context']['technical_responsible'] ?? 'Responsável Técnico') }}"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
            <div class="flex flex-col gap-1">
                <label for="rp-registered-on" class="text-xs font-medium text-rn-ink">Data da avaliação *</label>
                <input id="rp-registered-on"
                       type="date"
                       value="{{ now()->toDateString() }}"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
            <div class="flex flex-col gap-1">
                <label for="rp-change-reason" class="text-xs font-medium text-rn-ink">Motivo da revisão {{ ! empty($diagnostics['latest_resolution']) ? '*' : '(opcional na v1)' }}</label>
                <input id="rp-change-reason"
                       type="text"
                       placeholder="Ex.: Complementação documental para rotulagem definitiva"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
        </div>
    </section>

    {{-- Bloco 1: Nutrientes ausentes e estados qualitativos (TACO / Manual) --}}
    <section id="rp-nutrients-section" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-rn-ink">1. Nutrientes ausentes na base ou com estado qualitativo</h2>
                <p class="text-xs text-rn-muted mt-0.5">
                    Informe o teor por 100 g/ml e a evidência técnica apenas para os ingredientes que bloqueiam nutrientes obrigatórios da tabela nutricional (ex.: Açúcares totais, Gorduras trans, NA ou Traço).
                </p>
            </div>
            <span id="rp-nutrients-counter" class="text-xs font-semibold text-rn-primary"></span>
        </div>

        <div id="rp-nutrients-container" class="flex flex-col gap-5"></div>
    </section>

    {{-- Bloco 2: Formulação de Açúcares Adicionados (MAP-004) --}}
    <section id="rp-added-sugars-section" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-rn-ink">2. Formulação de Açúcares Adicionados (RDC 429/2020)</h2>
                <p class="text-xs text-rn-muted mt-0.5">
                    Classifique cada ingrediente quanto ao aporte de açúcares adicionados para liberar a linha de Açúcares adicionados e seu %VD.
                </p>
            </div>
            <span id="rp-as-status-badge" class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"></span>
        </div>

        <label class="inline-flex items-center gap-2 text-xs font-medium text-rn-ink cursor-pointer">
            <input id="rp-include-added-sugars" type="checkbox" class="accent-rn-primary">
            <span>Salvar e autorizar também a formulação de açúcares adicionados ao finalizar</span>
        </label>

        <div id="rp-added-sugars-container" class="flex flex-col gap-3"></div>
    </section>

    {{-- Bloco 3: Outros bloqueios (porção / perfil regulatório) --}}
    <section id="rp-other-causes-section" class="hidden bg-amber-50 border border-amber-300 rounded-2xl p-5 flex flex-col gap-2">
        <h2 class="text-sm font-semibold text-amber-900">3. Outros pré-requisitos regulatórios</h2>
        <ul id="rp-other-causes-list" class="list-disc pl-5 text-xs text-amber-900/90 space-y-1"></ul>
        <div class="pt-1">
            <a href="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
               class="inline-flex items-center rounded-xl border border-amber-700/30 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100">
                Ajustar porção e parâmetros na receita
            </a>
        </div>
    </section>

    {{-- Barra de ação final --}}
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
        <p class="text-xs text-rn-muted">
            @if ($diagnostics['can_recalculate_directly'] ?? false)
                Ao salvar, o sistema autorizará a nova versão e recalculará automaticamente a tabela nutricional.
            @else
                Após salvar, volte à receita para informar a porção e gerar a tabela nutricional.
            @endif
        </p>
        <button type="button"
                id="rp-save-recalculate-btn"
                class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover disabled:opacity-60 text-white text-sm font-semibold px-6 py-3 transition-colors cursor-pointer">
            @if ($diagnostics['can_recalculate_directly'] ?? false)
                Salvar resoluções, autorizar e recalcular tabela
            @else
                Salvar resoluções e autorizar validação técnica
            @endif
        </button>
    </div>
</div>
@endsection
