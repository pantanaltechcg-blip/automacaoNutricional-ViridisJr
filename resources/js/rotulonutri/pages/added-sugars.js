import { requestJson } from '../api.js';
import { normalizeDecimalInput } from '../decimal.js';
import { clearStageReport } from '../draft.js';

export function init() {
    const root = document.getElementById('added-sugars-app');
    if (!root) {
        return;
    }

    const recipeId = Number(root.dataset.recipeId);
    const hasExisting = root.dataset.hasExisting === '1';
    const tableUrl = root.dataset.tableUrl || `/receitas/${recipeId}/tabela`;
    const recipeEditUrl = root.dataset.recipeEditUrl || `/receitas/${recipeId}`;
    const feedbackEl = document.getElementById('added-sugars-feedback');
    const container = document.getElementById('as-ingredients-container');
    const saveBtn = document.getElementById('as-save-and-validate-btn');
    const registeredByEl = document.getElementById('as-registered-by');
    const registeredOnEl = document.getElementById('as-registered-on');
    const changeReasonEl = document.getElementById('as-change-reason');

    let ingredients = [];
    try {
        ingredients = JSON.parse(root.dataset.ingredients || '[]');
    } catch {
        ingredients = [];
    }

    const stateByPosition = new Map();

    ingredients.forEach((ing) => {
        stateByPosition.set(Number(ing.position), {
            position: Number(ing.position),
            food_id: Number(ing.food_id),
            food_name: ing.food_name,
            quantity: ing.quantity,
            ingredient_type: 'SIMPLE',
            classification: '',
            amount_basis: 'PER_100G',
            amount_value: '',
            exclusion_justification: '',
            conflict_notes: '',
            source_type: 'MANUFACTURER_SPEC',
            source_name: '',
            document_reference: '',
        });
    });

    function showFeedback(message, tone = 'error') {
        feedbackEl.className = 'rounded-xl border px-4 py-3 text-sm ' + (
            tone === 'success'
                ? 'border-rn-border-strong/40 bg-rn-surface-soft text-rn-ink'
                : 'border-rn-danger/30 bg-red-50 text-rn-danger'
        );
        feedbackEl.textContent = message;
        feedbackEl.classList.remove('hidden');
    }

    function renderRows() {
        container.replaceChildren();

        if (ingredients.length === 0) {
            const p = document.createElement('p');
            p.className = 'text-xs text-rn-muted';
            p.textContent = 'Esta receita ainda não possui ingredientes.';
            container.appendChild(p);
            return;
        }

        ingredients.forEach((ing) => {
            const st = stateByPosition.get(Number(ing.position));
            const card = document.createElement('div');
            card.className = 'rounded-xl border border-rn-border p-4 flex flex-col gap-3';

            const header = document.createElement('div');
            header.className = 'flex flex-wrap items-center justify-between gap-2';
            const title = document.createElement('p');
            title.className = 'text-sm font-semibold text-rn-ink';
            title.textContent = `${ing.position}. ${ing.food_name}`;
            const qty = document.createElement('span');
            qty.className = 'text-xs text-rn-muted';
            qty.textContent = `${ing.quantity} ${ing.unit} · ${ing.food_source}`;
            header.append(title, qty);

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-1 md:grid-cols-3 gap-3';

            // Tipo de ingrediente
            const typeWrap = document.createElement('div');
            typeWrap.className = 'flex flex-col gap-1';
            typeWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Tipo do ingrediente</label>';
            const typeSel = document.createElement('select');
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

            // Classificação
            const classWrap = document.createElement('div');
            classWrap.className = 'flex flex-col gap-1';
            classWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Classificação (açúcares adicionados)</label>';
            const classSel = document.createElement('select');
            classSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            classSel.innerHTML = `
                <option value="">Selecione a classificação...</option>
                <option value="INCLUDED">Incluído (aporta açúcar adicionado)</option>
                <option value="EXCLUDED_NORMATIVE">Excluído normativamente (0 g adicionado)</option>
                <option value="MISSING">Dado ausente (bloqueia prontidão)</option>
                <option value="CONFLICTING">Evidências conflitantes</option>
            `;
            classSel.value = st.classification;
            classSel.addEventListener('change', (e) => {
                st.classification = e.target.value;
                if (st.classification === 'INCLUDED' && st.source_type === 'NORMATIVE_REFERENCE') {
                    st.source_type = 'MANUFACTURER_SPEC';
                    st.source_name = 'Ficha técnica do fornecedor';
                    st.document_reference = 'Laudo / Especificação técnica';
                }
                renderRows();
            });
            classWrap.appendChild(classSel);

            // Base (somente se INCLUDED)
            const dynamicWrap = document.createElement('div');
            dynamicWrap.className = 'flex flex-col gap-1';
            if (st.classification === 'INCLUDED') {
                dynamicWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Teor de açúcares adicionados (g)</label>';
                const rowInputs = document.createElement('div');
                rowInputs.className = 'flex gap-2';

                const basisSel = document.createElement('select');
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
                valInput.placeholder = 'Ex.: 100';
                valInput.value = st.amount_value;
                valInput.className = 'w-24 rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                valInput.addEventListener('input', (e) => {
                    st.amount_value = e.target.value;
                });

                rowInputs.append(basisSel, valInput);
                dynamicWrap.appendChild(rowInputs);
            } else if (st.classification === 'EXCLUDED_NORMATIVE') {
                dynamicWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Justificativa de exclusão *</label>';
                const justInput = document.createElement('input');
                justInput.type = 'text';
                justInput.placeholder = 'Ex.: Ingrediente sem açúcares adicionados (RDC 429/2020)';
                justInput.value = st.exclusion_justification;
                justInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                justInput.addEventListener('input', (e) => {
                    st.exclusion_justification = e.target.value;
                });
                dynamicWrap.appendChild(justInput);
            } else if (st.classification === '') {
                dynamicWrap.innerHTML = '<p class="text-[11px] text-amber-800 pt-4">Escolha se o ingrediente aporta ou não açúcar adicionado.</p>';
            } else if (st.classification === 'CONFLICTING') {
                dynamicWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Notas do conflito *</label>';
                const confInput = document.createElement('input');
                confInput.type = 'text';
                confInput.value = st.conflict_notes;
                confInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
                confInput.addEventListener('input', (e) => {
                    st.conflict_notes = e.target.value;
                });
                dynamicWrap.appendChild(confInput);
            }

            grid.append(typeWrap, classWrap, dynamicWrap);

            // Evidência documental
            const evGrid = document.createElement('div');
            evGrid.className = 'grid grid-cols-1 md:grid-cols-3 gap-3 border-t border-rn-border/60 pt-2.5';

            const srcTypeWrap = document.createElement('div');
            srcTypeWrap.className = 'flex flex-col gap-1';
            srcTypeWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Tipo de evidência</label>';
            const srcTypeSel = document.createElement('select');
            srcTypeSel.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            srcTypeSel.innerHTML = `
                <option value="NORMATIVE_REFERENCE">Referência normativa</option>
                <option value="MANUFACTURER_SPEC">Ficha técnica do fabricante</option>
                <option value="LAB_REPORT">Laudo laboratorial</option>
                <option value="TECHNICAL_TABLE">Tabela técnica</option>
                <option value="OPERATIONAL_FORM">Formulário operacional</option>
            `;
            srcTypeSel.value = st.source_type;
            srcTypeSel.addEventListener('change', (e) => {
                st.source_type = e.target.value;
            });
            srcTypeWrap.appendChild(srcTypeSel);

            const srcNameWrap = document.createElement('div');
            srcNameWrap.className = 'flex flex-col gap-1';
            srcNameWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Nome da fonte</label>';
            const srcNameInput = document.createElement('input');
            srcNameInput.type = 'text';
            srcNameInput.value = st.source_name;
            srcNameInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            srcNameInput.addEventListener('input', (e) => {
                st.source_name = e.target.value;
            });
            srcNameWrap.appendChild(srcNameInput);

            const docRefWrap = document.createElement('div');
            docRefWrap.className = 'flex flex-col gap-1';
            docRefWrap.innerHTML = '<label class="text-[11px] font-medium text-rn-muted">Referência do documento</label>';
            const docRefInput = document.createElement('input');
            docRefInput.type = 'text';
            docRefInput.value = st.document_reference;
            docRefInput.className = 'rounded-lg bg-rn-input border border-rn-border px-2.5 py-1.5 text-xs text-rn-ink';
            docRefInput.addEventListener('input', (e) => {
                st.document_reference = e.target.value;
            });
            docRefWrap.appendChild(docRefInput);

            evGrid.append(srcTypeWrap, srcNameWrap, docRefWrap);
            card.append(header, grid, evGrid);
            container.appendChild(card);
        });
    }

    async function loadExisting() {
        const res = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/added-sugars-formulations`);
        if (res.ok && res.data?.data) {
            const versions = Array.isArray(res.data.data.versions) ? res.data.data.versions : [];
            const latest = versions[versions.length - 1];
            if (latest && Array.isArray(latest.ingredients)) {
                latest.ingredients.forEach((saved) => {
                    const st = stateByPosition.get(Number(saved.position));
                    if (!st || Number(saved.food_id) !== Number(st.food_id)) {
                        return;
                    }
                    st.ingredient_type = saved.ingredient_type || st.ingredient_type;
                    st.classification = saved.classification || st.classification;
                    st.amount_basis = saved.amount_basis || 'PER_100G';
                    st.amount_value = saved.amount_value !== null && saved.amount_value !== undefined ? String(saved.amount_value) : '';
                    st.exclusion_justification = saved.exclusion_justification || st.exclusion_justification;
                    st.conflict_notes = saved.conflict_notes || '';
                    const firstEv = Array.isArray(saved.evidences) ? saved.evidences[0] : null;
                    if (firstEv) {
                        st.source_type = firstEv.source_type || st.source_type;
                        st.source_name = firstEv.source_name || st.source_name;
                        st.document_reference = firstEv.document_reference || st.document_reference;
                    }
                });
            }
        }
        renderRows();
    }

    saveBtn.addEventListener('click', async () => {
        feedbackEl.classList.add('hidden');
        const registeredBy = String(registeredByEl?.value ?? '').trim() || 'Responsável Técnico';
        const registeredOn = String(registeredOnEl?.value ?? '').trim();
        const changeReason = String(changeReasonEl?.value ?? '').trim() || (hasExisting ? 'Revisão técnica da formulação' : null);

        const payloadIngredients = [];
        for (const ing of ingredients) {
            const st = stateByPosition.get(Number(ing.position));
            if (!st.classification) {
                showFeedback(`Selecione a classificação de açúcares adicionados para "${st.food_name}".`);
                return;
            }
            const isIncluded = st.classification === 'INCLUDED';
            const normalizedVal = isIncluded ? normalizeDecimalInput(st.amount_value) : null;
            if (isIncluded && (normalizedVal === null || normalizedVal === '')) {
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
                    source_type: st.source_type,
                    source_name: st.source_name.trim() || 'ANVISA RDC 429/2020',
                    document_reference: st.document_reference.trim() || 'Documentação técnica',
                    reported_amount_basis: isIncluded ? st.amount_basis : null,
                    reported_amount_value: isIncluded ? normalizedVal : null,
                    reported_amount_unit: isIncluded ? 'g' : null,
                    only_total_sugars_reported: false,
                    recorded_by: registeredBy,
                    recorded_on: registeredOn,
                }];

            payloadIngredients.push({
                position: st.position,
                food_id: st.food_id,
                ingredient_type: st.ingredient_type,
                classification: st.classification,
                amount_basis: isIncluded ? st.amount_basis : null,
                amount_value: isIncluded ? normalizedVal : null,
                amount_unit: isIncluded ? 'g' : null,
                exclusion_justification: st.classification === 'EXCLUDED_NORMATIVE' ? st.exclusion_justification.trim() : null,
                conflict_notes: st.classification === 'CONFLICTING' ? st.conflict_notes.trim() : null,
                evidences,
            });
        }

        saveBtn.disabled = true;
        saveBtn.textContent = 'Salvando e validando...';

        try {
            const formRes = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/added-sugars-formulations`, {
                method: 'POST',
                body: {
                    normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                    normative_version: '2020.1',
                    registered_by: registeredBy,
                    registered_on: registeredOn,
                    change_reason: changeReason,
                    ingredients: payloadIngredients,
                },
            });

            if (!formRes.ok) {
                const firstErr = formRes.error?.fields?.[0]?.message || formRes.error?.message;
                showFeedback(firstErr || 'Erro ao salvar formulação de açúcares adicionados.');
                return;
            }

            const versions = formRes.data?.data?.versions || [];
            const createdVersion = versions[versions.length - 1];
            if (!createdVersion?.id) {
                showFeedback('Formulação salva, mas não foi possível localizar a versão criada.');
                return;
            }

            const scope = `recipe:${recipeId}/added-sugars-formulation:v${createdVersion.version_number}`;
            const valRes = await requestJson(`/api/added-sugars-formulation-versions/${encodeURIComponent(createdVersion.id)}/validations`, {
                method: 'POST',
                body: {
                    decision_status: 'AUTHORIZED',
                    normative_source: 'ANVISA RDC 429/2020 e IN 75/2020',
                    normative_version: '2020.1',
                    evidence_type: 'DOCUMENT',
                    evidence_reference: `VAL-AS-R${recipeId}-V${createdVersion.version_number}`,
                    evidence_source: 'Revisão Técnica da Formulação',
                    evidence_version: '2020.1',
                    evidence_scope: scope,
                    validated_by: registeredBy,
                    validated_on: registeredOn,
                    notes: 'Validação técnica registrada pela equipe responsável.',
                },
            });

            if (!valRes.ok) {
                const firstErr = valRes.error?.fields?.[0]?.message || valRes.error?.message;
                showFeedback(`Formulação v${createdVersion.version_number} salva, mas falha na validação: ${firstErr}`);
                return;
            }

            const recalcRes = await requestJson(`/api/recipes/${encodeURIComponent(recipeId)}/recalculate-declared-table`, {
                method: 'POST',
            });
            clearStageReport();

            if (recalcRes.ok) {
                showFeedback(`Formulação v${createdVersion.version_number} autorizada e tabela recalculada com sucesso!`, 'success');
                setTimeout(() => {
                    window.location.assign(tableUrl);
                }, 800);
                return;
            }

            showFeedback(`Formulação v${createdVersion.version_number} salva e autorizada com sucesso! Volte à receita e clique em "Gerar tabela nutricional" para aplicar na declaração.`, 'success');
            setTimeout(() => {
                window.location.assign(recipeEditUrl);
            }, 1200);
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Salvar formulação e autorizar validação técnica';
        }
    });

    loadExisting();
}
