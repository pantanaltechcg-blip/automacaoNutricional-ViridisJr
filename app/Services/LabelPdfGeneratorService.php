<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\DeclaredNutritionCalculationResource;
use App\Models\DeclaredNutritionCalculation;
use Illuminate\Http\Request;

class LabelPdfGeneratorService
{
    private const PT_PER_CM = 28.3464567;

    public function __construct(
        private DeclaredNutritionCalculationService $declaredService,
        private LabelConfigurationService $configService,
    ) {}

    /**
     * Gera o binário PDF (PDF 1.4 vetorial puro) do rótulo nutricional formatado conforme ANVISA.
     *
     * @return array{binary: string, file_name: string}
     */
    public function generate(DeclaredNutritionCalculation $declared): array
    {
        $loaded = $this->declaredService->retrieve($declared);
        $payload = (new DeclaredNutritionCalculationResource($loaded))->toArray(new Request);
        $config = $this->configService->retrieveOrBuildDefault($loaded);

        $widthCm = max(4.0, min(50.0, (float) $config['label_width_cm']));
        $heightCm = max(4.0, min(50.0, (float) $config['label_height_cm']));
        $pageW = round($widthCm * self::PT_PER_CM, 2);
        $pageH = round($heightCm * self::PT_PER_CM, 2);

        $baseFontSize = max(6.0, min(14.0, (float) $config['font_size_pt']));
        $margin = 14.0;
        $contentW = $pageW - ($margin * 2);

        $ops = [];
        $y = $pageH - $margin;

        $saleDenomination = trim((string) ($config['sale_denomination'] ?? ''));
        // O modelo de referência começa diretamente pela tabela nutricional.
        $rows = $this->extractTableRows($payload);
        $baseLabel = ($payload['yield']['unit'] ?? 'g') === 'ml' ? '100 ml' : '100 g';
        $portionValue = $payload['portion']['value'] ?? '—';
        $portionUnit = $payload['portion']['unit'] ?? '';
        $portionColumnLabel = trim("{$portionValue} {$portionUnit}");
        $household = $payload['portion']['household_measure'] ?? null;
        $portionDisplay = $household !== null && trim((string) $household) !== ''
            ? "{$portionValue} {$portionUnit} ({$household})"
            : trim("{$portionValue} {$portionUnit}");
        $servingsText = trim((string) ($config['servings_per_package_text'] ?? '—'));
        if ($servingsText === '') {
            $servingsText = '—';
        }

        $layout = (string) ($config['layout_model'] ?? 'VERTICAL');
        if ($layout === 'LINEAR') {
            $y = $this->drawLinearNutritionBlock(
                $ops,
                $rows,
                $baseLabel,
                $portionDisplay,
                $servingsText,
                $margin,
                $y,
                $contentW,
                $baseFontSize,
                (bool) ($config['transparent_nutrition_table'] ?? false),
            );
        } elseif ($layout === 'HORIZONTAL') {
            $y = $this->drawHorizontalNutritionTable(
                $ops,
                $rows,
                $baseLabel,
                $portionDisplay,
                $portionColumnLabel,
                $servingsText,
                $margin,
                $y,
                $contentW,
                $baseFontSize,
                (bool) ($config['transparent_nutrition_table'] ?? false),
            );
        } else {
            $y = $this->drawReferenceStyleNutritionTable(
                $ops,
                $rows,
                $baseLabel,
                $portionDisplay,
                $portionColumnLabel,
                $servingsText,
                $margin,
                $y,
                $contentW,
                $baseFontSize,
                (bool) ($config['transparent_nutrition_table'] ?? false),
            );
        }

        $y -= 14.0;

        $bodySize = max(6.0, $baseFontSize - 1.5);
        if ($saleDenomination !== '') {
            $y = $this->drawLabeledParagraph(
                $ops,
                'Denominação de venda',
                $saleDenomination,
                $margin,
                $y,
                $contentW,
                max(5.5, $baseFontSize - 2.0),
            );
        }

        $ingredientsText = trim((string) ($config['ingredients_list'] ?? ''));
        if ($ingredientsText !== '') {
            $y = $this->drawLabeledParagraph(
                $ops,
                'Ingredientes',
                $ingredientsText,
                $margin,
                $y,
                $contentW,
                $bodySize,
            );
            $y -= 2.0;
        }

        $allergensText = trim((string) ($config['allergens_notice'] ?? ''));
        if ($allergensText !== '') {
            $allergenSize = max(6.0, $baseFontSize - 1.5);
            $y = $this->drawJustifiedParagraph(
                $ops,
                mb_strtoupper($allergensText),
                $margin,
                $y,
                $contentW,
                $allergenSize,
                true,
            );
            $y -= 3.0;
        }

        $metaSize = max(5.5, $baseFontSize - 2.0);
        foreach ([
            ['Razão social', $config['legal_name'] ?? ''],
            ['CPF/CNPJ', $config['taxpayer_document'] ?? ''],
            ['Endereço', $config['business_address'] ?? ''],
        ] as [$label, $value]) {
            $value = trim((string) $value);
            if ($value !== '') {
                $y = $this->drawLabeledParagraph($ops, $label, $value, $margin, $y, $contentW, $metaSize);
            }
        }

        // O peso líquido ganha destaque; lote, validade e contato ficam na linha seguinte.
        $netWeight = trim((string) ($config['net_weight_label'] ?? ''));
        if ($netWeight !== '') {
            $y -= 2.0;
            $netWeight = preg_replace('/^peso\s+l[ií]quido\s*:\s*/iu', '', $netWeight) ?? $netWeight;
            $ops[] = $this->drawText('PESO LÍQUIDO: '.$netWeight, $margin, $y, $metaSize + 0.5, true);
            $y -= ($metaSize + 2.0);
        }

        $metaParts = array_values(array_filter([
            $this->prefixed('Lote: ', $config['batch_code'] ?? ''),
            $this->prefixed('Validade: ', $config['expiry_date'] ?? ''),
            $this->prefixed('SAC: ', $config['manufacturer_contact'] ?? ''),
        ], static fn (string $v): bool => $v !== ''));

        if ($metaParts !== []) {
            $y -= 1.0;
            foreach ($this->wrapMetaParts($metaParts, $contentW, $metaSize) as $line) {
                $ops[] = $this->drawText($line, $margin, $y, $metaSize, false);
                $y -= ($metaSize + 2.0);
            }
        }

        $conservationInstructions = trim((string) ($config['conservation_instructions'] ?? ''));
        if ($conservationInstructions !== '') {
            $y -= 1.0;
            $conservationText = preg_match('/^conservar\b/i', $conservationInstructions) === 1
                ? $conservationInstructions
                : 'Conservar '.$conservationInstructions;
            foreach ($this->wrapText($conservationText, $contentW, $metaSize, false) as $line) {
                $ops[] = $this->drawText($line, $margin, $y, $metaSize, false);
                $y -= ($metaSize + 2.0);
            }
        }

        // 6. Aviso de rascunho se não apto à rotulagem
        if (! ($payload['is_label_ready'] ?? false)) {
            $warnSize = max(5.5, $baseFontSize - 2.5);
            $y -= 4.0;
            $ops[] = '0.75 0.12 0.12 rg';
            $ops[] = $this->drawCenteredText('RASCUNHO — NÃO APTO À ROTULAGEM DEFINITIVA', $pageW / 2, $y, $warnSize, true);
            $ops[] = '0 0 0 rg';
            $y -= ($warnSize + 4.0);
        }

        // A altura configurada funciona como mínimo: amplia a página quando
        // necessário para manter o conteúdo e o rodapé dentro da área imprimível.
        [$pageH, $ops] = $this->fitPageHeightToContent($pageH, $y, $margin, $ops);

        $stream = implode("\n", $ops);
        $binary = $this->assemblePdf($pageW, $pageH, $stream);

        $fileName = trim((string) ($config['file_name'] ?? 'rotulo-nutricional.pdf'));
        if ($fileName === '') {
            $fileName = 'rotulo-nutricional.pdf';
        }

        return [
            'binary' => $binary,
            'file_name' => $fileName,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{label: string, base: string, portion: string, vd: string, indent: int|bool}>
     */
    private function extractTableRows(array $payload): array
    {
        $componentsByMap = [];
        foreach ($payload['components'] ?? [] as $comp) {
            if (is_array($comp) && isset($comp['map_code'])) {
                $componentsByMap[$comp['map_code']] = $comp;
            }
        }

        $dailyByVdr = [];
        foreach ($payload['daily_values'] ?? [] as $dv) {
            if (is_array($dv) && isset($dv['vdr_code'])) {
                $dailyByVdr[$dv['vdr_code']] = $dv;
            }
        }

        $formatVd = static function (?array $dv): string {
            if ($dv === null) {
                return '—';
            }
            if (($dv['availability'] ?? null) === 'NO_NORMATIVE_VDR') {
                return '';
            }
            $display = $dv['declared_percentage']['display'] ?? null;

            if ($display === null || trim((string) $display) === '') {
                return '—';
            }

            $display = trim((string) $display);

            return str_ends_with($display, '%') ? $display : "{$display}%";
        };

        $formatNum = static fn (mixed $val): string => $val === null
            ? '—'
            : str_replace('.', ',', (string) $val);

        $energy100 = $payload['energy']['reference_100']['declared']['display'] ?? null;
        $energyPortion = $payload['energy']['portion']['declared']['display'] ?? null;

        $rows = [
            [
                'label' => 'Valor energético (kcal)',
                'base' => $formatNum($energy100),
                'portion' => $formatNum($energyPortion),
                'vd' => $formatVd($dailyByVdr['VDR-001'] ?? null),
                'indent' => 0,
            ],
        ];

        $specs = [
            ['MAP-002', 'VDR-002', 'Carboidratos (g)', 0],
            ['MAP-003', 'VDR-003', 'Açúcares totais (g)', 1],
            ['MAP-004', 'VDR-004', 'Açúcares adicionados (g)', 2],
            ['MAP-005', 'VDR-005', 'Proteínas (g)', 0],
            ['MAP-006', 'VDR-006', 'Gorduras totais (g)', 0],
            ['MAP-007', 'VDR-007', 'Gorduras saturadas (g)', 1],
            ['MAP-008', 'VDR-008', 'Gorduras trans (g)', 1],
            ['MAP-009', 'VDR-009', 'Fibra alimentar (g)', 0],
            ['MAP-010', 'VDR-010', 'Sódio (mg)', 0],
        ];

        foreach ($specs as [$mapCode, $vdrCode, $label, $indent]) {
            $comp = $componentsByMap[$mapCode] ?? null;
            $baseVal = $comp['reference_100']['declared']['display'] ?? null;
            $portionVal = $comp['portion']['declared']['display'] ?? null;

            $rows[] = [
                'label' => $label,
                'base' => $formatNum($baseVal),
                'portion' => $formatNum($portionVal),
                'vd' => $formatVd($dailyByVdr[$vdrCode] ?? null),
                'indent' => $indent,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $ops
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: bool}>  $rows
     */
    private function drawVerticalNutritionTable(
        array &$ops,
        array $rows,
        string $baseLabel,
        string $portionDisplay,
        string $servingsText,
        float $x,
        float $topY,
        float $width,
        float $baseFontSize,
        bool $transparentBackground,
    ): float {
        $tableOpsStart = count($ops);
        $fontSize = max(5.5, min(9.5, $baseFontSize - 1.5));
        $headerSize = $fontSize + 1.0;
        $rowH = $fontSize + 4.5;
        $pad = 4.0;

        $colVdW = max(28.0, $width * 0.14);
        $colPortionW = max(36.0, $width * 0.18);
        $colBaseW = max(36.0, $width * 0.18);

        $colBaseRight = $x + $width - $colVdW - $colPortionW - $pad;
        $colPortionRight = $x + $width - $colVdW - $pad;
        $colVdRight = $x + $width - $pad;

        $y = $topY;
        $tableTop = $y;

        // Cabeçalho INFORMAÇÃO NUTRICIONAL
        $y -= ($headerSize + 3.0);
        $ops[] = $this->drawText('INFORMAÇÃO NUTRICIONAL', $x + $pad, $y, $headerSize, true);
        $y -= 4.0;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, 1.5);

        // Porções por embalagem & Porção
        $subSize = max(5.0, $fontSize - 0.5);
        $y -= ($subSize + 3.0);
        $ops[] = $this->drawText("Porções por embalagem: {$servingsText}", $x + $pad, $y, $subSize, false);
        $y -= ($subSize + 2.5);
        $ops[] = $this->drawText("Porção: {$portionDisplay}", $x + $pad, $y, $subSize, false);
        $y -= 4.0;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, 1.2);

        // Cabeçalho das colunas
        $y -= ($fontSize + 3.0);
        $ops[] = $this->drawRightText($baseLabel, $colBaseRight, $y, $fontSize, true);
        $ops[] = $this->drawRightText('Porção', $colPortionRight, $y, $fontSize, true);
        $ops[] = $this->drawRightText('%VD*', $colVdRight, $y, $fontSize, true);
        $y -= 3.5;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, 0.8);

        // Linhas dos nutrientes
        foreach ($rows as $idx => $row) {
            $y -= ($rowH - 2.0);
            $labelX = $x + $pad + ($row['indent'] ? 7.0 : 0.0);
            $ops[] = $this->drawText($row['label'], $labelX, $y, $fontSize, false);
            $ops[] = $this->drawRightText($row['base'], $colBaseRight, $y, $fontSize, false);
            $ops[] = $this->drawRightText($row['portion'], $colPortionRight, $y, $fontSize, false);
            $ops[] = $this->drawRightText($row['vd'], $colVdRight, $y, $fontSize, false);
            $y -= 2.5;
            if ($idx < count($rows) - 1) {
                $ops[] = $this->drawLine($x, $y, $x + $width, $y, 0.35);
            }
        }

        $ops[] = $this->drawLine($x, $y, $x + $width, $y, 1.0);

        // Rodapé *%VD (IN 75/2020 Anexo IX)
        $footSize = max(5.0, $fontSize - 1.2);
        $y -= ($footSize + 2.5);
        $footNote = '*Percentual de valores diários fornecidos pela porção.';
        foreach ($this->wrapText($footNote, $width - ($pad * 2), $footSize, false) as $line) {
            $ops[] = $this->drawText($line, $x + $pad, $y, $footSize, false);
            $y -= ($footSize + 1.8);
        }

        $tableBottom = $y - 1.5;
        $ops[] = sprintf('1.2 w %.2F %.2F %.2F %.2F re S', $x, $tableBottom, $width, $tableTop - $tableBottom);

        if (! $transparentBackground) {
            array_splice($ops, $tableOpsStart, 0, [$this->drawWhiteBackground($x, $tableBottom, $width, $tableTop - $tableBottom)]);
        }

        return $tableBottom;
    }

    /**
     * Draws the compact, boxed table shown in the supplied label reference.
     * The data values remain sourced exclusively from the declared calculation.
     *
     * @param  list<string>  $ops
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: int|bool}>  $rows
     */
    private function drawReferenceStyleNutritionTable(
        array &$ops,
        array $rows,
        string $baseLabel,
        string $portionDisplay,
        string $portionColumnLabel,
        string $servingsText,
        float $x,
        float $topY,
        float $width,
        float $baseFontSize,
        bool $transparentBackground,
    ): float {
        $tableOpsStart = count($ops);
        $fontSize = max(5.5, min(9.5, $baseFontSize - 1.5));
        $pad = 4.5;
        $indentStep = max(3.5, round($fontSize * 0.52, 2));
        $capHeight = $fontSize * 0.718;
        $heading = 'INFORMAÇÃO NUTRICIONAL';
        $headingWidthAtOnePoint = $this->estimateTextWidth($heading, 1.0, true);
        $headerSize = min(20.0, $fontSize + 10.0, ($width * 0.68) / $headingWidthAtOnePoint);
        $headerCap = $headerSize * 0.718;
        $rowHeight = max(12.4, $fontSize + 4.0);
        $headerRowHeight = max(13.0, $fontSize + 4.6);
        $columnHeaderFontSize = $fontSize + 0.5;
        $columnHeaderCap = $columnHeaderFontSize * 0.718;
        $innerRuleWidth = 0.6;
        $outerRuleWidth = 1.2;
        $dataBottomRuleWidth = 1.3;

        // Proporções extraídas do modelo de referência (55,3% | 14,35% | 14,35% | 16,0%).
        $labelWidth = $width * 0.553;
        $baseColumnWidth = $width * 0.1435;
        $portionColumnWidth = $width * 0.1435;
        $vdColumnWidth = $width - $labelWidth - $baseColumnWidth - $portionColumnWidth;
        $dividers = [
            $x + $labelWidth,
            $x + $labelWidth + $baseColumnWidth,
            $x + $labelWidth + $baseColumnWidth + $portionColumnWidth,
        ];
        $centers = [
            $x + ($labelWidth / 2),
            $dividers[0] + ($baseColumnWidth / 2),
            $dividers[1] + ($portionColumnWidth / 2),
            $dividers[2] + ($vdColumnWidth / 2),
        ];

        $titleTopPad = max(4.0, round($headerSize * 0.36, 2));
        $titleBottomPad = max(3.5, round($headerSize * 0.32, 2));
        $y = $topY - $titleTopPad - $headerCap;
        $ops[] = $this->drawCenteredText($heading, $x + ($width / 2), $y, $headerSize, true);
        $y -= $titleBottomPad;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, $innerRuleWidth);

        $portionFontSize = max(5.0, $fontSize);
        $portionLine = "Porções por embalagem: {$servingsText} • Porção: {$portionDisplay}";
        $portionLines = $this->wrapText($portionLine, $width - ($pad * 2), $portionFontSize, false);
        if (count($portionLines) === 1) {
            $portionBandHeight = max(13.0, $portionFontSize + 4.6);
            $portionCap = $portionFontSize * 0.718;
            $portionBaseline = $y - (($portionBandHeight + $portionCap) / 2);
            $ops[] = $this->drawText($portionLines[0], $x + $pad, $portionBaseline, $portionFontSize, false);
            $y -= $portionBandHeight;
        } else {
            $y -= ($portionFontSize + 2.6);
            foreach ($portionLines as $index => $line) {
                $ops[] = $this->drawText($line, $x + $pad, $y, $portionFontSize, false);
                $y -= $index === array_key_last($portionLines)
                    ? 3.2
                    : ($portionFontSize + 2.0);
            }
        }

        // Tarja preta compacta ligada diretamente ao topo das linhas verticais das colunas.
        $bandHeight = max(3.5, round($rowHeight * 0.32, 2));
        $bandBottom = $y - $bandHeight;
        $ops[] = $this->drawFilledRect($x, $bandBottom, $width, $bandHeight, 0.0, 0.0, 0.0);
        $y = $bandBottom;

        $tableTop = $topY;
        $headerTop = $bandBottom;
        $headerBaseline = $y - (($headerRowHeight + $columnHeaderCap) / 2);
        $ops[] = $this->drawCenteredText($baseLabel, $centers[1], $headerBaseline, $columnHeaderFontSize, true);
        $ops[] = $this->drawCenteredText($portionColumnLabel, $centers[2], $headerBaseline, $columnHeaderFontSize, true);
        $ops[] = $this->drawCenteredText('%VD*', $centers[3], $headerBaseline, $columnHeaderFontSize, true);
        $y -= $headerRowHeight;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, $innerRuleWidth);

        $lastRowIndex = count($rows) - 1;
        foreach ($rows as $index => $row) {
            // Centraliza a altura visual das letras maiúsculas dentro da célula.
            $baseline = $y - (($rowHeight + $capHeight) / 2);
            $indentLevel = is_int($row['indent']) ? max(0, $row['indent']) : ($row['indent'] ? 1 : 0);
            $labelX = $x + $pad + ($indentLevel * $indentStep);
            if ($row['label'] === 'Gorduras trans (g)') {
                $ops[] = $this->drawText('Gorduras ', $labelX, $baseline, $fontSize, false);
                $transX = $labelX + $this->estimateTextWidth('Gorduras ', $fontSize, false);
                $ops[] = $this->drawItalicText('trans', $transX, $baseline, $fontSize);
                $suffixX = $transX + $this->estimateTextWidth('trans', $fontSize, false);
                $ops[] = $this->drawText(' (g)', $suffixX, $baseline, $fontSize, false);
            } else {
                $ops[] = $this->drawText($row['label'], $labelX, $baseline, $fontSize, false);
            }
            $ops[] = $this->drawCenteredText($row['base'], $centers[1], $baseline, $fontSize, false);
            $ops[] = $this->drawCenteredText($row['portion'], $centers[2], $baseline, $fontSize, false);
            $ops[] = $this->drawCenteredText($row['vd'], $centers[3], $baseline, $fontSize, false);
            $y -= $rowHeight;
            $ruleWidth = $index === $lastRowIndex ? $dataBottomRuleWidth : $innerRuleWidth;
            $ops[] = $this->drawLine($x, $y, $x + $width, $y, $ruleWidth);
        }

        $dataBottom = $y;
        foreach ($dividers as $dividerX) {
            $ops[] = $this->drawLine($dividerX, $dataBottom, $dividerX, $headerTop, $innerRuleWidth);
        }

        $footSize = max(5.0, $fontSize - 1.5);
        $footnote = '*Percentual de valores diários fornecidos pela porção.';
        $footLines = $this->wrapText($footnote, $width - ($pad * 2), $footSize, false);
        if (count($footLines) === 1) {
            $footBandHeight = max(12.6, $footSize + 5.6);
            $footCap = $footSize * 0.718;
            $footBaseline = $y - (($footBandHeight + $footCap) / 2);
            $ops[] = $this->drawText($footLines[0], $x + $pad, $footBaseline, $footSize, false);
            $y -= $footBandHeight;
        } else {
            $y -= ($footSize + 2.8);
            foreach ($footLines as $index => $line) {
                $ops[] = $this->drawText($line, $x + $pad, $y, $footSize, false);
                $y -= $index === array_key_last($footLines)
                    ? 3.2
                    : ($footSize + 1.8);
            }
        }

        $tableBottom = $y;
        $ops[] = sprintf('%.2F w %.2F %.2F %.2F %.2F re S', $outerRuleWidth, $x, $tableBottom, $width, $tableTop - $tableBottom);

        if (! $transparentBackground) {
            array_splice($ops, $tableOpsStart, 0, [$this->drawWhiteBackground($x, $tableBottom, $width, $tableTop - $tableBottom)]);
        }

        return $tableBottom;
    }

    /**
     * Desenha o modelo horizontal: os nutrientes são divididos em dois blocos lado a lado,
     * cada um com as colunas de 100 g/ml, porção e %VD. A fonte é reduzida até os rótulos
     * caberem na largura disponível e, abaixo do mínimo legível, o rótulo quebra em linhas.
     *
     * @param  list<string>  $ops
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: int|bool}>  $rows
     */
    private function drawHorizontalNutritionTable(
        array &$ops,
        array $rows,
        string $baseLabel,
        string $portionDisplay,
        string $portionColumnLabel,
        string $servingsText,
        float $x,
        float $topY,
        float $width,
        float $baseFontSize,
        bool $transparentBackground,
    ): float {
        $tableOpsStart = count($ops);
        $pad = 4.0;
        $cellPad = 2.0;
        $minFontSize = 5.0;
        $innerRuleWidth = 0.6;
        $outerRuleWidth = 1.2;
        $halfWidth = $width / 2;
        $columnHeaders = [$baseLabel, $portionColumnLabel, '%VD*'];

        $indentLevelOf = static fn (array $row): int => is_int($row['indent'])
            ? max(0, $row['indent'])
            : ($row['indent'] ? 1 : 0);

        $fontSize = max(5.5, min(9.5, $baseFontSize - 1.5));
        while (true) {
            $indentStep = max(2.5, round($fontSize * 0.52, 2));
            $valueColumnWidth = 0.0;
            foreach ($columnHeaders as $columnHeader) {
                $valueColumnWidth = max($valueColumnWidth, $this->estimateTextWidth($columnHeader, $fontSize + 0.5, true));
            }
            $widestLabel = 0.0;
            foreach ($rows as $row) {
                foreach ([$row['base'], $row['portion'], $row['vd']] as $value) {
                    $valueColumnWidth = max($valueColumnWidth, $this->estimateTextWidth($value, $fontSize, false));
                }
                $widestLabel = max(
                    $widestLabel,
                    $this->estimateTextWidth($row['label'], $fontSize, false) + ($indentLevelOf($row) * $indentStep),
                );
            }
            $valueColumnWidth += $cellPad * 2;
            $labelColumnWidth = $halfWidth - ($valueColumnWidth * 3);

            if ($widestLabel + ($pad * 2) <= $labelColumnWidth || $fontSize <= $minFontSize) {
                break;
            }
            $fontSize = max($minFontSize, $fontSize - 0.25);
        }

        $capHeight = $fontSize * 0.718;
        $lineHeight = $fontSize + 1.6;
        $columnHeaderFontSize = $fontSize + 0.5;
        $headerRowHeight = max(11.0, $fontSize + 4.6);

        $heading = 'INFORMAÇÃO NUTRICIONAL';
        $headerSize = min(20.0, $fontSize + 8.0, ($width * 0.5) / $this->estimateTextWidth($heading, 1.0, true));
        $y = $topY - max(4.0, round($headerSize * 0.36, 2)) - ($headerSize * 0.718);
        $ops[] = $this->drawCenteredText($heading, $x + ($width / 2), $y, $headerSize, true);
        $y -= max(3.5, round($headerSize * 0.32, 2));
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, $innerRuleWidth);

        $portionLine = "Porções por embalagem: {$servingsText} • Porção: {$portionDisplay}";
        $y -= ($fontSize + 2.6);
        foreach ($this->wrapText($portionLine, $width - ($pad * 2), $fontSize, false) as $line) {
            $ops[] = $this->drawText($line, $x + $pad, $y, $fontSize, false);
            $y -= $lineHeight;
        }
        $y += $lineHeight - 3.2;

        $bandHeight = max(3.0, round($headerRowHeight * 0.3, 2));
        $y -= $bandHeight;
        $ops[] = $this->drawFilledRect($x, $y, $width, $bandHeight, 0.0, 0.0, 0.0);
        $headerTop = $y;

        $halfOrigins = [$x, $x + $halfWidth];
        $valueCenters = [];
        foreach ($halfOrigins as $halfIndex => $halfX) {
            foreach ([0, 1, 2] as $columnIndex) {
                $valueCenters[$halfIndex][$columnIndex] = $halfX + $labelColumnWidth + ($valueColumnWidth * ($columnIndex + 0.5));
            }
        }

        $headerBaseline = $y - (($headerRowHeight + ($columnHeaderFontSize * 0.718)) / 2);
        foreach ($halfOrigins as $halfIndex => $halfX) {
            foreach ($columnHeaders as $columnIndex => $columnHeader) {
                $ops[] = $this->drawCenteredText($columnHeader, $valueCenters[$halfIndex][$columnIndex], $headerBaseline, $columnHeaderFontSize, true);
            }
        }
        $y -= $headerRowHeight;
        $ops[] = $this->drawLine($x, $y, $x + $width, $y, $innerRuleWidth);

        $rowsPerHalf = (int) ceil(count($rows) / 2);
        $halves = [array_slice($rows, 0, $rowsPerHalf), array_slice($rows, $rowsPerHalf)];

        for ($rowIndex = 0; $rowIndex < $rowsPerHalf; $rowIndex++) {
            $cells = [];
            $lineCount = 1;
            foreach ($halves as $halfIndex => $halfRows) {
                $row = $halfRows[$rowIndex] ?? null;
                if ($row === null) {
                    continue;
                }
                $indent = $indentLevelOf($row) * $indentStep;
                $labelLines = $this->wrapText($row['label'], max(1.0, $labelColumnWidth - ($pad * 2) - $indent), $fontSize, false);
                $cells[$halfIndex] = ['row' => $row, 'indent' => $indent, 'lines' => $labelLines];
                $lineCount = max($lineCount, count($labelLines));
            }

            $rowHeight = max($fontSize + 4.0, ($lineCount * $lineHeight) + 2.4);
            foreach ($cells as $halfIndex => $cell) {
                $textBlockHeight = ((count($cell['lines']) - 1) * $lineHeight) + $capHeight;
                $baseline = $y - (($rowHeight - $textBlockHeight) / 2) - $capHeight;
                $labelX = $halfOrigins[$halfIndex] + $pad + $cell['indent'];

                foreach ($cell['lines'] as $lineIndex => $line) {
                    $lineBaseline = $baseline - ($lineIndex * $lineHeight);
                    if (count($cell['lines']) === 1 && $line === 'Gorduras trans (g)') {
                        $ops[] = $this->drawText('Gorduras ', $labelX, $lineBaseline, $fontSize, false);
                        $transX = $labelX + $this->estimateTextWidth('Gorduras ', $fontSize, false);
                        $ops[] = $this->drawItalicText('trans', $transX, $lineBaseline, $fontSize);
                        $ops[] = $this->drawText(' (g)', $transX + $this->estimateTextWidth('trans', $fontSize, false), $lineBaseline, $fontSize, false);
                    } else {
                        $ops[] = $this->drawText($line, $labelX, $lineBaseline, $fontSize, false);
                    }
                }

                foreach ([$cell['row']['base'], $cell['row']['portion'], $cell['row']['vd']] as $columnIndex => $value) {
                    $ops[] = $this->drawCenteredText($value, $valueCenters[$halfIndex][$columnIndex], $baseline, $fontSize, false);
                }
            }

            $y -= $rowHeight;
            $ops[] = $this->drawLine($x, $y, $x + $width, $y, $rowIndex === $rowsPerHalf - 1 ? 1.3 : $innerRuleWidth);
        }

        $dataBottom = $y;
        foreach ($halfOrigins as $halfX) {
            foreach ([0, 1, 2] as $columnIndex) {
                $dividerX = $halfX + $labelColumnWidth + ($valueColumnWidth * $columnIndex);
                $ops[] = $this->drawLine($dividerX, $dataBottom, $dividerX, $headerTop, $innerRuleWidth);
            }
        }
        $ops[] = $this->drawLine($x + $halfWidth, $dataBottom, $x + $halfWidth, $headerTop, $outerRuleWidth);

        $footSize = max(4.5, $fontSize - 1.5);
        $y -= ($footSize + 2.8);
        foreach ($this->wrapText('*Percentual de valores diários fornecidos pela porção.', $width - ($pad * 2), $footSize, false) as $line) {
            $ops[] = $this->drawText($line, $x + $pad, $y, $footSize, false);
            $y -= ($footSize + 1.8);
        }
        $y += ($footSize + 1.8) - 3.2;

        $tableBottom = $y;
        $ops[] = sprintf('%.2F w %.2F %.2F %.2F %.2F re S', $outerRuleWidth, $x, $tableBottom, $width, $topY - $tableBottom);

        if (! $transparentBackground) {
            array_splice($ops, $tableOpsStart, 0, [$this->drawWhiteBackground($x, $tableBottom, $width, $topY - $tableBottom)]);
        }

        return $tableBottom;
    }

    private function drawFilledRect(float $x, float $y, float $width, float $height, float $red, float $green, float $blue): string
    {
        return sprintf('q %.2F %.2F %.2F rg %.2F %.2F %.2F %.2F re f Q', $red, $green, $blue, $x, $y, $width, $height);
    }

    private function drawLinearNutritionBlock(
        array &$ops,
        array $rows,
        string $baseLabel,
        string $portionDisplay,
        string $servingsText,
        float $x,
        float $topY,
        float $width,
        float $baseFontSize,
        bool $transparentBackground,
    ): float {
        $tableOpsStart = count($ops);
        $fontSize = max(5.5, min(9.0, $baseFontSize - 1.5));
        $pad = 4.0;
        $y = $topY - ($fontSize + 3.0);

        $parts = ["INFORMAÇÃO NUTRICIONAL: Porções por embalagem: {$servingsText} · Porção: {$portionDisplay} · Por {$baseLabel} (porção, %VD*):"];
        foreach ($rows as $row) {
            $vdPart = $row['vd'] !== '' ? ', '.$row['vd'] : '';
            $parts[] = "{$row['label']} {$row['base']} ({$row['portion']}{$vdPart})";
        }
        $parts[] = '*Percentual de valores diários fornecidos pela porção.';

        $text = implode('; ', $parts);
        foreach ($this->wrapText($text, $width - ($pad * 2), $fontSize, false) as $line) {
            $ops[] = $this->drawText($line, $x + $pad, $y, $fontSize, false);
            $y -= ($fontSize + 2.2);
        }

        $bottom = $y - 2.0;
        $ops[] = sprintf('1.0 w %.2F %.2F %.2F %.2F re S', $x, $bottom, $width, $topY - $bottom);

        if (! $transparentBackground) {
            array_splice($ops, $tableOpsStart, 0, [$this->drawWhiteBackground($x, $bottom, $width, $topY - $bottom)]);
        }

        return $bottom;
    }

    private function drawWhiteBackground(float $x, float $y, float $width, float $height): string
    {
        return sprintf('q 1 1 1 rg %.2F %.2F %.2F %.2F re f Q', $x, $y, $width, $height);
    }

    /**
     * @param  list<string>  $ops
     */
    private function drawLabeledParagraph(
        array &$ops,
        string $label,
        string $text,
        float $x,
        float $topY,
        float $width,
        float $size,
        bool $boldText = false,
    ): float {
        $label = mb_strtoupper($label).':';
        $labelWidth = $this->estimateTextWidth($label.' ', $size, true);
        $bodyLines = $this->wrapTextWithFirstLineWidth(
            $text,
            max(1.0, $width - $labelWidth),
            $width,
            $size,
            $boldText,
        );
        $lineHeight = $size + 2.0;
        $y = $topY;

        $ops[] = $this->drawText($label, $x, $y, $size, true);
        $firstLine = array_shift($bodyLines) ?? '';
        if ($firstLine !== '') {
            $bodyX = $x + $labelWidth;
            $bodyWidth = $width - $labelWidth;
            $ops[] = $bodyLines === []
                ? $this->drawText($firstLine, $bodyX, $y, $size, $boldText)
                : $this->drawJustifiedText($firstLine, $bodyX, $y, $bodyWidth, $size, $boldText);
        }
        $y -= $lineHeight;

        foreach ($bodyLines as $index => $line) {
            $isLastLine = $index === array_key_last($bodyLines);
            $ops[] = $isLastLine
                ? $this->drawText($line, $x, $y, $size, $boldText)
                : $this->drawJustifiedText($line, $x, $y, $width, $size, $boldText);
            $y -= $lineHeight;
        }

        return $y - 1.0;
    }

    /**
     * @param  list<string>  $ops
     */
    private function drawJustifiedParagraph(
        array &$ops,
        string $text,
        float $x,
        float $topY,
        float $width,
        float $size,
        bool $bold,
    ): float {
        $lines = $this->wrapText($text, $width, $size, $bold);
        $lineHeight = $size + 2.0;
        $y = $topY;

        foreach ($lines as $index => $line) {
            $ops[] = $index === array_key_last($lines)
                ? $this->drawText($line, $x, $y, $size, $bold)
                : $this->drawJustifiedText($line, $x, $y, $width, $size, $bold);
            $y -= $lineHeight;
        }

        return $y - 1.0;
    }

    private function drawJustifiedText(string $text, float $x, float $y, float $width, float $size, bool $bold): string
    {
        $spaceCount = substr_count($text, ' ');
        if ($spaceCount === 0) {
            return $this->drawText($text, $x, $y, $size, $bold);
        }

        $extraSpacing = max(0.0, ($width - $this->estimateTextWidth($text, $size, $bold)) / $spaceCount);
        $font = $bold ? 'F2' : 'F1';
        $encoded = $this->encodePdfText($text);

        return sprintf('BT /%s %.2F Tf %.3F Tw %.2F %.2F Td (%s) Tj 0 Tw ET', $font, $size, $extraSpacing, $x, $y, $encoded);
    }

    private function drawLine(float $x1, float $y1, float $x2, float $y2, float $lineWidth): string
    {
        return sprintf('%.2F w %.2F %.2F m %.2F %.2F l S', $lineWidth, $x1, $y1, $x2, $y2);
    }

    private function drawText(string $text, float $x, float $y, float $size, bool $bold): string
    {
        $font = $bold ? 'F2' : 'F1';
        $encoded = $this->encodePdfText($text);

        return sprintf('BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $font, $size, $x, $y, $encoded);
    }

    private function drawItalicText(string $text, float $x, float $y, float $size): string
    {
        $encoded = $this->encodePdfText($text);

        return sprintf('BT /F3 %.2F Tf %.2F %.2F Td (%s) Tj ET', $size, $x, $y, $encoded);
    }

    private function drawCenteredText(string $text, float $centerX, float $y, float $size, bool $bold): string
    {
        $w = $this->estimateTextWidth($text, $size, $bold);

        return $this->drawText($text, max(4.0, $centerX - ($w / 2)), $y, $size, $bold);
    }

    private function drawRightText(string $text, float $rightX, float $y, float $size, bool $bold): string
    {
        $w = $this->estimateTextWidth($text, $size, $bold);

        return $this->drawText($text, max(4.0, $rightX - $w), $y, $size, $bold);
    }

    /**
     * Quebra metadados do rodapé por bloco (" | ") sem nunca iniciar uma linha com separador solto.
     *
     * @param  list<string>  $parts
     * @return list<string>
     */
    private function wrapMetaParts(array $parts, float $maxWidth, float $size): array
    {
        $lines = [];
        $current = '';

        foreach ($parts as $part) {
            $candidate = $current === '' ? $part : "{$current} | {$part}";
            if ($this->estimateTextWidth($candidate, $size, false) <= $maxWidth) {
                $current = $candidate;
            } elseif ($current === '') {
                array_push($lines, ...$this->wrapText($part, $maxWidth, $size, false));
            } else {
                $lines[] = $current;
                if ($this->estimateTextWidth($part, $size, false) <= $maxWidth) {
                    $current = $part;
                } else {
                    array_push($lines, ...$this->wrapText($part, $maxWidth, $size, false));
                    $current = '';
                }
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    /** @return list<string> */
    private function wrapText(string $text, float $maxWidth, float $size, bool $bold): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";
            if ($this->estimateTextWidth($candidate, $size, $bold) <= $maxWidth || $current === '') {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    /**
     * @return list<string>
     */
    private function wrapTextWithFirstLineWidth(
        string $text,
        float $firstLineWidth,
        float $maxWidth,
        float $size,
        bool $bold,
    ): array {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';
        $currentWidth = $firstLineWidth;
        $isFirstLine = true;

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";
            if ($this->estimateTextWidth($candidate, $size, $bold) <= $currentWidth) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
                $current = '';
                $isFirstLine = false;
                $currentWidth = $maxWidth;
            } elseif ($isFirstLine) {
                $lines[] = '';
                $isFirstLine = false;
                $currentWidth = $maxWidth;
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    private function estimateTextWidth(string $text, float $size, bool $bold): float
    {
        $normalWidths = [
            ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191, '(' => 333, ')' => 333,
            '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278, ':' => 278, ';' => 278, '<' => 584, '=' => 584,
            '>' => 584, '?' => 556, '@' => 1015, '[' => 278, '\\' => 278, ']' => 278, '^' => 469, '_' => 556, '`' => 222, '{' => 334,
            '|' => 260, '}' => 334, '~' => 584,
        ];
        $boldWidths = [
            ' ' => 278, '!' => 333, '"' => 474, '#' => 556, '$' => 556, '%' => 889, '&' => 722, "'" => 238, '(' => 333, ')' => 333,
            '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278, ':' => 333, ';' => 333, '<' => 584, '=' => 584,
            '>' => 584, '?' => 611, '@' => 975, '[' => 333, '\\' => 278, ']' => 333, '^' => 584, '_' => 556, '`' => 333, '{' => 389,
            '|' => 280, '}' => 389, '~' => 584,
        ];
        $letterWidths = $bold ? [
            'A' => 722, 'B' => 722, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722, 'I' => 278, 'J' => 556,
            'K' => 722, 'L' => 611, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611,
            'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611,
            'a' => 556, 'b' => 611, 'c' => 556, 'd' => 611, 'e' => 556, 'f' => 333, 'g' => 611, 'h' => 611, 'i' => 278, 'j' => 278,
            'k' => 556, 'l' => 278, 'm' => 889, 'n' => 611, 'o' => 611, 'p' => 611, 'q' => 611, 'r' => 389, 's' => 556, 't' => 333,
            'u' => 611, 'v' => 556, 'w' => 778, 'x' => 556, 'y' => 556, 'z' => 500,
        ] : [
            'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778, 'H' => 722, 'I' => 278, 'J' => 500,
            'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611,
            'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611,
            'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556, 'h' => 556, 'i' => 222, 'j' => 222,
            'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556, 'p' => 556, 'q' => 556, 'r' => 333, 's' => 500, 't' => 278,
            'u' => 556, 'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500, 'z' => 500,
        ];
        $digitWidths = array_fill_keys(str_split('0123456789'), 556);
        $extraWidths = ['•' => 350, '—' => 1000, '–' => 556, '°' => 400];
        $widths = array_merge($bold ? $boldWidths : $normalWidths, $digitWidths, $letterWidths, $extraWidths);
        $baseLetters = [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Ç' => 'C',
            'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I',
            'Î' => 'I', 'Ï' => 'I', 'Ñ' => 'N', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O',
            'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i',
            'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o',
            'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        ];
        $units = 0;

        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $key = $baseLetters[$character] ?? $character;
            $units += $widths[$key] ?? 556;
        }

        return $units * $size / 1000;
    }

    private function encodePdfText(string $text): string
    {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = $text;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    private function prefixed(string $prefix, mixed $value): string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? '' : $prefix.$trimmed;
    }

    /**
     * @param  list<string>  $ops
     * @return array{float, list<string>}
     */
    private function fitPageHeightToContent(float $pageHeight, float $contentBottom, float $margin, array $ops): array
    {
        $overflow = max(0.0, $margin - $contentBottom);
        if ($overflow <= 0.0) {
            return [$pageHeight, $ops];
        }

        array_unshift($ops, sprintf('q 1 0 0 1 0 %.2F cm', $overflow));
        $ops[] = 'Q';

        return [round($pageHeight + $overflow, 2), $ops];
    }

    private function assemblePdf(float $pageW, float $pageH, string $stream): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R /F3 6 0 R >> >> /Contents 7 0 R >>', $pageW, $pageH),
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>',
            7 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($objects as $id => $_body) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
