import { normalizeDecimalInput, isPositiveDecimal } from './decimal.js';
import { resolveRegulatoryReferences } from './regulatory-references.js';

/**
 * Tenta avaliar a formulação de açúcares adicionados da receita (se existir versão validada).
 * Falhas ou ausência não bloqueiam o restante do cálculo — apenas retornam null.
 */
async function tryEvaluateAddedSugars(recipeId, calc003Id, requestJson) {
    try {
        const formRes = await requestJson(`/api/recipes/${recipeId}/added-sugars-formulations`);
        if (!formRes.ok || !formRes.data?.data) {
            return null;
        }
        const versions = Array.isArray(formRes.data.data.versions) ? formRes.data.data.versions : [];
        if (versions.length === 0) {
            return null;
        }
        const latestVersion = versions[versions.length - 1];
        if (!latestVersion?.id) {
            return null;
        }

        const evalRes = await requestJson(`/api/nutrition-calculations/${calc003Id}/added-sugars-evaluations`, {
            method: 'POST',
            body: { formulation_version_id: Number(latestVersion.id) },
        });
        if (!evalRes.ok || !evalRes.data?.data?.id) {
            return null;
        }
        return Number(evalRes.data.data.id);
    } catch {
        return null;
    }
}

/**
 * Tenta avaliar a resolução técnica de nutrientes da receita (se existir versão cadastrada).
 * Falhas ou ausência não bloqueiam o restante do cálculo — apenas retornam null.
 */
async function tryEvaluateNutrientResolutions(recipeId, calc003Id, requestJson) {
    try {
        const res = await requestJson(`/api/recipes/${recipeId}/nutrient-resolutions`);
        if (!res.ok || !res.data?.data) {
            return null;
        }
        const versions = Array.isArray(res.data.data.versions) ? res.data.data.versions : [];
        if (versions.length === 0) {
            return null;
        }
        const latestVersion = versions[versions.length - 1];
        if (!latestVersion?.id) {
            return null;
        }

        const evalRes = await requestJson(`/api/nutrition-calculations/${calc003Id}/nutrient-resolution-evaluations`, {
            method: 'POST',
            body: { resolution_version_id: Number(latestVersion.id) },
        });
        if (!evalRes.ok || !evalRes.data?.data?.id) {
            return null;
        }
        return Number(evalRes.data.data.id);
    } catch {
        return null;
    }
}

/**
 * Executa as etapas do fluxo nutricional e de declaração.
 * Nunca inventa identificadores regulatórios nem converte resultados anteriores no cliente.
 *
 * @param {{
 *   draft: {
 *     recipeId?: number|null,
 *     productType?: 'SOLID'|'LIQUID',
 *     portionValue?: string,
 *     householdMeasure?: string,
 *     householdMeasureMode?: 'PROVIDED'|'WAIVED'|'NOT_APPLICABLE',
 *   },
 *   payload: object,
 *   requestJson: Function,
 *   resolveRefs?: Function,
 * }} params
 */
export async function runNutritionPipeline({ draft, payload, requestJson, resolveRefs = resolveRegulatoryReferences }) {
    const isUpdate = Boolean(draft?.recipeId);
    const recipeUrl = isUpdate ? `/api/recipes/${draft.recipeId}` : '/api/recipes';
    const recipeMethod = isUpdate ? 'PUT' : 'POST';

    const recipeRes = await requestJson(recipeUrl, { method: recipeMethod, body: payload });
    if (!recipeRes.ok) {
        return {
            recipeSaved: false,
            recipeId: draft?.recipeId ?? null,
            error: recipeRes.error,
            report: null,
        };
    }

    const recipeId = Number(recipeRes.data?.data?.id ?? draft?.recipeId);
    const stages = [
        { stage: 'RECIPE_SAVED', state: 'DONE', cause: null, resourceId: recipeId },
    ];

    // Etapa 003 — Cálculo nutricional base
    const calc003Res = await requestJson(`/api/recipes/${recipeId}/nutrition-calculations`, {
        method: 'POST',
    });

    if (!calc003Res.ok) {
        stages.push({ stage: 'CALC_003', state: 'FAILED', cause: calc003Res.error.message });
        stages.push({ stage: 'SERVING_004', state: 'SKIPPED', cause: 'Depende do cálculo nutricional base.' });
        stages.push({ stage: 'DECLARED_005', state: 'SKIPPED', cause: 'Depende do cálculo por porção.' });
        return {
            recipeSaved: true,
            recipeId,
            report: { recipeId, stages, declaredCalculation: null },
        };
    }

    const calc003Id = Number(calc003Res.data?.data?.id);
    stages.push({ stage: 'CALC_003', state: 'DONE', cause: null, resourceId: calc003Id });

    // Valida porção antes de autorizar referências
    const portionValue = normalizeDecimalInput(draft?.portionValue);
    if (!portionValue || !isPositiveDecimal(portionValue)) {
        stages.push({ stage: 'SERVING_004', state: 'BLOCKED', cause: 'Informe um tamanho de porção maior que zero para continuar.' });
        stages.push({ stage: 'DECLARED_005', state: 'BLOCKED', cause: 'Declaração nutricional bloqueada: depende do cálculo por porção.' });
        return {
            recipeSaved: true,
            recipeId,
            report: { recipeId, stages, declaredCalculation: null },
        };
    }

    // Etapa 004 — resolve referências regulatórias efetivamente disponibilizadas
    const refs = await resolveRefs({ calc003Id, draft, requestJson });
    if (!refs || !refs.available) {
        const cause = refs?.cause || 'Cálculo por porção bloqueado: referências regulatórias não estão disponíveis.';
        stages.push({ stage: 'SERVING_004', state: 'BLOCKED', cause });
        stages.push({ stage: 'DECLARED_005', state: 'BLOCKED', cause: 'Declaração nutricional bloqueada: depende do cálculo por porção.' });
        return {
            recipeSaved: true,
            recipeId,
            report: { recipeId, stages, declaredCalculation: null },
        };
    }

    // Avalia açúcares adicionados e resoluções técnicas de nutrientes se cadastrados para a receita
    const addedSugarsEvaluationId = await tryEvaluateAddedSugars(recipeId, calc003Id, requestJson);
    const nutrientResolutionEvaluationId = await tryEvaluateNutrientResolutions(recipeId, calc003Id, requestJson);

    const portionUnit = draft?.productType === 'LIQUID' ? 'ml' : 'g';
    const mode = draft?.householdMeasureMode || 'PROVIDED';
    const household = mode === 'PROVIDED' ? String(draft?.householdMeasure ?? '').trim() : '';

    const servingBody = {
        portion: {
            value: portionValue,
            unit: portionUnit,
            household_measure: household === '' ? null : household,
        },
        portion_authorization_id: refs.portionAuthorizationId,
        regulatory_profile_id: refs.regulatoryProfileId,
    };

    if (addedSugarsEvaluationId !== null) {
        servingBody.added_sugars_evaluation_id = addedSugarsEvaluationId;
    }

    if (nutrientResolutionEvaluationId !== null) {
        servingBody.nutrient_resolution_evaluation_id = nutrientResolutionEvaluationId;
    }

    const calc004Res = await requestJson(`/api/nutrition-calculations/${calc003Id}/serving-daily-value-calculations`, {
        method: 'POST',
        body: servingBody,
    });

    if (!calc004Res.ok) {
        const firstFieldMsg = calc004Res.error?.fields?.[0]?.message;
        stages.push({ stage: 'SERVING_004', state: 'FAILED', cause: firstFieldMsg || calc004Res.error.message });
        stages.push({ stage: 'DECLARED_005', state: 'SKIPPED', cause: 'Depende do cálculo por porção.' });
        return {
            recipeSaved: true,
            recipeId,
            report: { recipeId, stages, declaredCalculation: null },
        };
    }

    const calc004Id = Number(calc004Res.data?.data?.id);
    stages.push({ stage: 'SERVING_004', state: 'DONE', cause: null, resourceId: calc004Id });

    // Etapa 005 — Valores para declaração (arredondamento e quantidades não significativas)
    const calc005Res = await requestJson(`/api/serving-daily-value-calculations/${calc004Id}/declared-nutrition-calculations`, {
        method: 'POST',
        body: {
            regulatory_declaration_profile_id: refs.regulatoryDeclarationProfileId,
        },
    });

    if (!calc005Res.ok) {
        const firstFieldMsg = calc005Res.error?.fields?.[0]?.message;
        stages.push({ stage: 'DECLARED_005', state: 'FAILED', cause: firstFieldMsg || calc005Res.error.message });
        return {
            recipeSaved: true,
            recipeId,
            report: { recipeId, stages, declaredCalculation: null },
        };
    }

    const declaredCalculation = calc005Res.data?.data ?? null;
    stages.push({
        stage: 'DECLARED_005',
        state: 'DONE',
        cause: null,
        resourceId: declaredCalculation?.id ?? null,
    });

    return {
        recipeSaved: true,
        recipeId,
        report: { recipeId, stages, declaredCalculation },
    };
}
