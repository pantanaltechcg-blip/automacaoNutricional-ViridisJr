import { requestJson } from '../api.js';
import { extractLabelReadiness, renderDeclaredTable } from './table-format.js';

export async function init() {
    const root = document.getElementById('label-app');
    if (!root) {
        return;
    }

    const declaredId = root.dataset.declaredId;
    const pdfUrl = root.dataset.pdfUrl || `/rotulos/${encodeURIComponent(declaredId)}/pdf`;
    const regulatoryPendingUrl = root.dataset.regulatoryPendingUrl || null;
    const portionValueNum = Number(root.dataset.portionValue || 0);
    const banner = document.getElementById('label-readiness-banner');
    const saveFeedback = document.getElementById('label-save-feedback');
    const servingsHint = document.getElementById('label-servings-hint');
    const tableEl = document.querySelector('[data-nutrition-table]');

    const previewName = document.querySelector('[data-preview-product-name]');
    const previewSaleDenomination = document.querySelector('[data-preview-sale-denomination]');
    const previewIngs = document.querySelector('[data-preview-ingredients]');
    const previewAllergens = document.querySelector('[data-preview-allergens]');
    const previewFooter = document.querySelector('[data-preview-footer]');
    const previewLegalName = document.querySelector('[data-preview-legal-name]');
    const previewTaxpayerDocument = document.querySelector('[data-preview-taxpayer-document]');
    const previewBusinessAddress = document.querySelector('[data-preview-business-address]');
    const previewConservation = document.querySelector('[data-preview-conservation]');

    const productNameEl = document.getElementById('label-product-name');
    const saleDenominationEl = document.getElementById('label-sale-denomination');
    const ingredientsEl = document.getElementById('label-ingredients-list');
    const allergensEl = document.getElementById('label-allergens-notice');
    const legalNameEl = document.getElementById('label-legal-name');
    const taxpayerDocumentEl = document.getElementById('label-taxpayer-document');
    const businessAddressEl = document.getElementById('label-business-address');
    const conservationInstructionsEl = document.getElementById('label-conservation-instructions');
    const transparentNutritionTableEl = document.getElementById('label-transparent-nutrition-table');
    const servingsEl = document.getElementById('label-servings-text');
    const netWeightEl = document.getElementById('label-net-weight');
    const batchEl = document.getElementById('label-batch-code');
    const expiryEl = document.getElementById('label-expiry-date');
    const contactEl = document.getElementById('label-contact');
    const layoutEl = document.getElementById('label-layout-model');
    const fontSizeEl = document.getElementById('label-font-size');
    const widthEl = document.getElementById('label-width-cm');
    const heightEl = document.getElementById('label-height-cm');
    const fileNameEl = document.getElementById('label-file-name');
    const saveBtn = document.getElementById('save-label-config-btn');
    const downloadBtn = document.getElementById('download-pdf-btn');

    if (!declaredId) {
        return;
    }

    function showSaveFeedback(message, tone = 'success') {
        if (!saveFeedback) {
            return;
        }
        saveFeedback.className = 'rounded-xl border px-4 py-3 text-xs ' + (
            tone === 'success'
                ? 'border-rn-border-strong/40 bg-rn-surface-soft text-rn-ink'
                : 'border-rn-danger/30 bg-red-50 text-rn-danger'
        );
        saveFeedback.textContent = message;
        saveFeedback.classList.remove('hidden');
    }

    function readFormPayload() {
        return {
            product_name: String(productNameEl?.value ?? '').trim(),
            sale_denomination: String(saleDenominationEl?.value ?? '').trim(),
            ingredients_list: String(ingredientsEl?.value ?? '').trim(),
            allergens_notice: String(allergensEl?.value ?? '').trim(),
            legal_name: String(legalNameEl?.value ?? '').trim(),
            taxpayer_document: String(taxpayerDocumentEl?.value ?? '').trim(),
            business_address: String(businessAddressEl?.value ?? '').trim(),
            conservation_instructions: String(conservationInstructionsEl?.value ?? '').trim(),
            transparent_nutrition_table: Boolean(transparentNutritionTableEl?.checked),
            servings_per_package_text: String(servingsEl?.value ?? '').trim(),
            net_weight_label: String(netWeightEl?.value ?? '').trim(),
            batch_code: String(batchEl?.value ?? '').trim(),
            expiry_date: String(expiryEl?.value ?? '').trim(),
            manufacturer_contact: String(contactEl?.value ?? '').trim(),
            layout_model: layoutEl?.value || 'VERTICAL',
            font_size_pt: Number(fontSizeEl?.value || 10),
            label_width_cm: Number(widthEl?.value || 10),
            label_height_cm: Number(heightEl?.value || 15),
            file_name: String(fileNameEl?.value ?? '').trim(),
        };
    }

    let servingsEditedManually = Boolean(String(servingsEl?.value ?? '').trim());

    function computeServingsFromNetWeight(netWeightText) {
        if (!portionValueNum || portionValueNum <= 0) {
            return null;
        }
        const match = String(netWeightText || '').replace(',', '.').match(/(\d+(?:\.\d+)?)/);
        if (!match) {
            return null;
        }
        const netNum = Number(match[1]);
        if (!Number.isFinite(netNum) || netNum <= 0) {
            return null;
        }
        const exact = netNum / portionValueNum;
        const rounded = Math.round(exact);
        if (rounded <= 0) {
            return null;
        }
        const isExact = Math.abs(exact - rounded) < 1e-6;
        return isExact ? String(rounded) : `Cerca de ${rounded}`;
    }

    function syncPreview() {
        const cfg = readFormPayload();
        if (previewName) {
            previewName.textContent = cfg.product_name || '—';
        }
        if (previewSaleDenomination) {
            previewSaleDenomination.textContent = cfg.sale_denomination ? `Denominação de venda: ${cfg.sale_denomination}` : '';
            previewSaleDenomination.classList.toggle('hidden', cfg.sale_denomination === '');
        }
        if (previewIngs) {
            previewIngs.replaceChildren();
            previewIngs.classList.toggle('hidden', cfg.ingredients_list === '');
            if (cfg.ingredients_list) {
                const heading = document.createElement('strong');
                heading.className = 'text-rn-ink';
                heading.textContent = 'INGREDIENTES: ';
                previewIngs.append(heading, document.createTextNode(cfg.ingredients_list));
            }
        }
        if (previewAllergens) {
            previewAllergens.textContent = cfg.allergens_notice.toUpperCase();
            previewAllergens.classList.toggle('hidden', cfg.allergens_notice === '');
        }
        const updateOptionalLine = (element, label, value) => {
            if (!element) {
                return;
            }
            element.textContent = value ? `${label}: ${value}` : '';
            element.classList.toggle('hidden', value === '');
        };
        updateOptionalLine(previewLegalName, 'Razão social', cfg.legal_name);
        updateOptionalLine(previewTaxpayerDocument, 'CPF/CNPJ', cfg.taxpayer_document);
        updateOptionalLine(previewBusinessAddress, 'Endereço', cfg.business_address);
        updateOptionalLine(previewConservation, 'Conservação', cfg.conservation_instructions);
        if (tableEl) {
            tableEl.style.backgroundColor = cfg.transparent_nutrition_table ? 'transparent' : '#fff';
        }
        if (servingsHint) {
            servingsHint.classList.toggle('hidden', cfg.servings_per_package_text !== '');
        }
        if (tableEl) {
            const servingsSpan = tableEl.querySelector('[data-table-servings]');
            if (servingsSpan) {
                servingsSpan.textContent = cfg.servings_per_package_text || '—';
            }
        }
        if (previewFooter) {
            const parts = [
                cfg.batch_code ? `Lote: ${cfg.batch_code}` : null,
                cfg.expiry_date ? `Validade: ${cfg.expiry_date}` : null,
                cfg.net_weight_label || null,
                cfg.manufacturer_contact || null,
            ].filter(Boolean);
            previewFooter.textContent = parts.length > 0 ? parts.join(' · ') : 'Lote, validade, peso líquido e contato são opcionais.';
        }
    }

    async function saveConfig() {
        const payload = readFormPayload();
        if (!payload.product_name) {
            showSaveFeedback('Informe o nome do produto antes de salvar.', 'error');
            return false;
        }
        const res = await requestJson(`/api/declared-nutrition-calculations/${encodeURIComponent(declaredId)}/label-configuration`, {
            method: 'PUT',
            body: payload,
        });
        if (!res.ok) {
            const firstErr = res.error?.fields?.[0]?.message || res.error?.message;
            showSaveFeedback(firstErr || 'Não foi possível salvar a configuração do rótulo.', 'error');
            return false;
        }
        if (res.data?.data?.file_name && fileNameEl) {
            fileNameEl.value = res.data.data.file_name;
        }
        showSaveFeedback('Configuração do rótulo salva com sucesso.', 'success');
        return true;
    }

    async function loadDeclared() {
        const res = await requestJson(`/api/declared-nutrition-calculations/${encodeURIComponent(declaredId)}`);
        if (!res.ok) {
            if (banner) {
                banner.classList.remove('hidden');
                const msg = document.createElement('span');
                msg.textContent = res.error.message;
                banner.replaceChildren(msg);
                if (res.error.retryable) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.textContent = 'Tentar novamente';
                    btn.className = 'ml-3 rounded-lg border border-current px-3 py-1 text-xs font-medium cursor-pointer';
                    btn.addEventListener('click', loadDeclared);
                    banner.appendChild(btn);
                }
            }
            return;
        }

        const declared = res.data?.data;
        renderDeclaredTable(tableEl, declared, {
            servingsPerPackageText: String(servingsEl?.value ?? '').trim() || '—',
        });

        const readiness = extractLabelReadiness(declared);
        if (!readiness.ready && banner) {
            banner.classList.remove('hidden');
            banner.className = 'rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-rn-ink';
            const title = document.createElement('p');
            title.className = 'font-semibold text-amber-900';
            title.textContent = 'Resultado não apto à rotulagem definitiva (o PDF será marcado como rascunho técnico).';
            banner.replaceChildren(title);
            readiness.causes.forEach((c) => {
                const p = document.createElement('p');
                p.className = 'mt-1 text-amber-900/90';
                p.textContent = c;
                banner.appendChild(p);
            });
            if (regulatoryPendingUrl) {
                const actions = document.createElement('div');
                actions.className = 'mt-3';
                const resolveLink = document.createElement('a');
                resolveLink.href = regulatoryPendingUrl;
                resolveLink.className = 'inline-flex items-center rounded-xl bg-amber-900 hover:bg-amber-950 text-white px-3.5 py-2 text-xs font-semibold transition-colors';
                resolveLink.textContent = 'Resolver pendências regulatórias';
                actions.appendChild(resolveLink);
                banner.appendChild(actions);
            }
        }
    }

    if (servingsEl) {
        servingsEl.addEventListener('input', () => {
            servingsEditedManually = String(servingsEl.value ?? '').trim() !== '';
        });
    }

    if (netWeightEl) {
        netWeightEl.addEventListener('input', () => {
            if (!servingsEditedManually && servingsEl) {
                const suggested = computeServingsFromNetWeight(netWeightEl.value);
                if (suggested) {
                    servingsEl.value = suggested;
                }
            }
        });
    }

    [
        productNameEl, saleDenominationEl, ingredientsEl, allergensEl, legalNameEl,
        taxpayerDocumentEl, businessAddressEl, conservationInstructionsEl,
        transparentNutritionTableEl, servingsEl, netWeightEl,
        batchEl, expiryEl, contactEl, layoutEl, fontSizeEl, widthEl, heightEl, fileNameEl,
    ].forEach((el) => {
        if (el) {
            el.addEventListener('input', syncPreview);
            el.addEventListener('change', syncPreview);
        }
    });

    if (saveBtn) {
        saveBtn.addEventListener('click', async () => {
            saveBtn.disabled = true;
            saveBtn.textContent = 'Salvando...';
            try {
                await saveConfig();
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Salvar configuração do rótulo';
            }
        });
    }

    if (downloadBtn) {
        downloadBtn.addEventListener('click', async () => {
            if (servingsEl && String(servingsEl.value ?? '').trim() === '') {
                const suggested = computeServingsFromNetWeight(netWeightEl?.value);
                if (suggested) {
                    servingsEl.value = suggested;
                    syncPreview();
                } else {
                    showSaveFeedback('Informe "Porções / embalagem" (ou o Peso líquido da embalagem) antes de baixar o PDF — campo obrigatório pela RDC 429/2020.', 'error');
                    servingsEl.focus();
                    return;
                }
            }
            downloadBtn.disabled = true;
            downloadBtn.textContent = 'Gerando PDF...';
            try {
                const ok = await saveConfig();
                if (ok) {
                    window.location.assign(pdfUrl);
                }
            } finally {
                downloadBtn.disabled = false;
                downloadBtn.textContent = 'Baixar PDF';
            }
        });
    }

    await loadDeclared();
    syncPreview();
}
