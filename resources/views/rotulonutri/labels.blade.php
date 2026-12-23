@extends('layouts.rotulonutri')

@section('title', 'Rótulos — RótuloNutri')
@section('page', 'labels')
@section('breadcrumb', 'Rótulos')
@section('heading', 'Histórico de rótulos')
@section('subheading', 'Prévia dos rótulos montados e resultados nutricionais preservados.')

@section('content')
    @if ($calculations->isEmpty())
        <section aria-labelledby="labels-empty-heading" class="rounded-2xl border border-rn-border bg-rn-surface p-8 text-center shadow-xs">
            <h2 id="labels-empty-heading" class="text-base font-semibold text-rn-ink">Nenhuma execução de rótulo disponível</h2>
            <p class="mt-2 text-sm text-rn-muted">Quando houver rótulos gerados a partir das suas receitas, eles aparecerão nesta lista.</p>
        </section>
    @else
        <section aria-labelledby="labels-list-heading" class="flex flex-col gap-5">
            <h2 id="labels-list-heading" class="sr-only">Rótulos preservados</h2>

            @foreach ($calculations as $calculation)
                @php
                    /** @var array<string, mixed> $preview */
                    $preview = $previews[$calculation->id];
                @endphp

                <article class="rounded-2xl border border-rn-border bg-rn-surface p-5 shadow-xs">
                    {{-- Cabeçalho do card --}}
                    <div class="flex flex-col gap-3 border-b border-rn-border pb-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="truncate text-base font-semibold text-rn-ink">{{ $preview['title'] }}</h3>
                                <span class="rounded-md bg-rn-surface-soft px-2 py-0.5 text-[11px] font-medium text-rn-muted">
                                    #{{ $preview['id'] }}
                                </span>
                            </div>

                            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-rn-muted">
                                @if ($preview['recipe_name'] !== null)
                                    <span>Receita: <strong class="font-medium text-rn-ink">{{ $preview['recipe_name'] }}</strong></span>
                                    <span aria-hidden="true">·</span>
                                @endif
                                <span>Criado em {{ $preview['created_at_formatted'] }}</span>
                            </p>
                        </div>

                        @if ($preview['is_label_ready'])
                            <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">
                                Apto para rotulagem
                            </span>
                        @else
                            <span class="inline-flex w-fit shrink-0 items-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900">
                                Rascunho técnico
                            </span>
                        @endif
                    </div>

                    {{-- Corpo: prévia do rótulo + resumo operacional --}}
                    <div class="mt-4 grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
                        {{-- Mini-prévia visual do rótulo --}}
                        <div class="lg:col-span-7 rounded-xl border border-rn-border bg-rn-surface-soft/75 p-4">
                            <div class="mx-auto max-w-md rounded-lg border border-rn-border bg-white p-4 shadow-2xs flex flex-col gap-2.5">
                                <div class="text-center">
                                    <p class="text-sm font-bold text-rn-ink">{{ $preview['product_name'] }}</p>
                                    @if ($preview['sale_denomination'] !== null)
                                        <p class="mt-0.5 text-[11px] text-rn-muted">{{ $preview['sale_denomination'] }}</p>
                                    @endif
                                </div>

                                <div class="border border-rn-ink p-2.5 text-rn-ink {{ $preview['transparent_nutrition_table'] ? 'bg-transparent' : 'bg-white' }}">
                                    <p class="text-[11px] font-bold tracking-wide uppercase">INFORMAÇÃO NUTRICIONAL</p>
                                    <div class="mt-1 mb-1.5 h-0.5 bg-rn-sidebar"></div>

                                    <p class="border-b border-rn-border pb-1 text-[10px] text-rn-muted">
                                        @if ($preview['servings_text'] !== null)
                                            Porções por embalagem: <span class="text-rn-ink">{{ $preview['servings_text'] }}</span> ·
                                        @endif
                                        Porção: <span class="text-rn-ink">{{ $preview['portion_display'] }}</span>
                                    </p>

                                    <table class="mt-1 w-full border-collapse text-[11px]">
                                        <thead>
                                            <tr class="border-b border-rn-border text-right text-[10px] text-rn-muted">
                                                <th scope="col" class="py-1 text-left font-normal sr-only">Nutriente</th>
                                                <th scope="col" class="py-1 font-semibold w-16">{{ $preview['base_label'] }}</th>
                                                <th scope="col" class="py-1 font-semibold w-16">Porção</th>
                                                <th scope="col" class="py-1 font-semibold w-12">%VD*</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-rn-border/60">
                                            @foreach ($preview['rows'] as $row)
                                                <tr>
                                                    <th scope="row" class="py-0.5 text-left font-normal text-rn-ink">{{ $row['label'] }}</th>
                                                    <td class="py-0.5 text-right tabular-nums {{ $row['base'] === '—' ? 'text-rn-muted' : 'text-rn-ink font-medium' }}">{{ $row['base'] }}</td>
                                                    <td class="py-0.5 text-right tabular-nums {{ $row['portion'] === '—' ? 'text-rn-muted' : 'text-rn-ink font-medium' }}">{{ $row['portion'] }}</td>
                                                    <td class="py-0.5 text-right tabular-nums {{ $row['vd'] === '—' ? 'text-rn-muted' : 'text-rn-ink font-medium' }}">{{ $row['vd'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                @if ($preview['ingredients_list'] !== null)
                                    <p class="text-[11px] leading-relaxed text-rn-muted line-clamp-2">
                                        <strong class="text-rn-ink">INGREDIENTES:</strong> {{ $preview['ingredients_list'] }}
                                    </p>
                                @endif

                                @if ($preview['allergens_notice'] !== null)
                                    <p class="text-[11px] font-bold uppercase leading-snug text-rn-ink line-clamp-1">
                                        {{ $preview['allergens_notice'] }}
                                    </p>
                                @endif

                                @if ($preview['footer_meta'] !== null)
                                    <p class="border-t border-rn-border pt-1.5 text-center text-[10px] text-rn-muted">
                                        {{ $preview['footer_meta'] }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        {{-- Resumo, status regulatório e ações --}}
                        <div class="lg:col-span-5 flex h-full flex-col justify-between gap-4">
                            <div class="flex flex-col gap-3">
                                <dl class="grid grid-cols-2 gap-3 rounded-xl border border-rn-border bg-rn-surface-soft/50 p-3.5 text-xs">
                                    <div>
                                        <dt class="text-[11px] text-rn-muted">Formato</dt>
                                        <dd class="mt-0.5 font-medium text-rn-ink">{{ $preview['layout_label'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-rn-muted">Dimensões</dt>
                                        <dd class="mt-0.5 font-medium text-rn-ink">{{ $preview['dimensions_label'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-rn-muted">Porção</dt>
                                        <dd class="mt-0.5 font-medium text-rn-ink">{{ $preview['portion_display'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-rn-muted">Montagem</dt>
                                        <dd class="mt-0.5 font-medium text-rn-ink">
                                            {{ $preview['has_saved_config'] ? 'Personalizada' : 'Padrão inicial' }}
                                        </dd>
                                    </div>
                                </dl>

                                @if ($preview['is_label_ready'])
                                    <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-900">
                                        Pronto para exportação definitiva em PDF conforme RDC 429/2020 e IN 75/2020.
                                    </div>
                                @else
                                    <div class="rounded-xl border border-amber-300 bg-amber-50/90 p-3.5 text-xs text-amber-950">
                                        <p class="font-semibold">Pendências para liberar a rotulagem definitiva</p>

                                        @if ($preview['pending_nutrients'] !== [])
                                            <p class="mt-1.5 text-[11px] text-amber-900/90">
                                                Nutrientes pendentes ({{ count($preview['pending_nutrients']) }}):
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap gap-1">
                                                @foreach ($preview['pending_nutrients'] as $nutrientName)
                                                    <span class="inline-flex items-center rounded-full border border-amber-300/90 bg-white/85 px-2 py-0.5 text-[11px] font-medium text-amber-950">
                                                        {{ $nutrientName }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if ($preview['pending_vd_only'] !== [])
                                            <p class="mt-2 text-[11px] text-amber-900/90">
                                                %VD indisponível: {{ implode(', ', $preview['pending_vd_only']) }}.
                                            </p>
                                        @endif

                                        @if ($preview['other_pending_messages'] !== [])
                                            <ul class="mt-2 list-disc space-y-0.5 pl-4 text-[11px] text-amber-900/90">
                                                @foreach ($preview['other_pending_messages'] as $message)
                                                    <li>{{ $message }}</li>
                                                @endforeach
                                            </ul>
                                        @endif

                                        @if ($preview['pending_count'] === 0)
                                            <p class="mt-1 text-[11px] text-amber-900/90">
                                                Esta execução foi salva em modo rascunho. Revise os dados da receita para gerar a versão definitiva.
                                            </p>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                                @if (! $preview['is_label_ready'] && $preview['recipe_name'] !== null)
                                    <a href="{{ route('recipes.regulatory-pending', ['recipe' => $preview['recipe_id']]) }}"
                                       class="rounded-xl border border-amber-400 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-950 transition-colors hover:bg-amber-100">
                                        Resolver pendências
                                    </a>
                                @endif
                                <a href="{{ route('labels.pdf', ['declaredNutritionCalculation' => $calculation->id]) }}"
                                   class="rounded-xl border border-rn-border px-4 py-2 text-xs font-semibold text-rn-ink transition-colors hover:bg-rn-surface-soft">
                                    Baixar PDF
                                </a>
                                <a href="{{ route('labels.assembly', ['declaredNutritionCalculation' => $calculation->id]) }}"
                                   class="rounded-xl bg-rn-primary px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-rn-primary-hover">
                                    Abrir montagem
                                </a>
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach

            <nav aria-label="Paginação do histórico de rótulos" class="pt-2">
                {{ $calculations->links() }}
            </nav>
        </section>
    @endif
@endsection
