@extends('layouts.rotulonutri')

@section('title', 'Tabela Nutricional — RótuloNutri')
@section('page', 'table')
@section('heading', 'Tabela Nutricional')
@section('subheading', 'Base de dados: Tabela TACO · RDC 429/2020 e IN 75/2020')

@section('stepper')
    <x-rotulonutri.stepper
        :current="2"
        :recipeUrl="route('recipes.edit', ['recipe' => $recipe->id])"
        :tableUrl="route('recipes.table', ['recipe' => $recipe->id])"
        :labelUrl="$latestDeclared ? route('labels.assembly', ['declaredNutritionCalculation' => $latestDeclared->id]) : null" />
@endsection

@section('content')
<div id="table-app"
     data-recipe-id="{{ $recipe->id }}"
     data-latest-declared='@json($latestDeclaredPayload ?? null)'
     data-servings-text="{{ $servingsPerPackageText ?? '—' }}"
     data-regulatory-pending-url="{{ route('recipes.regulatory-pending', ['recipe' => $recipe->id]) }}"
     class="flex flex-col gap-6">

    <div id="table-readiness-banner"
         class="hidden rounded-xl border border-rn-border bg-rn-surface-soft px-4 py-3 text-xs text-rn-ink"
         role="status">
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Pré-visualização da tabela --}}
        <section aria-labelledby="table-preview-heading"
                 class="lg:col-span-2 bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="table-preview-heading" class="text-sm font-semibold text-rn-ink">{{ $recipe->name }}</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('recipes.regulatory-pending', ['recipe' => $recipe->id]) }}"
                       class="inline-flex items-center rounded-xl border border-rn-border-strong px-3 py-1.5 text-xs font-semibold text-rn-primary hover:bg-rn-surface-soft transition-colors">
                        Pendências regulatórias
                    </a>
                    <a href="{{ route('recipes.added-sugars', ['recipe' => $recipe->id]) }}"
                       class="inline-flex items-center rounded-xl border border-rn-border px-3 py-1.5 text-xs font-semibold text-rn-ink hover:bg-rn-surface-soft transition-colors">
                        Açúcares adicionados
                    </a>
                </div>
            </div>

            <x-rotulonutri.nutrition-table
                :baseLabel="$recipe->yield_unit === 'ml' ? '100 ml' : '100 g'"
                portionText="—"
                :servingsPerPackageText="$servingsPerPackageText ?? '—'" />
        </section>

        {{-- Painel "Modelo do cliente" --}}
        <aside aria-labelledby="client-model-heading"
               class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-3">
            <h2 id="client-model-heading" class="text-base font-semibold text-rn-ink">Modelo do cliente</h2>

            <div class="flex flex-col gap-1">
                <label for="client-layout-model" class="text-xs font-medium text-rn-muted">Formato da tabela</label>
                <select id="client-layout-model"
                        class="rounded-xl border border-rn-border-strong bg-rn-surface-soft px-3.5 py-2.5 text-sm font-medium text-rn-ink">
                    <option value="VERTICAL" selected>Vertical (padrão)</option>
                    <option value="HORIZONTAL">Horizontal</option>
                    <option value="LINEAR">Linear</option>
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label for="client-font-size" class="text-xs font-medium text-rn-muted">Tamanho da fonte</label>
                <select id="client-font-size"
                        class="rounded-xl border border-rn-border bg-rn-surface px-3.5 py-2.5 text-sm text-rn-ink">
                    <option value="8">8 pt</option>
                    <option value="9">9 pt</option>
                    <option value="10" selected>10 pt</option>
                    <option value="11">11 pt</option>
                    <option value="12">12 pt</option>
                </select>
            </div>

            <p class="text-[11px] text-rn-muted leading-relaxed">
                O modelo escolhido será aplicado na montagem e na exportação em PDF do rótulo.
            </p>

            <button type="button"
                    id="apply-to-label-btn"
                    class="w-full rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-sm font-semibold py-2.5 transition-colors cursor-pointer">
                Aplicar ao rótulo
            </button>

            <p id="apply-label-notice" class="hidden text-xs text-rn-muted bg-rn-surface-soft border border-rn-border rounded-xl px-3 py-2">
                A montagem fica disponível quando houver uma declaração nutricional válida para este produto.
            </p>

            <a href="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
               class="w-full text-center rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-sm font-semibold py-2.5 transition-colors">
                Voltar à receita
            </a>
        </aside>
    </div>

    {{-- Andamento das etapas --}}
    <section aria-labelledby="stages-heading" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs">
        <h2 id="stages-heading" class="text-sm font-semibold text-rn-ink mb-3">Andamento das etapas</h2>
        <ul id="stages-status-list" class="flex flex-col gap-2">
            <li class="rounded-xl border border-rn-border px-4 py-2.5 text-xs text-rn-muted">
                Receita #{{ $recipe->id }} ({{ $recipe->name }}). Nenhum relatório de execução recente na sessão.
            </li>
        </ul>
    </section>
</div>
@endsection
