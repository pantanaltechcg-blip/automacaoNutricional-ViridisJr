import { presentUserMessage } from '../errors.js';

const QUALITATIVE_LABELS = {
    TRACE: 'Traço',
    NA: 'Não aplicável',
    ABSENT: 'Ausente',
    REEVALUATION: 'Em reavaliação',
};

/**
 * Formata um valor declarado sem arredondamento nem conversão.
 * Suporta tanto o contrato real da API ({ declared: { display } }) quanto o formato simplificado ({ declared_value }).
 * null ou ausência permanece "—".
 *
 * @param {{ declared?: { display?: string|null }|null, declared_value?: string|null, unit?: string|null, qualitative_states?: string[] }|null|undefined} entry
 * @param {string|null} [fallbackUnit]
 * @returns {{ text: string, isUnavailable: boolean }}
 */
export function formatDeclaredCell(entry, fallbackUnit = null) {
    if (!entry) {
        return { text: '—', isUnavailable: true };
    }
    const rawValue = entry.declared?.display ?? entry.declared_value ?? null;
    if (rawValue === null || rawValue === undefined) {
        return { text: '—', isUnavailable: true };
    }
    const formattedValue = String(rawValue).replace('.', ',');
    const unitStr = entry.unit ?? fallbackUnit ?? '';
    const unit = unitStr ? ` ${unitStr}` : '';
    return { text: `${formattedValue}${unit}`, isUnavailable: false };
}

/**
 * Extrai o estado de prontidão e suas causas exatamente como retornados pelo servidor.
 * @param {any} declared
 * @returns {{ ready: boolean, causes: string[] }}
 */
export function extractLabelReadiness(declared) {
    if (!declared || typeof declared !== 'object') {
        return { ready: false, causes: ['Declaração nutricional não disponível.'] };
    }
    const ready = Boolean(declared.is_label_ready);
    const causes = Array.isArray(declared.label_readiness_causes)
        ? declared.label_readiness_causes.map((c) => presentUserMessage(c?.detail || c?.code || 'Bloqueio regulatório'))
        : [];
    return { ready, causes };
}

const CODE_TO_ROW = {
    'MAP-002': 'carbohydrates',
    'MAP-003': 'total_sugars',
    'MAP-004': 'added_sugars',
    'MAP-005': 'proteins',
    'MAP-006': 'total_fat',
    'MAP-007': 'saturated_fat',
    'MAP-008': 'trans_fat',
    'MAP-009': 'dietary_fiber',
    'MAP-010': 'sodium',
};

const ROW_TO_VDR = {
    energy: 'VDR-001',
    carbohydrates: 'VDR-002',
    total_sugars: 'VDR-003',
    added_sugars: 'VDR-004',
    proteins: 'VDR-005',
    total_fat: 'VDR-006',
    saturated_fat: 'VDR-007',
    trans_fat: 'VDR-008',
    dietary_fiber: 'VDR-009',
    sodium: 'VDR-010',
};

function buildTooltip(basisObj, qualitativeStates = []) {
    const parts = [];
    if (Array.isArray(qualitativeStates) && qualitativeStates.length > 0) {
        parts.push('Estados: ' + qualitativeStates.map((s) => QUALITATIVE_LABELS[s] || s).join(', '));
    }
    if (Array.isArray(basisObj?.causes) && basisObj.causes.length > 0) {
        parts.push(...basisObj.causes.map((c) => presentUserMessage(c?.detail || c?.code || '')));
    }
    return parts.filter(Boolean).join(' · ') || 'Sem valor declarado disponível';
}

function formatVdEntry(vdrEntry) {
    if (!vdrEntry) {
        return { text: '—', isUnavailable: true, title: 'Sem %VD disponível' };
    }
    if (vdrEntry.availability === 'NO_NORMATIVE_VDR' || vdrEntry.technical_status === 'NO_NORMATIVE_VDR') {
        return { text: '', isUnavailable: false, title: 'Valor Diário não estabelecido pela norma (IN 75/2020).' };
    }
    const display = vdrEntry.declared_percentage?.display ?? vdrEntry.declared_value ?? null;
    if (display === null || display === undefined) {
        return { text: '—', isUnavailable: true, title: buildTooltip(vdrEntry) };
    }
    return { text: `${display}%`, isUnavailable: false, title: '' };
}

function applyCellStyle(cell, formatted, fallbackTitle = '') {
    if (!cell) {
        return;
    }
    cell.textContent = formatted.text;
    cell.classList.toggle('text-rn-ink', !formatted.isUnavailable);
    cell.classList.toggle('font-medium', !formatted.isUnavailable);
    cell.classList.toggle('text-rn-muted', formatted.isUnavailable);
    cell.title = formatted.isUnavailable ? (fallbackTitle || 'Sem valor declarado disponível') : (formatted.title || '');
}

/**
 * Preenche o componente Blade [data-nutrition-table] a partir de uma execução 005 real.
 * @param {HTMLElement} tableEl
 * @param {any} declared
 * @param {{ servingsPerPackageText?: string|null }} [options]
 */
export function renderDeclaredTable(tableEl, declared, options = {}) {
    if (!tableEl || !declared) {
        return;
    }

    const servingsEl = tableEl.querySelector('[data-table-servings]');
    if (servingsEl && options.servingsPerPackageText) {
        servingsEl.textContent = options.servingsPerPackageText;
    }

    const portionEl = tableEl.querySelector('[data-table-portion]');
    if (portionEl && declared.portion?.value && declared.portion?.unit) {
        const hh = declared.portion.household_measure ? ` (${declared.portion.household_measure})` : '';
        portionEl.textContent = `${declared.portion.value} ${declared.portion.unit}${hh}`;
    }

    const baseCol = tableEl.querySelector('[data-table-base-col]');
    if (baseCol && declared.yield?.unit) {
        baseCol.textContent = declared.yield.unit === 'ml' ? '100 ml' : '100 g';
    }

    // Indexa %VD por vdr_code e por map_code
    const dailyByVdr = new Map();
    const dailyByMap = new Map();
    for (const dv of (Array.isArray(declared.daily_values) ? declared.daily_values : [])) {
        if (dv?.vdr_code) {
            dailyByVdr.set(dv.vdr_code, dv);
        }
        if (dv?.map_code) {
            dailyByMap.set(dv.map_code, dv);
        }
    }

    // 1. Linha de Valor Energético (recalculada pela RDC 429/2020 em declared.energy)
    const energyRow = tableEl.querySelector('[data-nutrient-row="energy"]');
    if (energyRow && declared.energy) {
        const ref100 = declared.energy.reference_100;
        const portion = declared.energy.portion;
        const unit = ref100?.unit || portion?.unit || 'kcal';

        applyCellStyle(
            energyRow.querySelector('[data-cell="base"]'),
            formatDeclaredCell(ref100, unit),
            buildTooltip(ref100),
        );
        applyCellStyle(
            energyRow.querySelector('[data-cell="portion"]'),
            formatDeclaredCell(portion, unit),
            buildTooltip(portion),
        );
        const energyVd = formatVdEntry(dailyByVdr.get('VDR-001'));
        applyCellStyle(energyRow.querySelector('[data-cell="vd"]'), energyVd, energyVd.title);
    }

    // 2. Linhas dos componentes nutricionais (MAP-002 a MAP-010)
    const components = Array.isArray(declared.components) ? declared.components : [];
    for (const comp of components) {
        const mapCode = comp?.map_code || comp?.mapping_code;
        const rowKey = CODE_TO_ROW[mapCode] || comp?.row_key;
        if (!rowKey) {
            continue;
        }
        const row = tableEl.querySelector(`[data-nutrient-row="${CSS.escape(rowKey)}"]`);
        if (!row) {
            continue;
        }

        const unit = comp.regulatory_unit || comp.nutrient?.unit || '';
        const states = comp.qualitative_states || [];

        applyCellStyle(
            row.querySelector('[data-cell="base"]'),
            formatDeclaredCell(comp.reference_100 ?? null, unit),
            buildTooltip(comp.reference_100, states),
        );
        applyCellStyle(
            row.querySelector('[data-cell="portion"]'),
            formatDeclaredCell(comp.portion ?? null, unit),
            buildTooltip(comp.portion, states),
        );

        const vdrEntry = dailyByMap.get(mapCode)
            || dailyByVdr.get(ROW_TO_VDR[rowKey])
            || (comp.daily_value_percentage ? { declared_value: comp.daily_value_percentage.declared_value } : null);
        const vdFormatted = formatVdEntry(vdrEntry);
        applyCellStyle(row.querySelector('[data-cell="vd"]'), vdFormatted, vdFormatted.title);
    }
}
