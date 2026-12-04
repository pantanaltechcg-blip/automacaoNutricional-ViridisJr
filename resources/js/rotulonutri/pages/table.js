import { requestJson } from '../api.js';
import { loadStageReport } from '../draft.js';
import { presentUserMessage } from '../errors.js';
import { extractLabelReadiness, renderDeclaredTable } from './table-format.js';

const STAGE_LABELS = {
    RECIPE_SAVED: 'Receita salva',
    CALC_003: 'Cálculo nutricional base',
    SERVING_004: 'Cálculo por porção e %VD',
    DECLARED_005: 'Valores para declaração',
};

const STATE_BADGES = {
    DONE: 'Concluída',
    FAILED: 'Falha',
    BLOCKED: 'Bloqueada',
    SKIPPED: 'Não executada',
};

export function init() {
    const root = document.getElementById('table-app');
    if (!root) {
        return;
    }

    const recipeId = Number(root.dataset.recipeId || 0);
    const servingsText = root.dataset.servingsText || '—';
    const regulatoryPendingUrl = root.dataset.regulatoryPendingUrl || `/receitas/${encodeURIComponent(recipeId)}/pendencias-regulatorias`;
    const stagesList = document.getElementById('stages-status-list');
    const readinessBanner = document.getElementById('table-readiness-banner');
    const tableEl = document.querySelector('[data-nutrition-table]');
    const applyNotice = document.getElementById('apply-label-notice');
    const applyBtn = document.getElementById('apply-to-label-btn');
    const layoutSelect = document.getElementById('client-layout-model');
    const fontSizeSelect = document.getElementById('client-font-size');

    let serverDeclared = null;
    if (root.dataset.latestDeclared && root.dataset.latestDeclared !== 'null') {
        try {
            serverDeclared = JSON.parse(root.dataset.latestDeclared);
        } catch {
            serverDeclared = null;
        }
    }

    const sessionReport = loadStageReport();
    const reportMatchesRecipe = sessionReport && Number(sessionReport.recipeId) === recipeId;
    const report = reportMatchesRecipe ? sessionReport : null;
    const declaredCalculation = report?.declaredCalculation || serverDeclared || null;

    if (report && Array.isArray(report.stages) && stagesList) {
        stagesList.replaceChildren();
        report.stages.forEach((s) => {
            const li = document.createElement('li');
            li.className = 'rounded-xl border border-rn-border bg-rn-surface px-4 py-2.5 text-xs flex flex-col gap-1';

            const top = document.createElement('div');
            top.className = 'flex items-center justify-between gap-2';

            const name = document.createElement('span');
            name.className = 'font-medium text-rn-ink';
            name.textContent = STAGE_LABELS[s.stage] || 'Etapa do processo';

            const badge = document.createElement('span');
            badge.className = 'font-semibold ' + (s.state === 'DONE' ? 'text-rn-primary' : 'text-rn-danger');
            badge.textContent = STATE_BADGES[s.state] || 'Não disponível';

            top.append(name, badge);
            li.appendChild(top);

            if (s.cause) {
                const cause = document.createElement('p');
                cause.className = 'text-rn-muted';
                cause.textContent = presentUserMessage(s.cause);
                li.appendChild(cause);
            }

            if (s.stage === 'CALC_003' && s.state === 'DONE' && s.resourceId) {
                const link = document.createElement('a');
                link.href = `/calculos/${encodeURIComponent(s.resourceId)}`;
                link.className = 'text-rn-primary font-medium hover:underline self-start';
                link.textContent = `Ver detalhes do cálculo #${s.resourceId}`;
                li.appendChild(link);
            }

            stagesList.appendChild(li);
        });
    } else if (declaredCalculation && stagesList) {
        stagesList.replaceChildren();
        const li = document.createElement('li');
        li.className = 'rounded-xl border border-rn-border bg-rn-surface px-4 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2';
        const txt = document.createElement('span');
        txt.className = 'text-rn-ink';
        txt.textContent = `Declaração nutricional #${declaredCalculation.id} carregada do histórico persistido.`;
        const link = document.createElement('a');
        link.href = `/calculos/${encodeURIComponent(declaredCalculation.nutrition_calculation_id)}`;
        link.className = 'text-rn-primary font-medium hover:underline';
        link.textContent = `Ver detalhes do cálculo base #${declaredCalculation.nutrition_calculation_id}`;
        li.append(txt, link);
        stagesList.appendChild(li);
    }

    if (declaredCalculation) {
        renderDeclaredTable(tableEl, declaredCalculation, { servingsPerPackageText: servingsText });
        const readiness = extractLabelReadiness(declaredCalculation);

        if (readinessBanner) {
            readinessBanner.classList.remove('hidden');
            if (readiness.ready) {
                readinessBanner.className = 'rounded-xl border border-rn-border-strong/40 bg-rn-surface-soft px-4 py-3 text-xs text-rn-ink';
                const title = document.createElement('p');
                title.className = 'font-semibold text-rn-primary';
                title.textContent = 'Declaração nutricional completa e apta à rotulagem (RDC 429/2020 + IN 75/2020).';
                readinessBanner.replaceChildren(title);
            } else {
                readinessBanner.className = 'rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-rn-ink';
                const title = document.createElement('p');
                title.className = 'font-semibold text-amber-900';
                title.textContent = 'Tabela calculada com pendências regulatórias — resultado ainda não apto à rotulagem definitiva:';
                readinessBanner.replaceChildren(title);

                const ul = document.createElement('ul');
                ul.className = 'mt-1.5 list-disc pl-4 space-y-0.5 text-amber-900/90';
                readiness.causes.forEach((c) => {
                    const li = document.createElement('li');
                    li.textContent = c;
                    ul.appendChild(li);
                });
                readinessBanner.appendChild(ul);

                const actions = document.createElement('div');
                actions.className = 'mt-3 flex flex-wrap items-center gap-2';
                const resolveLink = document.createElement('a');
                resolveLink.href = regulatoryPendingUrl;
                resolveLink.className = 'inline-flex items-center rounded-xl bg-amber-900 hover:bg-amber-950 text-white px-3.5 py-2 text-xs font-semibold transition-colors';
                resolveLink.textContent = 'Resolver pendências regulatórias';
                actions.appendChild(resolveLink);
                readinessBanner.appendChild(actions);
            }
        }
    } else if (readinessBanner) {
        readinessBanner.classList.remove('hidden');
        const p = document.createElement('p');
        p.className = 'font-semibold';
        p.textContent = 'Ainda não há uma declaração nutricional disponível para este produto.';
        const sub = document.createElement('p');
        sub.className = 'mt-1 text-rn-muted';
        sub.textContent = 'Os campos permanecem vazios até existir uma execução válida. Nenhum valor é inventado ou calculado nesta tela.';
        readinessBanner.replaceChildren(p, sub);
    }

    if (applyBtn) {
        applyBtn.addEventListener('click', async () => {
            if (!declaredCalculation?.id) {
                if (applyNotice) {
                    applyNotice.classList.remove('hidden');
                }
                return;
            }

            applyBtn.disabled = true;
            applyBtn.textContent = 'Abrindo montagem...';

            try {
                const declaredId = declaredCalculation.id;
                const existingRes = await requestJson(`/api/declared-nutrition-calculations/${encodeURIComponent(declaredId)}/label-configuration`);
                if (existingRes.ok && existingRes.data?.data) {
                    const cfg = existingRes.data.data;
                    await requestJson(`/api/declared-nutrition-calculations/${encodeURIComponent(declaredId)}/label-configuration`, {
                        method: 'PUT',
                        body: {
                            ...cfg,
                            layout_model: layoutSelect?.value || cfg.layout_model || 'VERTICAL',
                            font_size_pt: Number(fontSizeSelect?.value || cfg.font_size_pt || 10),
                        },
                    });
                }
                window.location.assign(`/rotulos/${encodeURIComponent(declaredId)}/montagem`);
            } finally {
                applyBtn.disabled = false;
                applyBtn.textContent = 'Aplicar ao rótulo';
            }
        });
    }
}
