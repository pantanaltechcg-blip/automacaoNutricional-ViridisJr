<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\LabelPdfGeneratorService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class LabelPdfLayoutTest extends TestCase
{
    public function test_vertical_nutrition_table_uses_the_reference_grid_and_black_separator(): void
    {
        $operations = [];
        $rows = [
            [
                'label' => 'Valor energético (kcal)',
                'base' => '581',
                'portion' => '172',
                'vd' => '9%',
                'indent' => 0,
            ],
            [
                'label' => 'Proteínas (g)',
                'base' => '—',
                'portion' => '—',
                'vd' => '—',
                'indent' => 0,
            ],
        ];

        [$operations, $bottom] = $this->drawTable($operations, $rows, false);

        self::assertLessThan(400.0, $bottom);
        self::assertTrue($this->containsOperation($operations, 'q 0.00 0.00 0.00 rg'));
        self::assertTrue($this->containsOperation($operations, ' re S'));
        self::assertTrue($this->containsOperation($operations, '100 g'));
        self::assertTrue((bool) preg_match('/BT \/F2 (?:1[2-9]|20)\.\d{2} Tf/', implode("\n", $operations)));
        self::assertTrue($this->containsOperation($operations, '(30 g) Tj'));
        self::assertGreaterThanOrEqual(3, $this->verticalGridLineCount($operations));
        self::assertTrue($this->containsOperation($operations, '1 1 1 rg'));

        $headerRuleIndex = null;
        foreach ($operations as $index => $operation) {
            if (preg_match('/^0\.60 w [\d.]+ ([\d.]+) m [\d.]+ \1 l S$/', $operation)) {
                $headerRuleIndex = $index;
                break;
            }
        }

        self::assertNotNull($headerRuleIndex);

        // A barra preta encosta diretamente no topo das divisórias verticais (sem fresta branca).
        $blackBarBottom = null;
        foreach ($operations as $operation) {
            if (preg_match('/^q 0\.00 0\.00 0\.00 rg [\d.]+ ([\d.]+) [\d.]+ [\d.]+ re f Q$/', $operation, $match)) {
                $blackBarBottom = (float) $match[1];
                break;
            }
        }
        self::assertNotNull($blackBarBottom);
        $verticalTops = [];
        foreach ($operations as $operation) {
            if (preg_match('/^0\.60 w ([\d.]+) [\d.]+ m \1 ([\d.]+) l S$/', $operation, $match)) {
                $verticalTops[] = (float) $match[2];
            }
        }
        self::assertCount(3, $verticalTops);
        foreach ($verticalTops as $verticalTop) {
            self::assertEqualsWithDelta($blackBarBottom, $verticalTop, 0.01);
        }

        // O primeiro 0.60 w horizontal é a linha abaixo do título; o segundo é abaixo do cabeçalho das colunas; o terceiro é após a linha 1.
        $horizontalRules = [];
        foreach ($operations as $index => $operation) {
            if (preg_match('/^0\.60 w [\d.]+ ([\d.]+) m [\d.]+ \1 l S$/', $operation, $match)) {
                $horizontalRules[] = ['index' => $index, 'y' => (float) $match[1]];
            }
        }
        self::assertGreaterThanOrEqual(3, count($horizontalRules));
        $columnHeaderRule = $horizontalRules[1];
        self::assertMatchesRegularExpression('/^BT \/F1 8\.50 Tf [\d.]+ ([\d.]+) Td/', $operations[$columnHeaderRule['index'] + 1]);
        preg_match('/^BT \/F1 8\.50 Tf [\d.]+ ([\d.]+) Td/', $operations[$columnHeaderRule['index'] + 1], $textMatch);
        self::assertEqualsWithDelta(9.30, $columnHeaderRule['y'] - (float) $textMatch[1], 0.02);

        // A linha final dos dados (abaixo da última linha) usa traço mais grosso que as divisórias internas.
        self::assertTrue($this->containsOperation($operations, '1.30 w '));
    }

    public function test_transparent_table_keeps_grid_and_black_separator_without_white_fill(): void
    {
        $operations = [];
        $rows = [];

        [$operations] = $this->drawTable($operations, $rows, true);

        self::assertGreaterThanOrEqual(3, $this->verticalGridLineCount($operations));
        self::assertTrue($this->containsOperation($operations, 'q 0.00 0.00 0.00 rg'));
        self::assertFalse($this->containsOperation($operations, '1 1 1 rg'));
    }

    public function test_reference_rows_include_percent_signs_without_adding_them_to_non_vdr_components(): void
    {
        $service = (new ReflectionClass(LabelPdfGeneratorService::class))->newInstanceWithoutConstructor();
        $method = (new ReflectionClass(LabelPdfGeneratorService::class))->getMethod('extractTableRows');

        $rows = $method->invoke($service, [
            'energy' => ['reference_100' => ['declared' => ['display' => '581']]],
            'components' => [],
            'daily_values' => [
                ['vdr_code' => 'VDR-001', 'availability' => 'AVAILABLE', 'declared_percentage' => ['display' => '9']],
                ['vdr_code' => 'VDR-002', 'availability' => 'AVAILABLE', 'declared_percentage' => ['display' => '7%']],
                ['vdr_code' => 'VDR-003', 'availability' => 'NO_NORMATIVE_VDR', 'declared_percentage' => ['display' => null]],
            ],
        ]);

        self::assertSame('9%', $rows[0]['vd']);
        self::assertSame('7%', $rows[1]['vd']);
        self::assertSame('', $rows[2]['vd']);
        self::assertSame(0, $rows[1]['indent']);
        self::assertSame(1, $rows[2]['indent']);
        self::assertSame(2, $rows[3]['indent']);
        self::assertSame(1, $rows[6]['indent']);
        self::assertSame(1, $rows[7]['indent']);
    }

    public function test_added_sugars_is_double_indented_relative_to_total_sugars(): void
    {
        [$operations] = $this->drawTable([], [
            ['label' => 'Carboidratos (g)', 'base' => '71', 'portion' => '21', 'vd' => '7%', 'indent' => 0],
            ['label' => 'Açúcares totais (g)', 'base' => '39', 'portion' => '12', 'vd' => '', 'indent' => 1],
            ['label' => 'Açúcares adicionados (g)', 'base' => '38', 'portion' => '11', 'vd' => '22%', 'indent' => 2],
        ], false);

        $positions = [];
        foreach ($operations as $operation) {
            if (preg_match('/^BT \/F1 8\.50 Tf ([\d.]+) [\d.]+ Td \((.+)\) Tj ET$/', $operation, $match)) {
                $positions[$match[2]] = (float) $match[1];
            }
        }

        $carbsX = $positions['Carboidratos \\(g\\)'] ?? null;
        $totalSugarsX = $positions[iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', 'Açúcares totais \\(g\\)')] ?? null;
        $addedSugarsX = $positions[iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', 'Açúcares adicionados \\(g\\)')] ?? null;

        self::assertNotNull($carbsX);
        self::assertNotNull($totalSugarsX);
        self::assertNotNull($addedSugarsX);
        self::assertGreaterThan($carbsX, $totalSugarsX);
        self::assertGreaterThan($totalSugarsX, $addedSugarsX);
        self::assertEqualsWithDelta($totalSugarsX - $carbsX, $addedSugarsX - $totalSugarsX, 0.01);
    }

    public function test_trans_fat_label_uses_italic_type_as_in_the_reference(): void
    {
        [$operations] = $this->drawTable([], [[
            'label' => 'Gorduras trans (g)',
            'base' => '0,0',
            'portion' => '0,0',
            'vd' => '0%',
            'indent' => true,
        ]], false);

        self::assertTrue($this->containsOperation($operations, '/F3'));
        self::assertTrue($this->containsOperation($operations, '(trans) Tj'));
    }

    public function test_page_height_expands_and_translates_content_when_footer_would_be_clipped(): void
    {
        $service = (new ReflectionClass(LabelPdfGeneratorService::class))->newInstanceWithoutConstructor();
        $method = (new ReflectionClass(LabelPdfGeneratorService::class))->getMethod('fitPageHeightToContent');

        [$height, $operations] = $method->invoke($service, 425.2, -15.08, 14.0, ['text operation']);

        self::assertSame(454.28, $height);
        self::assertSame('q 1 0 0 1 0 29.08 cm', $operations[0]);
        self::assertSame('Q', $operations[array_key_last($operations)]);
        self::assertSame('text operation', $operations[1]);
    }

    public function test_helvetica_metrics_keep_justified_uppercase_lines_inside_the_label_width(): void
    {
        $service = (new ReflectionClass(LabelPdfGeneratorService::class))->newInstanceWithoutConstructor();
        $reflection = new ReflectionClass(LabelPdfGeneratorService::class);
        $estimate = $reflection->getMethod('estimateTextWidth');
        $wrap = $reflection->getMethod('wrapText');
        $allergens = 'ALÉRGICOS: CONTÉM DERIVADOS DE LEITE, OVOS, TRIGO E DERIVADOS DE SOJA. PODE CONTER AMÊNDOA, AVELÃS, CASTANHA-DE-CAJU, CASTANHA-DO-PARÁ, MACADÂMIAS, NOZES, PECÃS E PISTACHES. CONTÉM LACTOSE. CONTÉM GLÚTEN.';

        $lines = $wrap->invoke($service, $allergens, 255.0, 8.5, true);

        foreach ($lines as $line) {
            self::assertLessThanOrEqual(255.0, $estimate->invoke($service, $line, 8.5, true));
        }
    }

    public function test_horizontal_nutrition_table_places_two_nutrient_blocks_side_by_side(): void
    {
        [$operations, $bottom] = $this->drawHorizontalTable($this->fullNutrientRows(), 425.2 - 28.0);

        self::assertLessThan(400.0, $bottom);
        self::assertSame(2, $this->operationCount($operations, '(%VD*) Tj'));
        self::assertSame(2, $this->operationCount($operations, '(100 g) Tj'));
        self::assertTrue($this->containsOperation($operations, '1 1 1 rg'));
        self::assertTrue($this->containsOperation($operations, '(trans) Tj'));

        $energy = $this->textPosition($operations, 'Valor energ');
        $totalFat = $this->textPosition($operations, 'Gorduras totais');
        $sodium = $this->textPosition($operations, 'Sódio');

        self::assertNotNull($energy);
        self::assertNotNull($totalFat);
        self::assertNotNull($sodium);
        // A primeira linha de cada bloco compartilha a mesma altura; o segundo bloco começa na metade da tabela.
        self::assertEqualsWithDelta($energy['y'], $totalFat['y'], 0.01);
        self::assertGreaterThan(14.0 + ((425.2 - 28.0) / 2), $totalFat['x']);
        self::assertEqualsWithDelta($totalFat['x'], $sodium['x'], 0.01);
        self::assertLessThan($totalFat['y'], $sodium['y']);
    }

    public function test_horizontal_nutrition_table_keeps_text_inside_a_narrow_label(): void
    {
        $width = 170.0;
        [$operations] = $this->drawHorizontalTable($this->fullNutrientRows(), $width);

        foreach ($operations as $operation) {
            if (preg_match('/^BT \/F[123] [\d.]+ Tf(?: [\d.]+ Tw)? ([\d.]+) [\d.]+ Td/', $operation, $match)) {
                self::assertGreaterThanOrEqual(14.0, (float) $match[1]);
                self::assertLessThan(14.0 + $width, (float) $match[1]);
            }
        }
        self::assertSame(2, $this->operationCount($operations, '(%VD*) Tj'));
    }

    /**
     * @return list<array{label: string, base: string, portion: string, vd: string, indent: int}>
     */
    private function fullNutrientRows(): array
    {
        return [
            ['label' => 'Valor energético (kcal)', 'base' => '581', 'portion' => '172', 'vd' => '9%', 'indent' => 0],
            ['label' => 'Carboidratos (g)', 'base' => '71', 'portion' => '21', 'vd' => '7%', 'indent' => 0],
            ['label' => 'Açúcares totais (g)', 'base' => '39', 'portion' => '12', 'vd' => '', 'indent' => 1],
            ['label' => 'Açúcares adicionados (g)', 'base' => '38', 'portion' => '11', 'vd' => '22%', 'indent' => 2],
            ['label' => 'Proteínas (g)', 'base' => '6,5', 'portion' => '2,0', 'vd' => '4%', 'indent' => 0],
            ['label' => 'Gorduras totais (g)', 'base' => '30', 'portion' => '9,0', 'vd' => '14%', 'indent' => 0],
            ['label' => 'Gorduras saturadas (g)', 'base' => '18', 'portion' => '5,4', 'vd' => '27%', 'indent' => 1],
            ['label' => 'Gorduras trans (g)', 'base' => '0,0', 'portion' => '0,0', 'vd' => '', 'indent' => 1],
            ['label' => 'Fibra alimentar (g)', 'base' => '3,1', 'portion' => '0,9', 'vd' => '4%', 'indent' => 0],
            ['label' => 'Sódio (mg)', 'base' => '210', 'portion' => '63', 'vd' => '3%', 'indent' => 0],
        ];
    }

    /**
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: int}>  $rows
     * @return array{list<string>, float}
     */
    private function drawHorizontalTable(array $rows, float $width): array
    {
        $operations = [];
        $service = (new ReflectionClass(LabelPdfGeneratorService::class))->newInstanceWithoutConstructor();
        $method = (new ReflectionClass(LabelPdfGeneratorService::class))->getMethod('drawHorizontalNutritionTable');

        $bottom = $method->invokeArgs($service, [
            &$operations,
            $rows,
            '100 g',
            '30 g (1 unidade)',
            '30 g',
            'Cerca de 3',
            14.0,
            400.0,
            $width,
            10.0,
            false,
        ]);

        return [$operations, $bottom];
    }

    /**
     * @param  list<string>  $operations
     * @return array{x: float, y: float}|null
     */
    private function textPosition(array $operations, string $textPrefix): ?array
    {
        $encodedPrefix = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $textPrefix);
        foreach ($operations as $operation) {
            if (preg_match('/^BT \/F1 [\d.]+ Tf ([\d.]+) ([\d.]+) Td \((.*)\) Tj ET$/s', $operation, $match)
                && str_starts_with($match[3], (string) $encodedPrefix)) {
                return ['x' => (float) $match[1], 'y' => (float) $match[2]];
            }
        }

        return null;
    }

    /** @param list<string> $operations */
    private function operationCount(array $operations, string $fragment): int
    {
        return count(array_filter($operations, static fn (string $operation): bool => str_contains($operation, $fragment)));
    }

    /**
     * @param  list<string>  $operations
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: int|bool}>  $rows
     * @return array{list<string>, float}
     */
    private function drawTable(array $operations, array $rows, bool $transparent): array
    {
        $service = (new ReflectionClass(LabelPdfGeneratorService::class))->newInstanceWithoutConstructor();
        $method = (new ReflectionClass(LabelPdfGeneratorService::class))->getMethod('drawReferenceStyleNutritionTable');

        $bottom = $method->invokeArgs($service, [
            &$operations,
            $rows,
            '100 g',
            '30 g (1 unidade)',
            '30 g',
            'Cerca de 3',
            14.0,
            400.0,
            255.0,
            10.0,
            $transparent,
        ]);

        return [$operations, $bottom];
    }

    /** @param list<string> $operations */
    private function verticalGridLineCount(array $operations): int
    {
        return count(array_filter($operations, static function (string $operation): bool {
            if (! preg_match('/^0\.60 w ([\d.]+) ([\d.]+) m ([\d.]+) ([\d.]+) l S$/', $operation, $matches)) {
                return false;
            }

            return $matches[1] === $matches[3] && $matches[2] !== $matches[4];
        }));
    }

    /** @param list<string> $operations */
    private function containsOperation(array $operations, string $fragment): bool
    {
        foreach ($operations as $operation) {
            if (str_contains($operation, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
