@extends('layouts.rotulonutri')

@section('title', 'Açúcares Adicionados — RótuloNutri')
@section('page', 'added-sugars')
@section('breadcrumb', 'Receitas › Formulação de Açúcares Adicionados')
@section('heading', 'Formulação de Açúcares Adicionados')
@section('subheading', 'Classificação técnica por ingrediente e validação normativa (RDC 429/2020)')

@section('content')
<div id="added-sugars-app"
     data-recipe-id="{{ $recipe->id }}"
     data-has-existing="{{ $latestVersion ? '1' : '0' }}"
     data-ingredients='@json($ingredientsData)'
     data-table-url="{{ route('recipes.table', ['recipe' => $recipe->id]) }}"
     data-recipe-edit-url="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
     class="flex flex-col gap-6">

    <div id="added-sugars-feedback" class="hidden rounded-xl border px-4 py-3 text-sm" role="alert"></div>

    <section class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-rn-ink">{{ $recipe->name }}</h2>
                <p class="text-xs text-rn-muted mt-0.5">
                    Rendimento: {{ $recipe->yield_value }} {{ $recipe->yield_unit }}
                    @if ($latestVersion)
                        · Última versão registrada: v{{ $latestVersion->version_number }}
                        @php $lastVal = $latestVersion->validations->first(); @endphp
                        @if ($lastVal)
                            ({{ $lastVal->decision_status }})
                        @else
                            (pendente de validação)
                        @endif
                    @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
                   class="rounded-xl border border-rn-border text-rn-ink hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2">
                    Voltar à receita
                </a>
                <a href="{{ route('recipes.table', ['recipe' => $recipe->id]) }}"
                   class="rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2">
                    Ver tabela
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 border-t border-rn-border pt-4">
            <div class="flex flex-col gap-1">
                <label for="as-registered-by" class="text-xs font-medium text-rn-ink">Responsável técnico *</label>
                <input id="as-registered-by"
                       type="text"
                       value="Responsável Técnico"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
            <div class="flex flex-col gap-1">
                <label for="as-registered-on" class="text-xs font-medium text-rn-ink">Data da avaliação *</label>
                <input id="as-registered-on"
                       type="date"
                       value="{{ now()->toDateString() }}"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
            <div class="flex flex-col gap-1">
                <label for="as-change-reason" class="text-xs font-medium text-rn-ink">Motivo da revisão {{ $latestVersion ? '*' : '(opcional na v1)' }}</label>
                <input id="as-change-reason"
                       type="text"
                       placeholder="Ex.: Atualização de ficha técnica"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>
        </div>
    </section>

    <section class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div>
            <h2 class="text-base font-semibold text-rn-ink">Classificação por ingrediente</h2>
            <p class="text-xs text-rn-muted mt-0.5">
                Classifique cada ingrediente quanto à contribuição de açúcares adicionados segundo a RDC 429/2020. Ingredientes sem açúcar adicionado devem ser marcados como <strong>Excluído normativamente</strong> com justificativa e referência.
            </p>
        </div>

        <div id="as-ingredients-container" class="flex flex-col gap-4"></div>
    </section>

    <div class="flex flex-wrap items-center justify-end gap-3 pb-4">
        <button type="button"
                id="as-save-and-validate-btn"
                class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover disabled:opacity-60 text-white text-sm font-semibold px-6 py-3 transition-colors cursor-pointer">
            Salvar formulação e autorizar validação técnica
        </button>
    </div>
</div>
@endsection
