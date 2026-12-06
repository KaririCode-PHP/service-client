<?php

declare(strict_types=1);

namespace KaririCode\ServiceClient\Tests\Conformance;

use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ScCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-006).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    private const int FIRST = 6400;

    private const int LAST = 6499;

    #[Test]
    public function scCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(ScCode::class);

        self::assertSame('SC', $table->prefix);
        self::assertSame([self::FIRST, self::LAST], [$table->block->first, $table->block->last]);
    }

    /**
     * The registry lists the block and the prefix as this package's claim,
     * from kariricode/exception 2.0.3 on, and no other row overlaps them.
     */
    #[Test]
    public function theRegistryLeavesTheBlockToThisPackage(): void
    {
        $registry = file(self::REGISTRY, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($registry);
        $rows = 0;
        $claims = 0;

        foreach ($registry as $line) {
            if (preg_match('/\A\| (\d{4})–(\d{4}) \| ([A-Z0-9—]+) \| ([^|]+?) \| (released|claimed|proposed|reserved) \|/u', $line, $row) !== 1) {
                continue;
            }

            ++$rows;
            $overlaps = (int) $row[1] <= self::LAST && (int) $row[2] >= self::FIRST;
            $ours = $row[4] === 'kariricode/service-client';

            if ($ours) {
                self::assertSame([(string) self::FIRST, (string) self::LAST, 'SC'], [$row[1], $row[2], $row[3]], $line);
                self::assertContains($row[5], ['claimed', 'released'], $line);
                ++$claims;
            }

            self::assertFalse($overlaps && !$ours, 'block taken by ' . $row[4]);
            self::assertFalse(!$ours && $row[3] === 'SC', 'prefix SC taken by ' . $row[4]);
        }

        self::assertGreaterThan(30, $rows, 'the registry table was read');
        self::assertSame(1, $claims, 'the registry lists the block for kariricode/service-client');
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'resolution' => [6400, 6409],
            'connecting' => [6410, 6419],
            'transport and responses' => [6420, 6429],
            'payload encoding' => [6430, 6439],
            'resilience' => [6440, 6449],
            'channels' => [6460, 6469],
            'requests' => [6470, 6479],
            'configuration' => [6490, 6499],
        ];

        foreach (ScCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
