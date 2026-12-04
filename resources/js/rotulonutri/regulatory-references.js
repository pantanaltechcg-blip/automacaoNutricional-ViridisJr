import { requestJson as defaultRequestJson } from './api.js';
import { normalizeDecimalInput, isPositiveDecimal } from './decimal.js';

/**
 * Resolve referências regulatórias reais via API e registra a autorização técnica
 * de porção + aplicabilidade energética para a execução de cálculo base.
 *
 * @param {{
 *   calc003Id?: number|null,
 *   draft?: {
 *     productType?: 'SOLID'|'LIQUID',
 *     portionValue?: string,
 *     householdMeasure?: string,
 *     householdMeasureMode?: 'PROVIDED'|'WAIVED'|'NOT_APPLICABLE',
 *     portionJustification?: string,
 *     portionReferenceCode?: string,
 *     portionReferenceVersion?: string,
 *     portionReferenceSource?: string,
 *     technicalResponsible?: string,
 *     regulatoryProfileId?: number|string|null,
 *     fiberEnergyApplicable?: boolean,
 *     fiberEnergyJustification?: string,
 *   },
 *   requestJson?: Function,
 * }} [context]
 * @returns {Promise<{ available: false, cause: string } | { available: true, portionAuthorizationId: number, regulatoryProfileId: number, regulatoryDeclarationProfileId: number }>}
 */
export async function resolveRegulatoryReferences(context = {}) {
    const requestJson = context?.requestJson || defaultRequestJson;
    const calc003Id = context?.calc003Id;
    const draft = context?.draft || {};

    const refsRes = await requestJson('/api/regulatory-references');
    if (!refsRes.ok) {
        return {
            available: false,
            cause: refsRes.error?.message || 'Não foi possível consultar as referências regulatórias disponíveis.',
        };
    }

    const pairs = Array.isArray(refsRes.data?.data) ? refsRes.data.data : [];
    if (pairs.length === 0) {
        return {
            available: false,
            cause: 'Cálculo por porção bloqueado: as referências regulatórias necessárias não estão disponíveis.',
        };
    }

    const requestedProfileId = draft.regulatoryProfileId ? Number(draft.regulatoryProfileId) : null;
    const selectedPair = (requestedProfileId
        ? pairs.find((p) => Number(p?.regulatory_profile?.id) === requestedProfileId)
        : null) || pairs[0];

    const regulatoryProfileId = Number(selectedPair.regulatory_profile.id);
    const regulatoryDeclarationProfileId = Number(selectedPair.declaration_profile.id);

    if (!calc003Id) {
        return {
            available: false,
            cause: 'Cálculo nutricional base indisponível para autorização da porção.',
        };
    }

    const portionValue = normalizeDecimalInput(draft.portionValue);
    if (!portionValue || !isPositiveDecimal(portionValue)) {
        return {
            available: false,
            cause: 'Informe um tamanho de porção maior que zero para autorizar o cálculo por porção.',
        };
    }

    const portionUnit = draft.productType === 'LIQUID' ? 'ml' : 'g';
    const rawHousehold = String(draft.householdMeasure ?? '').trim();
    const mode = draft.householdMeasureMode || 'PROVIDED';
    const rawJustification = String(draft.portionJustification ?? '').trim();

    if (mode === 'PROVIDED' && rawHousehold === '') {
        return {
            available: false,
            cause: 'Informe a medida caseira (ex.: 1 fatia) ou selecione dispensa técnica nos parâmetros regulatórios.',
        };
    }

    if ((mode === 'WAIVED' || mode === 'NOT_APPLICABLE') && rawJustification === '') {
        return {
            available: false,
            cause: 'Informe a justificativa técnica para dispensa da medida caseira.',
        };
    }

    const fiberApplicable = Boolean(draft.fiberEnergyApplicable);
    const fiberJust = String(draft.fiberEnergyJustification ?? '').trim()
        || 'Carboidrato total da base TACO já inclui fração de fibra alimentar (evita dupla contagem energética).';

    const energyApplicabilities = {
        'ENE-001': { status: 'APPLICABLE' },
        'ENE-002': { status: 'APPLICABLE' },
        'ENE-003': { status: 'APPLICABLE' },
        'ENE-004': fiberApplicable
            ? { status: 'APPLICABLE' }
            : { status: 'NOT_APPLICABLE', justification: fiberJust },
    };

    const authRes = await requestJson(`/api/nutrition-calculations/${encodeURIComponent(calc003Id)}/portion-authorizations`, {
        method: 'POST',
        body: {
            regulatory_profile_id: regulatoryProfileId,
            portion_value: portionValue,
            portion_unit: portionUnit,
            household_measure_mode: mode,
            household_measure: mode === 'PROVIDED' ? rawHousehold : null,
            justification: mode === 'PROVIDED' ? null : rawJustification,
            reference_code: String(draft.portionReferenceCode ?? '').trim() || 'IN75-ANEXO-V',
            reference_version: String(draft.portionReferenceVersion ?? '').trim() || '2020.1',
            reference_source: String(draft.portionReferenceSource ?? '').trim() || 'ANVISA IN 75/2020 Anexo V — Porções de referência',
            validated_by: String(draft.technicalResponsible ?? '').trim() || 'Responsável Técnico',
            energy_applicabilities: energyApplicabilities,
        },
    });

    if (!authRes.ok) {
        const firstFieldMsg = authRes.error?.fields?.[0]?.message;
        return {
            available: false,
            cause: firstFieldMsg || authRes.error?.message || 'Não foi possível autorizar a porção para este cálculo.',
        };
    }

    const portionAuthorizationId = Number(authRes.data?.data?.id);

    return {
        available: true,
        portionAuthorizationId,
        regulatoryProfileId,
        regulatoryDeclarationProfileId,
    };
}
