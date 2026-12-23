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

const NUTRIENT_LABELS_BY_MAP = {
    'MAP-002': 'Carboidratos',
    'MAP-003': 'Açúcares totais',
    'MAP-004': 'Açúcares adicionados',
    'MAP-005': 'Proteínas',
    'MAP-006': 'Gorduras totais',
    'MAP-007': 'Gorduras saturadas',
    'MAP-008': 'Gorduras trans',
    'MAP-009': 'Fibra alimentar',
    'MAP-010': 'Sódio',
};

const NUTRIENT_LABELS_BY_VDR = {
    'VDR-001': 'Valor energético',
    'VDR-002': 'Carboidratos',
    'VDR-003': 'Açúcares totais',
    'VDR-004': 'Açúcares adicionados',
    'VDR-005': 'Proteínas',
    'VDR-006': 'Gorduras totais',
    'VDR-007': 'Gorduras saturadas',
    'VDR-008': 'Gorduras trans',
    'VDR-009': 'Fibra alimentar',
    'VDR-010': 'Sódio',
};

const READINESS_BLOCK_MESSAGES = {
    PORTION_NOT_AUTHORIZED: 'Porção de referência ainda não autorizada para rotulagem.',
    DECLARATION_PROFILE_BLOCKED: 'Perfil regulatório de declaração ainda não autorizado.',
    RECALCULATION_POLICY_BLOCKED: 'Política normativa de cálculo energético pendente de autorização.',
    NO_DECLARATION_REQUIREMENTS: 'Requisitos obrigatórios da tabela nutricional não configurados.',
    REQUIREMENT_NOT_AUTHORIZED: 'Há requisitos normativos pendentes de autorização.',
};

/**
 * Extrai o estado de prontidão e suas causas exatamente como retornados pelo servidor.
 * @param {any} declared
 * @returns {{ ready: boolean, causes: string[], rawCauses: Array<any> }}
 */
export function extractLabelReadiness(declared) {
    if (!declared || typeof declared !== 'object') {
        return { ready: false, causes: ['Declaração nutricional não disponível.'], rawCauses: [] };
    }
    const ready = Boolean(declared.is_label_ready);
    const rawCauses = Array.isArray(declared.label_readiness_causes) ? declared.label_readiness_causes : [];
    const causes = rawCauses.map((c) => presentUserMessage(c?.detail || c?.code || 'Bloqueio regulatório'));
    return { ready, causes, rawCauses };
}

/**
 * Agrupa e traduz as pendências regulatórias em linguagem compreensível para o usuário final.
 * @param {any} declared
 * @returns {{ missingNutrients: string[], missingVdOnly: string[], otherBlocks: string[], technicalLines: string[] }}
 */
export function summarizeReadinessCauses(declared) {
    const { causes: technicalLines, rawCauses } = extractLabelReadiness(declared);
    const missingNutrients = [];
    const missingVdCandidates = [];
    const otherBlocks = [];

    const addUnique = (list, value) => {
        if (value && !list.includes(value)) {
            list.push(value);
        }
    };

    for (const cause of rawCauses) {
        const code = String(cause?.code || '');
        const detail = String(cause?.detail || '');

        if (code === 'REQUIRED_ENERGY_UNAVAILABLE' || /energia regulat[óo]ria/i.test(detail)) {
            addUnique(missingNutrients, 'Valor energético');
            continue;
        }

        const mapMatch = detail.match(/\b(MAP-\d{3})\b/i);
        if (code === 'REQUIRED_COMPONENT_UNAVAILABLE' || mapMatch) {
            const mapCode = mapMatch ? mapMatch[1].toUpperCase() : '';
            addUnique(missingNutrients, NUTRIENT_LABELS_BY_MAP[mapCode] || mapCode || 'Nutriente obrigatório');
            continue;
        }

        const vdrMatch = detail.match(/\b(VDR-\d{3})\b/i);
        if (code === 'REQUIRED_VD_UNAVAILABLE' || vdrMatch) {
            const vdrCode = vdrMatch ? vdrMatch[1].toUpperCase() : '';
            addUnique(missingVdCandidates, NUTRIENT_LABELS_BY_VDR[vdrCode] || vdrCode || '%VD obrigatório');
            continue;
        }

        if (READINESS_BLOCK_MESSAGES[code]) {
            addUnique(otherBlocks, READINESS_BLOCK_MESSAGES[code]);
            continue;
        }

        addUnique(otherBlocks, presentUserMessage(detail || code || 'Pendência regulatória não especificada.'));
    }

    const missingVdOnly = missingVdCandidates.filter((label) => !missingNutrients.includes(label));

    return { missingNutrients, missingVdOnly, otherBlocks, technicalLines };
}

/**
 * Renderiza o aviso de pendências regulatórias de forma agrupada, legível e consistente.
 * @param {HTMLElement} bannerEl
 * @param {any} declared
 * @param {{ context?: 'label'|'table', regulatoryPendingUrl?: string|null }} [options]
 */
export function renderReadinessPendingBanner(bannerEl, declared, options = {}) {
    if (!bannerEl) {
        return;
    }

    const context = options.context || 'label';
    const regulatoryPendingUrl = options.regulatoryPendingUrl || null;
    const summary = summarizeReadinessCauses(declared);

    bannerEl.classList.remove('hidden');
    bannerEl.className = 'rounded-2xl border border-amber-300 bg-amber-50/95 px-5 py-4 text-xs text-amber-950 shadow-xs';
    bannerEl.replaceChildren();

    const header = document.createElement('div');
    header.className = 'flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between';

    const titleWrap = document.createElement('div');
    titleWrap.className = 'flex flex-col gap-1';

    const title = document.createElement('p');
    title.className = 'text-sm font-semibold text-amber-950';
    title.textContent = context === 'table'
        ? 'Tabela com pendências regulatórias'
        : 'Rótulo em modo rascunho — há pendências regulatórias';

    const subtitle = document.createElement('p');
    subtitle.className = 'text-xs text-amber-900/90';
    subtitle.textContent = context === 'table'
        ? 'O resultado ainda não está apto para rotulagem definitiva. Complete os itens abaixo para liberar o rótulo final.'
        : 'O PDF pode ser baixado como rascunho técnico. Para liberar a rotulagem definitiva, resolva os itens abaixo.';

    titleWrap.append(title, subtitle);
    header.appendChild(titleWrap);

    if (regulatoryPendingUrl) {
        const resolveLink = document.createElement('a');
        resolveLink.href = regulatoryPendingUrl;
        resolveLink.className = 'inline-flex w-fit shrink-0 items-center rounded-xl bg-amber-900 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-amber-950';
        resolveLink.textContent = 'Resolver pendências regulatórias';
        header.appendChild(resolveLink);
    }

    bannerEl.appendChild(header);

    const buildChipGroup = (labelText, items) => {
        const group = document.createElement('div');
        group.className = 'mt-3 flex flex-col gap-1.5';

        const groupLabel = document.createElement('p');
        groupLabel.className = 'text-[11px] font-semibold uppercase tracking-wide text-amber-900/80';
        groupLabel.textContent = `${labelText} (${items.length})`;
        group.appendChild(groupLabel);

        const chips = document.createElement('div');
        chips.className = 'flex flex-wrap gap-1.5';
        items.forEach((item) => {
            const chip = document.createElement('span');
            chip.className = 'inline-flex items-center rounded-full border border-amber-300/90 bg-white/85 px-2.5 py-0.5 text-[11px] font-medium text-amber-950';
            chip.textContent = item;
            chips.appendChild(chip);
        });
        group.appendChild(chips);

        return group;
    };

    if (summary.missingNutrients.length > 0) {
        bannerEl.appendChild(buildChipGroup('Nutrientes incompletos ou ausentes', summary.missingNutrients));
    }

    if (summary.missingVdOnly.length > 0) {
        bannerEl.appendChild(buildChipGroup('%VD indisponível para declaração', summary.missingVdOnly));
    }

    if (summary.otherBlocks.length > 0) {
        const list = document.createElement('ul');
        list.className = 'mt-3 list-disc space-y-1 pl-4 text-xs text-amber-900/95';
        summary.otherBlocks.forEach((msg) => {
            const li = document.createElement('li');
            li.textContent = msg;
            list.appendChild(li);
        });
        bannerEl.appendChild(list);
    }

    if (summary.technicalLines.length > 0) {
        const details = document.createElement('details');
        details.className = 'mt-3 border-t border-amber-200/80 pt-2.5';

        const summaryEl = document.createElement('summary');
        summaryEl.className = 'cursor-pointer select-none text-[11px] font-medium text-amber-900/80 hover:text-amber-950';
        summaryEl.textContent = `Ver detalhes técnicos (${summary.technicalLines.length})`;

        const techList = document.createElement('ul');
        techList.className = 'mt-2 space-y-0.5 pl-4 list-disc text-[11px] text-amber-900/80';
        summary.technicalLines.forEach((line) => {
            const li = document.createElement('li');
            li.textContent = line;
            techList.appendChild(li);
        });

        details.append(summaryEl, techList);
        bannerEl.appendChild(details);
    }
}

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
