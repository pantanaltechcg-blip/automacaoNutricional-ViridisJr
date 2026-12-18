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
        self::assertTrue($this->containsOperation($operations, '18.50 Tf'));
        self::assertTrue($this->containsOperation($operations, '(30 g) Tj'));
        self::assertGreaterThanOrEqual(3, $this->verticalGridLineCount($operations));
        self::assertTrue($this->containsOperation($operations, '1 1 1 rg'));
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
            if (! preg_match('/^0\.40 w ([\d.]+) ([\d.]+) m ([\d.]+) ([\d.]+) l S$/', $operation, $matches)) {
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
