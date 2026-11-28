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

    const stagesList = document.getElementById('stages-status-list');
    const readinessBanner = document.getElementById('table-readiness-banner');
    const tableEl = document.querySelector('[data-nutrition-table]');
    const applyNotice = document.getElementById('apply-label-notice');
    const applyBtn = document.getElementById('apply-to-label-btn');

    const report = loadStageReport();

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
    }

    if (report?.declaredCalculation) {
        renderDeclaredTable(tableEl, report.declaredCalculation);
        const readiness = extractLabelReadiness(report.declaredCalculation);
        if (!readiness.ready && readinessBanner) {
            readinessBanner.classList.remove('hidden');
            const title = document.createElement('p');
            title.className = 'font-semibold';
            title.textContent = 'Resultado não apto à rotulagem.';
            readinessBanner.replaceChildren(title);
            readiness.causes.forEach((c) => {
                const p = document.createElement('p');
                p.className = 'mt-1 text-rn-muted';
                p.textContent = c;
                readinessBanner.appendChild(p);
            });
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

    if (applyBtn && applyNotice) {
        applyBtn.addEventListener('click', () => {
            applyNotice.classList.remove('hidden');
        });
    }
}
