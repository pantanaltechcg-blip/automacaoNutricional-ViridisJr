@extends('layouts.rotulonutri')

@section('title', 'Receitas — RótuloNutri')
@section('page', 'recipes')
@section('heading', 'Receitas')
@section('subheading', 'Gerencie receitas cadastradas, tabelas nutricionais e formulações de açúcares adicionados')

@section('content')
<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-rn-muted">
            {{ $recipes->total() }} {{ $recipes->total() === 1 ? 'receita cadastrada' : 'receitas cadastradas' }}
        </p>
        <div class="flex items-center gap-2.5">
            <a href="{{ route('ingredients.create') }}"
               class="rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-xs font-semibold px-4 py-2.5 transition-colors">
                + Novo ingrediente manual
            </a>
            <a href="{{ route('recipes.create') }}"
               class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-4 py-2.5 transition-colors">
                + Nova receita
            </a>
        </div>
    </div>

    @if ($recipes->isEmpty())
        <section class="rounded-2xl border border-rn-border bg-rn-surface p-8 text-center shadow-xs">
            <h2 class="text-base font-semibold text-rn-ink">Nenhuma receita cadastrada</h2>
            <p class="mt-2 text-sm text-rn-muted">Cadastre sua primeira receita para gerar a tabela nutricional e o rótulo em PDF.</p>
            <a href="{{ route('recipes.create') }}"
               class="mt-4 inline-flex items-center rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-5 py-2.5 transition-colors">
                + Cadastrar primeira receita
            </a>
        </section>
    @else
        <section class="flex flex-col gap-3">
            @foreach ($recipes as $recipe)
                @php
                    $latestDeclared = $recipe->declaredNutritionCalculations->first();
                @endphp
                <article class="rounded-2xl border border-rn-border bg-rn-surface p-5 shadow-xs flex flex-col gap-3">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-rn-ink">{{ $recipe->name }}</h2>
                            <p class="mt-1 text-xs text-rn-muted">
                                Rendimento: {{ $recipe->yield_value }} {{ $recipe->yield_unit }}
                                @if ($recipe->package_net_value !== null)
                                    · Embalagem: {{ $recipe->package_net_value }} {{ $recipe->package_net_unit }}
                                @endif
                                · {{ $recipe->ingredients_count }} {{ $recipe->ingredients_count === 1 ? 'ingrediente' : 'ingredientes' }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($latestDeclared)
                                @if ($latestDeclared->is_label_ready)
                                    <span class="inline-flex rounded-full border border-rn-border-strong/30 bg-rn-surface-soft px-3 py-1 text-xs font-medium text-rn-primary">
                                        Apta à rotulagem
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-medium text-amber-900">
                                        Tabela com pendências
                                    </span>
                                @endif
                            @else
                                <span class="inline-flex rounded-full border border-rn-border bg-rn-input px-3 py-1 text-xs font-medium text-rn-muted">
                                    Sem declaração gerada
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-rn-border pt-3">
                        <a href="{{ route('recipes.edit', ['recipe' => $recipe->id]) }}"
                           class="rounded-xl border border-rn-border text-rn-ink hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2 transition-colors">
                            Editar receita
                        </a>
                        <a href="{{ route('recipes.added-sugars', ['recipe' => $recipe->id]) }}"
                           class="rounded-xl border border-rn-border text-rn-ink hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2 transition-colors">
                            Açúcares adicionados
                        </a>
                        <a href="{{ route('recipes.table', ['recipe' => $recipe->id]) }}"
                           class="rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-xs font-semibold px-3.5 py-2 transition-colors">
                            Ver tabela nutricional
                        </a>
                        @if ($latestDeclared)
                            <a href="{{ route('labels.assembly', ['declaredNutritionCalculation' => $latestDeclared->id]) }}"
                               class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-3.5 py-2 transition-colors">
                                Montar rótulo / PDF
                            </a>
                        @endif
                    </div>
                </article>
            @endforeach

            <nav aria-label="Paginação de receitas" class="pt-2">
                {{ $recipes->links() }}
            </nav>
        </section>
    @endif
</div>
@endsection
