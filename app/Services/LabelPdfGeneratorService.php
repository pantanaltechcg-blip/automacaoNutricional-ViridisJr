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

        // 1. Nome do produto
        $titleSize = min($baseFontSize + 3.0, 16.0);
        $y -= $titleSize;
        foreach ($this->wrapText((string) $config['product_name'], $contentW, $titleSize, true) as $line) {
            $ops[] = $this->drawCenteredText($line, $pageW / 2, $y, $titleSize, true);
            $y -= ($titleSize + 2.5);
        }
        $y -= 3.0;

        // 2. Lista de ingredientes
        $ingredientsText = trim((string) ($config['ingredients_list'] ?? ''));
        if ($ingredientsText !== '') {
            $bodySize = max(6.0, $baseFontSize - 1.5);
            $fullIng = 'Ingredientes: '.$ingredientsText;
            foreach ($this->wrapText($fullIng, $contentW, $bodySize, false) as $line) {
                $ops[] = $this->drawText($line, $margin, $y, $bodySize, false);
                $y -= ($bodySize + 2.0);
            }
            $y -= 2.0;
        }

        // 3. Alergênicos (negrito maiúsculo conforme RDC 727/2022)
        $allergensText = trim((string) ($config['allergens_notice'] ?? ''));
        if ($allergensText !== '') {
            $allergenSize = max(6.0, $baseFontSize - 1.5);
            foreach ($this->wrapText(mb_strtoupper($allergensText), $contentW, $allergenSize, true) as $line) {
                $ops[] = $this->drawText($line, $margin, $y, $allergenSize, true);
                $y -= ($allergenSize + 2.0);
            }
            $y -= 3.0;
        }

        // 4. Tabela Nutricional (Vertical / Horizontal / Linear)
        $rows = $this->extractTableRows($payload);
        $baseLabel = ($payload['yield']['unit'] ?? 'g') === 'ml' ? '100 ml' : '100 g';
        $portionValue = $payload['portion']['value'] ?? '—';
        $portionUnit = $payload['portion']['unit'] ?? '';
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
            $y = $this->drawLinearNutritionBlock($ops, $rows, $baseLabel, $portionDisplay, $servingsText, $margin, $y, $contentW, $baseFontSize);
        } else {
            $y = $this->drawVerticalNutritionTable($ops, $rows, $baseLabel, $portionDisplay, $servingsText, $margin, $y, $contentW, $baseFontSize);
        }

        $y -= 6.0;

        // 5. Metadados do rodapé (Lote · Validade · Peso líquido · Contato)
        $metaParts = array_values(array_filter([
            $this->prefixed('Lote: ', $config['batch_code'] ?? ''),
            $this->prefixed('Validade: ', $config['expiry_date'] ?? ''),
            trim((string) ($config['net_weight_label'] ?? '')),
            trim((string) ($config['manufacturer_contact'] ?? '')),
        ], static fn (string $v): bool => $v !== ''));

        if ($metaParts !== []) {
            $metaSize = max(5.5, $baseFontSize - 2.0);
            $y -= ($metaSize + 4.0);
            foreach ($this->wrapMetaParts($metaParts, $contentW, $metaSize) as $line) {
                $ops[] = $this->drawCenteredText($line, $pageW / 2, $y, $metaSize, false);
                $y -= ($metaSize + 2.0);
            }
        }

        // 6. Aviso de rascunho se não apto à rotulagem
        if (! ($payload['is_label_ready'] ?? false)) {
            $warnSize = max(5.5, $baseFontSize - 2.5);
            $y = max($margin + 4.0, $y - 4.0);
            $ops[] = '0.75 0.12 0.12 rg';
            $ops[] = $this->drawCenteredText('RASCUNHO TÉCNICO — NÃO APTO À ROTULAGEM DEFINITIVA', $pageW / 2, $y, $warnSize, true);
            $ops[] = '0 0 0 rg';
        }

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
     * @return list<array{label: string, base: string, portion: string, vd: string, indent: bool}>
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

            return $display === null ? '—' : "{$display}";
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
                'indent' => false,
            ],
        ];

        $specs = [
            ['MAP-002', 'VDR-002', 'Carboidratos (g)', false],
            ['MAP-003', 'VDR-003', 'Açúcares totais (g)', true],
            ['MAP-004', 'VDR-004', 'Açúcares adicionados (g)', true],
            ['MAP-005', 'VDR-005', 'Proteínas (g)', false],
            ['MAP-006', 'VDR-006', 'Gorduras totais (g)', false],
            ['MAP-007', 'VDR-007', 'Gorduras saturadas (g)', true],
            ['MAP-008', 'VDR-008', 'Gorduras trans (g)', true],
            ['MAP-009', 'VDR-009', 'Fibra alimentar (g)', false],
            ['MAP-010', 'VDR-010', 'Sódio (mg)', false],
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
    ): float {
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

        return $tableBottom;
    }

    /**
     * @param  list<string>  $ops
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: bool}>  $rows
     */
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
    ): float {
        $fontSize = max(5.5, min(9.0, $baseFontSize - 1.5));
        $pad = 4.0;
        $y = $topY - ($fontSize + 3.0);

        $parts = ["INFORMAÇÃO NUTRICIONAL: Porções por embalagem: {$servingsText} · Porção: {$portionDisplay} · Por {$baseLabel} (porção, %VD*):"];
        foreach ($rows as $row) {
            $vdPart = $row['vd'] !== '' ? ", {$row['vd']}%" : '';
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

        return $bottom;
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

    private function estimateTextWidth(string $text, float $size, bool $bold): float
    {
        $factor = $bold ? 0.56 : 0.52;

        return mb_strlen($text) * $size * $factor;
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

    private function assemblePdf(float $pageW, float $pageH, string $stream): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>', $pageW, $pageH),
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream),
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
