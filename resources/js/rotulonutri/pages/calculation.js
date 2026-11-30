import { requestJson } from '../api.js';

const QUALITATIVE_STATE_LABELS = {
    EXACT: 'Valor numérico',
    TRACE: 'Traço',
    NA: 'Não aplicável',
    ABSENT: 'Ausente',
    REEVALUATION: 'Em reavaliação',
};

function formatRatioWithDecimal(ratio) {
    if (!ratio || ratio.numerator === null || ratio.denominator === null) {
        return { decimal: '—', fraction: null };
    }
    const num = Number(ratio.numerator);
    const den = Number(ratio.denominator);
    if (!Number.isFinite(num) || !Number.isFinite(den) || den === 0) {
        return { decimal: `${ratio.numerator}/${ratio.denominator}`, fraction: null };
    }
    const dec = (num / den).toLocaleString('pt-BR', { maximumFractionDigits: 4 });
    return {
        decimal: dec,
        fraction: `${ratio.numerator}/${ratio.denominator}`,
    };
}

export async function init() {
    const root = document.getElementById('calculation-app');
    if (!root) {
        return;
    }

    const calcId = root.dataset.calculationId;
    const metaEl = document.getElementById('calculation-meta');
    const bodyEl = document.getElementById('calc-nutrients-body');
    const feedbackEl = document.getElementById('calculation-feedback');

    async function load() {
        const res = await requestJson(`/api/nutrition-calculations/${encodeURIComponent(calcId)}`);
        if (!res.ok) {
            feedbackEl.className = 'rounded-xl border border-rn-danger/30 bg-red-50 text-rn-danger px-4 py-3 text-sm';
            feedbackEl.textContent = res.error.message;
            feedbackEl.classList.remove('hidden');
            return;
        }

        const data = res.data?.data;
        if (!data) {
            return;
        }

        metaEl.textContent = `Receita #${data.recipe_id} · Regras: ${data.rules_version} · Rendimento: ${data.yield?.value} ${data.yield?.unit}`;

        bodyEl.replaceChildren();
        (data.nutrients || []).forEach((item) => {
            const tr = document.createElement('tr');

            const nameTd = document.createElement('td');
            nameTd.className = 'py-2 pr-3 font-medium text-rn-ink';
            nameTd.textContent = item.nutrient?.name ?? '—';

            const unitTd = document.createElement('td');
            unitTd.className = 'py-2 pr-3 text-rn-muted';
            unitTd.textContent = item.nutrient?.unit ?? '—';

            const refTd = document.createElement('td');
            refTd.className = 'py-2 pr-3 tabular-nums text-rn-ink';
            const refFmt = formatRatioWithDecimal(item.reference?.value);
            refTd.textContent = refFmt.decimal;
            if (refFmt.fraction) {
                const sub = document.createElement('span');
                sub.className = 'ml-1.5 text-[10px] text-rn-muted';
                sub.textContent = `(${refFmt.fraction})`;
                refTd.appendChild(sub);
            }

            const valTd = document.createElement('td');
            valTd.className = 'py-2 pr-3 tabular-nums text-rn-ink';
            const totFmt = formatRatioWithDecimal(item.total?.value);
            valTd.textContent = totFmt.decimal;
            if (totFmt.fraction) {
                const sub = document.createElement('span');
                sub.className = 'ml-1.5 text-[10px] text-rn-muted';
                sub.textContent = `(${totFmt.fraction})`;
                valTd.appendChild(sub);
            }

            const compTd = document.createElement('td');
            compTd.className = 'py-2 pr-3';
            compTd.textContent = item.total?.complete ? 'Completo' : 'Incompleto';

            const statesTd = document.createElement('td');
            statesTd.className = 'py-2 text-rn-muted';
            const states = (item.total?.qualitative_states || []).map(
                (state) => QUALITATIVE_STATE_LABELS[state] ?? state,
            );
            const missing = item.total?.has_missing_relation ? 'Relação ausente' : null;
            const list = missing ? [...states, missing] : states;
            statesTd.textContent = list.length > 0 ? list.join(', ') : '—';

            tr.append(nameTd, unitTd, refTd, valTd, compTd, statesTd);
            bodyEl.appendChild(tr);
        });
    }

    await load();
}
