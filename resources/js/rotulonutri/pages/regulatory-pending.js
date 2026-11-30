import { requestJson } from '../api.js';
import { normalizeDecimalInput } from '../decimal.js';
import { clearStageReport } from '../draft.js';

const ORIGINAL_STATUS_META = {
    MISSING_RELATION: { label: 'Ausente na base TACO', tone: 'bg-amber-50 border-amber-300 text-amber-900' },
    NA: { label: 'Não aplicável (NA)', tone: 'bg-slate-100 border-slate-300 text-slate-800' },
    TRACE: { label: 'Traço (Tr)', tone: 'bg-sky-50 border-sky-300 text-sky-900' },
    ABSENT: { label: 'Dado ausente', tone: 'bg-amber-50 border-amber-300 text-amber-900' },
    REEVALUATION: { label: 'Em reavaliação', tone: 'bg-purple-50 border-purple-300 text-purple-900' },
};

const SOURCE_TYPE_OPTIONS = [
    ['MANUFACTURER_SPEC', 'Ficha técnica do fabricante'],
    ['LAB_REPORT', 'Laudo laboratorial'],
    ['TECHNICAL_TABLE', 'Tabela técnica (TBCA / USDA / similar)'],
    ['NORMATIVE_REFERENCE', 'Referência normativa (RDC 429 / IN 75)'],
    ['OPERATIONAL_FORM', 'Formulário técnico operacional'],
];

const ADDED_SUGARS_STATUS_META = {
    AUTHORIZED: { label: 'Autorizada', cls: 'bg-emerald-50 border-emerald-200 text-emerald-800' },
    PENDING_VALIDATION: { label: 'Pendente de validação', cls: 'bg-amber-50 border-amber-300 text-amber-900' },
    NOT_ELIGIBLE: { label: 'Incompleta / bloqueada', cls: 'bg-amber-50 border-amber-300 text-amber-900' },
    MISSING_FORMULATION: { label: 'Não configurada', cls: 'bg-amber-50 border-amber-300 text-amber-900' },
};

export function init() {
    const root = document.getElementById('regulatory-pending-app');
    if (!root) {
        return;
    }

    const recipeId = Number(root.dataset.recipeId);
    const tableUrl = root.dataset.tableUrl || `/receitas/${recipeId}/tabela`;
    const recipeEditUrl = root.dataset.recipeEditUrl || `/receitas/${recipeId}`;

    let diagnostics = null;
    try {
        diagnostics = JSON.parse(root.dataset.diagnostics || 'null');
    } catch {
        diagnostics = null;
    }
    if (!diagnostics) {
        return;
    }

    const feedbackEl = document.getElementById('rp-feedback');
    const registeredByEl = document.getElementById('rp-registered-by');
    const registeredOnEl = document.getElementById('rp-registered-on');
    const changeReasonEl = document.getElementById('rp-change-reason');
    const nutrientsContainer = document.getElementById('rp-nutrients-container');
    const nutrientsCounter = document.getElementById('rp-nutrients-counter');
    const asStatusBadge = document.getElementById('rp-as-status-badge');
    const includeAsCheckbox = document.getElementById('rp-include-added-sugars');
    const asContainer = document.getElementById('rp-added-sugars-container');
    const otherSection = document.getElementById('rp-other-causes-section');
    const otherList = document.getElementById('rp-other-causes-list');
    const saveBtn = document.getElementById('rp-save-recalculate-btn');

    const pendingGroups = Array.isArray(diagnostics.pending_nutrients) ? diagnostics.pending_nutrients : [];
    const nutrientStates = new Map();

    pendingGroups.forEach((group) => {
        (group.items || []).forEach((item) => {
            const key = `${item.position}:${item.nutrient_id}`;
            const cur = item.current_resolution;
            nutrientStates.set(key, {
                position: Number(item.position),
                food_id: Number(item.food_id),
                food_name: item.food_name,
                food_source: item.food_source,
                quantity: item.quantity,
                unit: item.unit,
                nutrient_id: Number(item.nutrient_id),
                nutrient_unit: group.unit,
                original_status: item.original_status,
                suggestion: item.suggestion || null,
                resolution_mode: cur?.resolution_mode || 'RESOLVED_EXACT',
                resolved_amount_per_100g: cur?.resolved_amount_per_100g ?? '',
                source_type: cur?.source_type || 'MANUFACTURER_SPEC',
                source_name: cur?.source_name || '',
                document_reference: cur?.document_reference || '',
                justification: cur?.justification || '',
            });
        });
    });

    const addedSugarsData = diagnostics.added_sugars || { status: 'MISSING_FORMULATION', ingredients: [] };
    const asIngredients = Array.isArray(addedSugarsData.ingredients) ? addedSugarsData.ingredients : [];
    const asStates = new Map();

    asIngredients.forEach((ing) => {
        const saved = ing.saved;
        asStates.set(Number(ing.position), {
            position: Number(ing.position),
            food_id: Number(ing.food_id),
            food_name: ing.food_name,
            food_source: ing.food_source,
            quantity: ing.quantity,
            unit: ing.unit,
            ingredient_type: saved?.ingredient_type || 'SIMPLE',
            classification: saved?.classification || '',
            amount_basis: saved?.amount_basis || 'PER_100G',
            amount_value: saved?.amount_value ?? '',
            exclusion_justification: saved?.exclusion_justification || '',
            conflict_notes: saved?.conflict_notes || '',
            source_type: saved?.source_type || 'MANUFACTURER_SPEC',
            source_name: saved?.source_name || '',
            document_reference: saved?.document_reference || '',
        });
    });

    if (includeAsCheckbox) {
        includeAsCheckbox.checked = addedSugarsData.status !== 'AUTHORIZED';
    }

    function showFeedback(message, tone = 'error') {
        if (!feedbackEl) {
            return;
        }
        feedbackEl.className = 'rounded-xl border px-4 py-3 text-sm ' + (
            tone === 'success'
                ? 'border-emerald-300 bg-emerald-50 text-emerald-900'
                : 'border-rn-danger/30 bg-red-50 text-rn-danger'
        );
        feedbackEl.textContent = message;
        feedbackEl.classList.remove('hidden');
        feedbackEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function updateCounter() {
        if (!nutrientsCounter) {
            return;
        }
        const total = nutrientStates.size;
        if (total === 0) {
            nutrientsCounter.textContent = 'Nenhum nutriente bloqueado na base';
            return;
        }
        let filled = 0;
        nutrientStates.forEach((st) => {
            if (st.resolution_mode === 'RESOLVED_EXACT' && String(st.resolved_amount_per_100g).trim() !== '') {
                filled++;
            }
        });
        nutrientsCounter.textContent = `${filled}/${total} preenchidos`;
    }

    function renderNutrients() {
        if (!nutrientsContainer) {
            return;
        }
        nutrientsContainer.replaceChildren();

        if (pendingGroups.length === 0) {
            const ok = document.createElement('p');
            ok.className = 'text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
            ok.textContent = 'Todos os nutrientes obrigatórios da base (exceto Açúcares Adicionados) já possuem valores exatos para esta receita.';
            nutrientsContainer.appendChild(ok);
            updateCounter();
            return;
        }

        pendingGroups.forEach((group) => {
            const groupBox = document.createElement('div');
            groupBox.className = 'rounded-xl border border-rn-border bg-rn-surface-soft/30 p-4 flex flex-col gap-3';

            const gHead = document.createElement('div');
            gHead.className = 'flex flex-wrap items-center justify-between gap-2';
            const gTitle = document.createElement('h3');
            gTitle.className = 'text-sm font-semibold text-rn-ink';
            gTitle.textContent = `${group.component_name} (${group.unit})`;
            const gCount = document.createElement('span');
            gCount.className = 'text-[11px] font-medium text-rn-muted';
            gCount.textContent = `${group.pending_count} ingrediente(s) pendente(s)`;
            gHead.append(gTitle, gCount);
            groupBox.appendChild(gHead);

            (group.items || []).forEach((item) => {
                const key = `${item.position}:${item.nutrient_id}`;
                const st = nutrientStates.get(key);
                const statusMeta = ORIGINAL_STATUS_META[st.original_status] || {
                    label: st.original_status,
                    tone: 'bg-slate-100 border-slate-300 text-slate-800',
                };

                const card = document.createElement('div');
                card.className = 'rounded-xl border border-rn-border bg-rn-surface p-4 flex flex-col gap-3';

                const top = document.createElement('div');
                top.className = 'flex flex-wrap items-center justify-between gap-2';

                const left = document.createElement('div');
                left.className = 'flex flex-wrap items-center gap-2';
                const ingTitle = document.createElement('p');
                ingTitle.className = 'text-xs font-semibold text-rn-ink';
                ingTitle.textContent = `${st.position}. ${st.food_name}`;
                const ingMeta = document.createElement('span');
                ingMeta.className = 'text-[11px] text-rn-muted';
                ingMeta.textContent = `${st.quantity} ${st.unit} · ${st.food_source}`;
                const badge = document.createElement('span');
                badge.className = `inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold ${statusMeta.tone}`;
                badge.textContent = statusMeta.label;
                left.append(ingTitle, ingMeta, badge);

                const helpers = document.createElement('div');
                helpers.className = 'flex flex-wrap items-center gap-2';

                if (st.original_status === 'NA') {
                    const naBtn = document.createElement('button');
                    naBtn.type = 'button';
                    naBtn.className = 'rounded-lg border border-rn-border-strong/50 bg-rn-surface-soft px-2.5 py-1 text-[11px] font-medium text-rn-primary hover:bg-rn-surface cursor-pointer';
                    naBtn.textContent = `Preencher 0,00 ${st.nutrient_unit} (NA)`;
                    naBtn.addEventListener('click', () => {
                        st.resolution_mode = 'RESOLVED_EXACT';
                        st.resolved_amount_per_100g = '0.00';
                        st.source_type = 'NORMATIVE_REFERENCE';
                        st.source_name = 'Tabela TACO / ANVISA RDC 429/2020';
                        st.document_reference = 'TACO (NA — Não aplicável ao alimento)';
                        st.justification = 'Nutriente classificado como não aplicável (NA) na Tabela TACO para esta matriz alimentar; declarado como 0,00 após revisão técnica.';
                        renderNutrients();
                    });
                    helpers.appendChild(naBtn);
                }

                if (st.suggestion) {
                    const sugBtn = document.createElement('button');
                    sugBtn.type = 'button';
                    sugBtn.className = 'rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-[11px] font-medium text-emerald-900 hover:bg-emerald-100 cursor-pointer';
                    sugBtn.textContent = `Usar referência anterior (${st.suggestion.resolved_amount_per_100g} ${st.nutrient_unit})`;
                    sugBtn.title = `Fonte: ${st.suggestion.source_name} (${st.suggestion.document_reference})`;
                    sugBtn.addEventListener('click', () => {
                        st.resolution_mode = 'RESOLVED_EXACT';
                        st.resolved_amount_per_100g = st.suggestion.resolved_amount_per_100g;
                        st.source_type = st.suggestion.source_type;
                        st.source_name = st.suggestion.source_name;
                        st.document_reference = st.suggestion.document_reference;
                        st.justification = st.suggestion.justification || '';
                        renderNutrients();
                    });
                    helpers.appendChild(sugBtn);
                }

                top.append(left, helpers);
                card.appendChild(top);

                // Linha 1: modo + valor + tipo de evidência
                const row1 = document.createElement('div');
                row1.className = 'grid grid-cols-1 md:grid-cols-3 gap-3';

                const modeWrap = document.createElement('div');
                modeWrap.className = 'flex flex-col gap-1';
                modeWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Decisão técnica</label>';
                const modeSel = document.createElement('select');
                modeSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                modeSel.innerHTML = `
                    <option value="RESOLVED_EXACT">Resolver com valor exato (por 100 g/ml)</option>
                    <option value="KEEP_UNRESOLVED">Manter pendente (continua bloqueado)</option>
                `;
                modeSel.value = st.resolution_mode;
                modeSel.addEventListener('change', (e) => {
                    st.resolution_mode = e.target.value;
                    renderNutrients();
                });
                modeWrap.appendChild(modeSel);

                const valWrap = document.createElement('div');
                valWrap.className = 'flex flex-col gap-1';
                valWrap.innerHTML = `<label class="text-[11px] font-medium text-rn-muted">Valor por 100 g/ml (${st.nutrient_unit}) *</label>`;
                const valInput = document.createElement('input');
                valInput.type = 'text';
                valInput.inputMode = 'decimal';
                valInput.placeholder = 'Ex.: 0,00';
                valInput.value = st.resolved_amount_per_100g;
                valInput.disabled = st.resolution_mode !== 'RESOLVED_EXACT';
                valInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink disabled:opacity-50';
                valInput.addEventListener('input', (e) => {
                    st.resolved_amount_per_100g = e.target.value;
                    updateCounter();
                });
                valWrap.appendChild(valInput);

                const srcTypeWrap = document.createElement('div');
                srcTypeWrap.className = 'flex flex-col gap-1';
                srcTypeWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Tipo de evidência *</label>';
                const srcTypeSel = document.createElement('select');
                srcTypeSel.disabled = st.resolution_mode !== 'RESOLVED_EXACT';
                srcTypeSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink disabled:opacity-50';
                SOURCE_TYPE_OPTIONS.forEach(([val, lbl]) => {
                    const opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = lbl;
                    srcTypeSel.appendChild(opt);
                });
                srcTypeSel.value = st.source_type;
                srcTypeSel.addEventListener('change', (e) => {
                    st.source_type = e.target.value;
                });
                srcTypeWrap.appendChild(srcTypeSel);

                row1.append(modeWrap, valWrap, srcTypeWrap);
                card.appendChild(row1);

                if (st.resolution_mode === 'RESOLVED_EXACT') {
                    const row2 = document.createElement('div');
                    row2.className = 'grid grid-cols-1 md:grid-cols-3 gap-3';

                    const srcNameWrap = document.createElement('div');
                    srcNameWrap.className = 'flex flex-col gap-1';
                    srcNameWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Nome da fonte *</label>';
                    const srcNameInput = document.createElement('input');
                    srcNameInput.type = 'text';
                    srcNameInput.placeholder = 'Ex.: TBCA / Ficha Técnica Fornecedor';
                    srcNameInput.value = st.source_name;
                    srcNameInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                    srcNameInput.addEventListener('input', (e) => {
                        st.source_name = e.target.value;
                    });
                    srcNameWrap.appendChild(srcNameInput);

                    const docRefWrap = document.createElement('div');
                    docRefWrap.className = 'flex flex-col gap-1';
                    docRefWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Referência documental *</label>';
                    const docRefInput = document.createElement('input');
                    docRefInput.type = 'text';
                    docRefInput.placeholder = 'Ex.: Laudo #2026-01 ou código TBCA';
                    docRefInput.value = st.document_reference;
                    docRefInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                    docRefInput.addEventListener('input', (e) => {
                        st.document_reference = e.target.value;
                    });
                    docRefWrap.appendChild(docRefInput);

                    const needsJust = st.original_status !== 'MISSING_RELATION';
                    const justWrap = document.createElement('div');
                    justWrap.className = 'flex flex-col gap-1';
                    justWrap.innerHTML = `<label class="text-[11px] font-medium text-rn-muted">Justificativa técnica ${needsJust ? '*' : '(obrigatória se 0)'}</label>`;
                    const justInput = document.createElement('input');
                    justInput.type = 'text';
                    justInput.placeholder = 'Ex.: Ausência natural / ficha técnica do lote';
                    justInput.value = st.justification;
                    justInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                    justInput.addEventListener('input', (e) => {
                        st.justification = e.target.value;
                    });
                    justWrap.appendChild(justInput);

                    row2.append(srcNameWrap, docRefWrap, justWrap);
                    card.appendChild(row2);
                }

                groupBox.appendChild(card);
            });

            nutrientsContainer.appendChild(groupBox);
        });

        updateCounter();
    }

    function renderAddedSugars() {
        const meta = ADDED_SUGARS_STATUS_META[addedSugarsData.status] || ADDED_SUGARS_STATUS_META.MISSING_FORMULATION;
        if (asStatusBadge) {
            asStatusBadge.className = `inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${meta.cls}`;
            asStatusBadge.textContent = addedSugarsData.latest_version_number
                ? `${meta.label} (v${addedSugarsData.latest_version_number})`
                : meta.label;
        }

        if (!asContainer) {
            return;
        }
        asContainer.replaceChildren();

        const enabled = Boolean(includeAsCheckbox?.checked);
        asContainer.classList.toggle('opacity-60', !enabled);

        asIngredients.forEach((ing) => {
            const st = asStates.get(Number(ing.position));
            const card = document.createElement('div');
            card.className = 'rounded-xl border border-rn-border p-4 flex flex-col gap-3';

            const head = document.createElement('div');
            head.className = 'flex flex-wrap items-center justify-between gap-2';
            const title = document.createElement('p');
            title.className = 'text-xs font-semibold text-rn-ink';
            title.textContent = `${st.position}. ${st.food_name}`;
            const qty = document.createElement('span');
            qty.className = 'text-[11px] text-rn-muted';
            qty.textContent = `${st.quantity} ${st.unit} · ${st.food_source}`;
            head.append(title, qty);

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-1 md:grid-cols-3 gap-3';

            const typeWrap = document.createElement('div');
            typeWrap.className = 'flex flex-col gap-1';
            typeWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Tipo do ingrediente</label>';
            const typeSel = document.createElement('select');
            typeSel.disabled = !enabled;
            typeSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            typeSel.innerHTML = `
                <option value="SIMPLE">Ingrediente simples</option>
                <option value="COMPOUND_INDUSTRIALIZED">Ingrediente composto / industrializado</option>
            `;
            typeSel.value = st.ingredient_type;
            typeSel.addEventListener('change', (e) => {
                st.ingredient_type = e.target.value;
            });
            typeWrap.appendChild(typeSel);

            const classWrap = document.createElement('div');
            classWrap.className = 'flex flex-col gap-1';
            classWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Classificação (açúcares adicionados) *</label>';
            const classSel = document.createElement('select');
            classSel.disabled = !enabled;
            classSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            classSel.innerHTML = `
                <option value="">Selecione a classificação...</option>
                <option value="INCLUDED">Incluído (aporta açúcar adicionado)</option>
                <option value="EXCLUDED_NORMATIVE">Excluído normativamente (0 g adicionado)</option>
                <option value="MISSING">Dado ausente (bloqueia prontidão)</option>
            `;
            classSel.value = st.classification;
            classSel.addEventListener('change', (e) => {
                st.classification = e.target.value;
                if (st.classification === 'INCLUDED' && !st.source_name) {
                    st.source_type = 'MANUFACTURER_SPEC';
                } else if (st.classification === 'EXCLUDED_NORMATIVE' && !st.source_name) {
                    st.source_type = 'NORMATIVE_REFERENCE';
                }
                renderAddedSugars();
            });
            classWrap.appendChild(classSel);

            const dynWrap = document.createElement('div');
            dynWrap.className = 'flex flex-col gap-1';
            if (st.classification === 'INCLUDED') {
                dynWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Teor de açúcares adicionados (g) *</label>';
                const rowInputs = document.createElement('div');
                rowInputs.className = 'flex gap-2';
                const basisSel = document.createElement('select');
                basisSel.disabled = !enabled;
                basisSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2 py-1.5 text-xs text-rn-ink';
                basisSel.innerHTML = `
                    <option value="PER_100G">g / 100 g</option>
                    <option value="DIRECT_BATCH_GRAMS">g no lote</option>
                `;
                basisSel.value = st.amount_basis;
                basisSel.addEventListener('change', (e) => {
                    st.amount_basis = e.target.value;
                });
                const valInput = document.createElement('input');
                valInput.type = 'text';
                valInput.inputMode = 'decimal';
                valInput.disabled = !enabled;
                valInput.placeholder = 'Ex.: 45';
                valInput.value = st.amount_value;
                valInput.className = 'w-24 rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                valInput.addEventListener('input', (e) => {
                    st.amount_value = e.target.value;
                });
                rowInputs.append(basisSel, valInput);
                dynWrap.appendChild(rowInputs);
            } else if (st.classification === 'EXCLUDED_NORMATIVE') {
                dynWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Justificativa de exclusão *</label>';
                const justInput = document.createElement('input');
                justInput.type = 'text';
                justInput.disabled = !enabled;
                justInput.placeholder = 'Ex.: Ingrediente sem açúcares adicionados (RDC 429/2020)';
                justInput.value = st.exclusion_justification;
                justInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                justInput.addEventListener('input', (e) => {
                    st.exclusion_justification = e.target.value;
                });
                dynWrap.appendChild(justInput);
            } else if (st.classification === '') {
                dynWrap.innerHTML = '<p class="text-[11px] text-amber-800 pt-4">Escolha se o ingrediente aporta ou não açúcar adicionado.</p>';
            }

            grid.append(typeWrap, classWrap, dynWrap);
            card.append(head, grid);
            asContainer.appendChild(card);
        });
    }

    function renderOtherCauses() {
        const others = Array.isArray(diagnostics.other_readiness_causes) ? diagnostics.other_readiness_causes : [];
        if (others.length === 0 || !otherSection || !otherList) {
            return;
        }
        otherSection.classList.remove('hidden');
        otherList.replaceChildren();
        others.forEach((c) => {
            const li = document.createElement('li');
            li.textContent = c.detail || c.code;
            otherList.appendChild(li);
        });
    }

    if (includeAsCheckbox) {
        includeAsCheckbox.addEventListener('change', renderAddedSugars);
    }

    if (saveBtn) {
        saveBtn.addEventListener('click', async () => {
            feedbackEl?.classList.add('hidden');
            const registeredBy = String(registeredByEl?.value ?? '').trim() || 'Responsável Técnico';
            const registeredOn = String(registeredOnEl?.value ?? '').trim();
            const changeReason = String(changeReasonEl?.value ?? '').trim()
                || (diagnostics.latest_resolution ? 'Atualização de resoluções técnicas' : null);

            saveBtn.disabled = true;
            const originalBtnText = saveBtn.textContent;
            saveBtn.textContent = 'Salvando e validando...';

            try {
                // 1. Salvar e autorizar resoluções técnicas de nutrientes (se houver pendentes)
                if (nutrientStates.size > 0) {
                    const itemsPayload = [];
                    for (const st of nutrientStates.values()) {
                        const isResolved = st.resolution_mode === 'RESOLVED_EXACT';
                        const normAmount = isResolved ? normalizeDecimalInput(st.resolved_amount_per_100g) : null;
                        if (isResolved && (normAmount === null || normAmount === '')) {
                            showFeedback(`Informe o valor numérico por 100 g/ml para "${st.food_name}" ou marque como pendente.`);
                            return;
                        }
                        itemsPayload.push({
                            position: st.position,
                            food_id: st.food_id,
                            nutrient_id: st.nutrient_id,
                            resolution_mode: st.resolution_mode,
                            resolved_amount_per_100g: isResolved ? normAmount : null,
                            source_type: isResolved ? st.source_type : null,
                            source_name: isResolved ? st.source_name.trim() : null,
                            document_reference: isResolved ? st.document_reference.trim() : null,
                            justification: st.justification.trim() || null,
                            recorded_by: registeredBy,
                            recorded_on: registeredOn,
                        });
                    }

                    const resCreate = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/nutrient-resolutions`, {
                        method: 'POST',
                        body: {
                            normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                            normative_version: '2020.1',
                            registered_by: registeredBy,
                            registered_on: registeredOn,
                            change_reason: changeReason,
                            items: itemsPayload,
                        },
                    });

                    if (!resCreate.ok) {
                        const firstErr = resCreate.error?.fields?.[0]?.message || resCreate.error?.message;
                        showFeedback(firstErr || 'Erro ao salvar resoluções técnicas de nutrientes.');
                        return;
                    }

                    const versions = resCreate.data?.data?.versions || [];
                    const createdVersion = versions[versions.length - 1];
                    if (!createdVersion?.id) {
                        showFeedback('Resolução salva, mas não foi possível localizar a versão criada.');
                        return;
                    }

                    const scope = `recipe:${recipeId}/nutrient-resolution:v${createdVersion.version_number}`;
                    const valRes = await requestJson(`/api/nutrient-resolution-versions/${encodeURIComponent(createdVersion.id)}/validations`, {
                        method: 'POST',
                        body: {
                            decision_status: 'AUTHORIZED',
                            normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                            normative_version: '2020.1',
                            evidence_type: 'DOCUMENT',
                            evidence_reference: `VAL-NR-R${recipeId}-V${createdVersion.version_number}`,
                            evidence_source: 'Revisão Técnica de Pendências Regulatórias',
                            evidence_version: '2020.1',
                            evidence_scope: scope,
                            validated_by: registeredBy,
                            validated_on: registeredOn,
                            notes: 'Validação técnica das resoluções de nutrientes da receita.',
                        },
                    });

                    if (!valRes.ok) {
                        const firstErr = valRes.error?.fields?.[0]?.message || valRes.error?.message;
                        showFeedback(`Resolução v${createdVersion.version_number} salva, mas falha na validação: ${firstErr}`);
                        return;
                    }
                }

                // 2. Salvar e autorizar açúcares adicionados se marcado
                if (includeAsCheckbox?.checked && asStates.size > 0) {
                    const asPayload = [];
                    for (const st of asStates.values()) {
                        if (!st.classification) {
                            showFeedback(`Selecione a classificação de açúcares adicionados para "${st.food_name}".`);
                            return;
                        }
                        const isIncluded = st.classification === 'INCLUDED';
                        const normVal = isIncluded ? normalizeDecimalInput(st.amount_value) : null;
                        if (isIncluded && (normVal === null || normVal === '')) {
                            showFeedback(`Informe o teor de açúcares adicionados (g) para "${st.food_name}".`);
                            return;
                        }
                        if (st.classification === 'EXCLUDED_NORMATIVE' && st.exclusion_justification.trim() === '') {
                            showFeedback(`Informe a justificativa técnica de exclusão de açúcares adicionados para "${st.food_name}".`);
                            return;
                        }
                        const evidences = st.classification === 'MISSING'
                            ? []
                            : [{
                                source_type: st.source_type || (isIncluded ? 'MANUFACTURER_SPEC' : 'NORMATIVE_REFERENCE'),
                                source_name: st.source_name.trim() || (isIncluded ? 'Ficha técnica / rótulo do fabricante' : 'ANVISA RDC 429/2020'),
                                document_reference: st.document_reference.trim() || (isIncluded ? 'Rótulo / Especificação do ingrediente' : 'RDC 429/2020 Art. 3º e Art. 7º'),
                                reported_amount_basis: isIncluded ? st.amount_basis : null,
                                reported_amount_value: isIncluded ? normVal : null,
                                reported_amount_unit: isIncluded ? 'g' : null,
                                only_total_sugars_reported: false,
                                recorded_by: registeredBy,
                                recorded_on: registeredOn,
                            }];

                        asPayload.push({
                            position: st.position,
                            food_id: st.food_id,
                            ingredient_type: st.ingredient_type,
                            classification: st.classification,
                            amount_basis: isIncluded ? st.amount_basis : null,
                            amount_value: isIncluded ? normVal : null,
                            amount_unit: isIncluded ? 'g' : null,
                            exclusion_justification: st.classification === 'EXCLUDED_NORMATIVE' ? st.exclusion_justification.trim() : null,
                            conflict_notes: st.classification === 'CONFLICTING' ? st.conflict_notes.trim() : null,
                            evidences,
                        });
                    }

                    const formRes = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/added-sugars-formulations`, {
                        method: 'POST',
                        body: {
                            normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                            normative_version: '2020.1',
                            registered_by: registeredBy,
                            registered_on: registeredOn,
                            change_reason: addedSugarsData.has_existing ? (changeReason || 'Atualização via pendências regulatórias') : null,
                            ingredients: asPayload,
                        },
                    });

                    if (!formRes.ok) {
                        const firstErr = formRes.error?.fields?.[0]?.message || formRes.error?.message;
                        showFeedback(firstErr || 'Erro ao salvar formulação de açúcares adicionados.');
                        return;
                    }

                    const asVersions = formRes.data?.data?.versions || [];
                    const createdAs = asVersions[asVersions.length - 1];
                    if (createdAs?.id) {
                        const asScope = `recipe:${recipeId}/added-sugars-formulation:v${createdAs.version_number}`;
                        const asValRes = await requestJson(`/api/added-sugars-formulation-versions/${encodeURIComponent(createdAs.id)}/validations`, {
                            method: 'POST',
                            body: {
                                decision_status: 'AUTHORIZED',
                                normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                                normative_version: '2020.1',
                                evidence_type: 'DOCUMENT',
                                evidence_reference: `VAL-AS-R${recipeId}-V${createdAs.version_number}`,
                                evidence_source: 'Revisão Técnica da Formulação',
                                evidence_version: '2020.1',
                                evidence_scope: asScope,
                                validated_by: registeredBy,
                                validated_on: registeredOn,
                                notes: 'Validação técnica registrada na central de pendências.',
                            },
                        });
                        if (!asValRes.ok) {
                            const firstErr = asValRes.error?.fields?.[0]?.message || asValRes.error?.message;
                            showFeedback(`Açúcares adicionados salvos, mas falha na validação: ${firstErr}`);
                            return;
                        }
                    }
                }

                // 3. Recalcular tabela nutricional automaticamente se possível
                if (diagnostics.can_recalculate_directly) {
                    saveBtn.textContent = 'Recalculando tabela nutricional...';
                    const recalcRes = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/recalculate-declared-table`, {
                        method: 'POST',
                    });

                    if (!recalcRes.ok) {
                        const firstErr = recalcRes.error?.fields?.[0]?.message || recalcRes.error?.message;
                        showFeedback(`Resoluções salvas e autorizadas, mas não foi possível recalcular automaticamente: ${firstErr}`);
                        return;
                    }

                    clearStageReport();
                    showFeedback('Resoluções autorizadas e tabela nutricional recalculada com sucesso! Redirecionando...', 'success');
                    setTimeout(() => {
                        window.location.assign(tableUrl);
                    }, 700);
                    return;
                }

                clearStageReport();
                showFeedback('Resoluções técnicas autorizadas com sucesso! Redirecionando para a receita...', 'success');
                setTimeout(() => {
                    window.location.assign(recipeEditUrl);
                }, 800);
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = originalBtnText;
            }
        });
    }

    renderNutrients();
    renderAddedSugars();
    renderOtherCauses();
}
