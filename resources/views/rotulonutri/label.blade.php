@extends('layouts.rotulonutri')

@section('title', 'Montagem do Rótulo — RótuloNutri')
@section('page', 'label')
@section('heading', 'Montagem do Rótulo')
@section('subheading', 'Base de dados: Tabela TACO · RDC 429/2020 e IN 75/2020')

@section('stepper')
    <x-rotulonutri.stepper
        :current="3"
        :recipeUrl="route('recipes.edit', ['recipe' => $declaredCalculation->source_recipe_id])"
        :tableUrl="route('recipes.table', ['recipe' => $declaredCalculation->source_recipe_id])"
        :labelUrl="route('labels.assembly', ['declaredNutritionCalculation' => $declaredCalculation->id])" />
@endsection

@section('content')
<div id="label-app"
     data-declared-id="{{ $declaredCalculation->id }}"
     data-pdf-url="{{ route('labels.pdf', ['declaredNutritionCalculation' => $declaredCalculation->id]) }}"
     data-regulatory-pending-url="{{ route('recipes.regulatory-pending', ['recipe' => $declaredCalculation->source_recipe_id]) }}"
     data-portion-value="{{ $declaredCalculation->portion_value }}"
     data-portion-unit="{{ $declaredCalculation->portion_unit }}"
     data-initial-config='@json($labelConfig)'
     class="flex flex-col gap-6">

    <div id="label-readiness-banner"
         class="hidden rounded-xl border border-rn-border bg-rn-surface-soft px-4 py-3 text-xs text-rn-ink"
         role="status">
    </div>

    <div id="label-save-feedback"
         class="hidden rounded-xl border px-4 py-3 text-xs"
         role="status">
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 items-start">
        {{-- Pré-visualização do rótulo --}}
        <section aria-labelledby="label-preview-heading"
                 class="lg:col-span-3 bg-rn-surface-soft border border-rn-border rounded-2xl p-6 flex justify-center">
            <h2 id="label-preview-heading" class="sr-only">Pré-visualização do rótulo</h2>

            <div class="w-full max-w-md bg-white border border-rn-border rounded-xl p-6 shadow-xs flex flex-col gap-4">
                <p data-preview-product-name class="text-xl font-bold text-center text-rn-ink">{{ $labelConfig['product_name'] }}</p>

                <p data-preview-sale-denomination
                   class="{{ empty($labelConfig['sale_denomination']) ? 'hidden' : '' }} text-xs text-rn-ink">
                    Denominação de venda: {{ $labelConfig['sale_denomination'] }}
                </p>

                <x-rotulonutri.nutrition-table
                    :baseLabel="$declaredCalculation->source_yield_unit === 'ml' ? '100 ml' : '100 g'"
                    :servingsPerPackageText="$labelConfig['servings_per_package_text'] ?: '—'"
                    :compact="false"
                    data-label-table-background
                    style="background-color: {{ $labelConfig['transparent_nutrition_table'] ? 'transparent' : '#fff' }}" />

                <p data-preview-ingredients
                   class="{{ empty($labelConfig['ingredients_list']) ? 'hidden' : '' }} text-xs text-rn-muted leading-relaxed text-justify">
                    <strong class="text-rn-ink">INGREDIENTES:</strong> {{ $labelConfig['ingredients_list'] }}
                </p>

                <p data-preview-allergens
                   class="{{ empty($labelConfig['allergens_notice']) ? 'hidden' : '' }} text-xs font-bold uppercase text-rn-ink leading-relaxed text-justify">
                    {{ $labelConfig['allergens_notice'] }}
                </p>

                <div class="text-xs text-rn-muted leading-relaxed">
                    <p data-preview-legal-name class="{{ empty($labelConfig['legal_name']) ? 'hidden' : '' }}">Razão social: {{ $labelConfig['legal_name'] }}</p>
                    <p data-preview-taxpayer-document class="{{ empty($labelConfig['taxpayer_document']) ? 'hidden' : '' }}">CPF/CNPJ: {{ $labelConfig['taxpayer_document'] }}</p>
                    <p data-preview-business-address class="{{ empty($labelConfig['business_address']) ? 'hidden' : '' }}">Endereço: {{ $labelConfig['business_address'] }}</p>
                </div>

                <p data-preview-footer class="text-[11px] text-rn-muted text-center">
                    {{ collect([
                        !empty($labelConfig['batch_code']) ? 'Lote: '.$labelConfig['batch_code'] : null,
                        !empty($labelConfig['expiry_date']) ? 'Validade: '.$labelConfig['expiry_date'] : null,
                        $labelConfig['net_weight_label'] ?: null,
                        $labelConfig['manufacturer_contact'] ?: null,
                    ])->filter()->implode(' · ') ?: 'Lote, validade, peso líquido e contato são opcionais.' }}
                </p>

                <p data-preview-conservation
                   class="{{ empty($labelConfig['conservation_instructions']) ? 'hidden' : '' }} text-xs text-rn-muted leading-relaxed">
                    Conservação: {{ $labelConfig['conservation_instructions'] }}
                </p>
            </div>
        </section>

        {{-- Painel "Arquivo para impressão e dados do rótulo" --}}
        <aside aria-labelledby="print-file-heading"
               class="lg:col-span-2 bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
            <h2 id="print-file-heading" class="text-base font-semibold text-rn-ink">Arquivo para impressão</h2>

            <div class="flex flex-col gap-1">
                <label for="label-product-name" class="text-xs font-medium text-rn-ink">Nome do produto *</label>
                <input id="label-product-name" type="text" value="{{ $labelConfig['product_name'] }}"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-sale-denomination" class="text-xs font-medium text-rn-ink">Denominação de venda (opcional)</label>
                <input id="label-sale-denomination" type="text" value="{{ $labelConfig['sale_denomination'] }}"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-ingredients-list" class="text-xs font-medium text-rn-ink">Lista de ingredientes (ordem decrescente)</label>
                <textarea id="label-ingredients-list" rows="3"
                          class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">{{ $labelConfig['ingredients_list'] }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label for="label-legal-name" class="text-xs font-medium text-rn-ink">Razão social (opcional)</label>
                    <input id="label-legal-name" type="text" value="{{ $labelConfig['legal_name'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-taxpayer-document" class="text-xs font-medium text-rn-ink">CPF/CNPJ (opcional)</label>
                    <input id="label-taxpayer-document" type="text" value="{{ $labelConfig['taxpayer_document'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-business-address" class="text-xs font-medium text-rn-ink">Endereço (opcional)</label>
                <textarea id="label-business-address" rows="2"
                          class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">{{ $labelConfig['business_address'] }}</textarea>
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-allergens-notice" class="text-xs font-medium text-rn-ink">Alergênicos / Glúten / Lactose</label>
                <input id="label-allergens-notice" type="text" value="{{ $labelConfig['allergens_notice'] }}"
                       placeholder="Ex.: ALÉRGICOS: CONTÉM TRIGO E LEITE. CONTÉM GLÚTEN."
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label for="label-servings-text" class="text-xs font-medium text-rn-ink">Porções / embalagem *</label>
                    <input id="label-servings-text" type="text" value="{{ $labelConfig['servings_per_package_text'] }}"
                           placeholder="Ex.: Cerca de 8"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                    <p id="label-servings-hint" class="hidden text-[11px] text-amber-800">
                        Informe as porções por embalagem (ou digite o peso líquido ao lado para calcular).
                    </p>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-net-weight" class="text-xs font-medium text-rn-ink">Peso líquido</label>
                    <input id="label-net-weight" type="text" value="{{ $labelConfig['net_weight_label'] }}"
                           placeholder="Ex.: Peso líquido: 400 g"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label for="label-batch-code" class="text-xs font-medium text-rn-ink">Lote</label>
                    <input id="label-batch-code" type="text" value="{{ $labelConfig['batch_code'] }}"
                           placeholder="Ex.: L2026-01"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-expiry-date" class="text-xs font-medium text-rn-ink">Validade</label>
                    <input id="label-expiry-date" type="text" value="{{ $labelConfig['expiry_date'] }}"
                           placeholder="Ex.: 12/2027"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-contact" class="text-xs font-medium text-rn-ink">Contato / Fabricante (SAC)</label>
                <input id="label-contact" type="text" value="{{ $labelConfig['manufacturer_contact'] }}"
                       placeholder="Ex.: SAC: (67) 99999-0000 · CNPJ 00.000.000/0001-00"
                       class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
            </div>

            <div class="flex flex-col gap-1">
                <label for="label-conservation-instructions" class="text-xs font-medium text-rn-ink">Instruções de conservação (opcional)</label>
                <textarea id="label-conservation-instructions" rows="2"
                          class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">{{ $labelConfig['conservation_instructions'] }}</textarea>
            </div>

            <label for="label-transparent-nutrition-table" class="flex items-start gap-2 rounded-xl border border-rn-border p-3 text-xs text-rn-ink">
                <input id="label-transparent-nutrition-table" type="checkbox" value="1"
                       @checked($labelConfig['transparent_nutrition_table'])
                       class="mt-0.5 rounded border-rn-border-strong text-rn-primary focus:ring-rn-primary">
                <span>Sem fundo na informação nutricional</span>
            </label>

            <div class="grid grid-cols-2 gap-3 border-t border-rn-border pt-3">
                <div class="flex flex-col gap-1">
                    <label for="label-layout-model" class="text-xs font-medium text-rn-ink">Modelo</label>
                    <select id="label-layout-model"
                            class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                        <option value="VERTICAL" @selected($labelConfig['layout_model'] === 'VERTICAL')>Vertical (padrão)</option>
                        <option value="HORIZONTAL" @selected($labelConfig['layout_model'] === 'HORIZONTAL')>Horizontal</option>
                        <option value="LINEAR" @selected($labelConfig['layout_model'] === 'LINEAR')>Linear</option>
                    </select>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-font-size" class="text-xs font-medium text-rn-ink">Fonte (pt)</label>
                    <input id="label-font-size" type="number" min="6" max="24" value="{{ $labelConfig['font_size_pt'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label for="label-width-cm" class="text-xs font-medium text-rn-ink">Tamanho do rótulo — Largura (cm)</label>
                    <input id="label-width-cm" type="number" step="0.5" min="3" max="50" value="{{ (float) $labelConfig['label_width_cm'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-height-cm" class="text-xs font-medium text-rn-ink">Altura (cm)</label>
                    <input id="label-height-cm" type="number" step="0.5" min="3" max="50" value="{{ (float) $labelConfig['label_height_cm'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <span class="text-xs font-medium text-rn-ink">Formato</span>
                    <div class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">PDF</div>
                </div>
                <div class="flex flex-col gap-1">
                    <label for="label-file-name" class="text-xs font-medium text-rn-ink">Nome do arquivo</label>
                    <input id="label-file-name" type="text" value="{{ $labelConfig['file_name'] }}"
                           class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                </div>
            </div>

            <div class="flex flex-col gap-2 pt-1">
                <button type="button"
                        id="save-label-config-btn"
                        class="w-full rounded-xl border border-rn-border-strong text-rn-primary hover:bg-rn-surface-soft text-xs font-semibold py-2.5 transition-colors cursor-pointer">
                    Salvar configuração do rótulo
                </button>

                <button type="button"
                        id="download-pdf-btn"
                        class="w-full rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-sm font-semibold py-2.5 transition-colors cursor-pointer">
                    Baixar PDF
                </button>

                <a href="{{ route('recipes.edit', ['recipe' => $declaredCalculation->source_recipe_id]) }}"
                   class="w-full text-center rounded-xl border border-rn-border text-rn-ink hover:bg-rn-surface-soft text-xs font-semibold py-2.5 transition-colors">
                    Editar informações
                </a>
            </div>
        </aside>
    </div>
</div>
@endsection
