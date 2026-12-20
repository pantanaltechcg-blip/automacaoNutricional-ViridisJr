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
        $rows = [[
            'label' => 'Proteínas (g)',
            'base' => '—',
            'portion' => '—',
            'vd' => '—',
            'indent' => false,
        ]];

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
            if (preg_match('/^0\.80 w [\d.]+ ([\d.]+) m [\d.]+ \1 l S$/', $operation)) {
                $headerRuleIndex = $index;
                break;
            }
        }

        self::assertNotFalse($headerRuleIndex);
        self::assertMatchesRegularExpression('/^BT \/F1 8\.50 Tf [\d.]+ ([\d.]+) Td/', $operations[$headerRuleIndex + 1]);
        preg_match('/^0\.80 w [\d.]+ ([\d.]+) m/', $operations[$headerRuleIndex], $ruleMatch);
        preg_match('/^BT \/F1 8\.50 Tf [\d.]+ ([\d.]+) Td/', $operations[$headerRuleIndex + 1], $textMatch);
        self::assertEqualsWithDelta(8.25, (float) $ruleMatch[1] - (float) $textMatch[1], 0.01);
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

    /**
     * @param  list<string>  $operations
     * @param  list<array{label: string, base: string, portion: string, vd: string, indent: bool}>  $rows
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
            if (! preg_match('/^0\.70 w ([\d.]+) ([\d.]+) m ([\d.]+) ([\d.]+) l S$/', $operation, $matches)) {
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
