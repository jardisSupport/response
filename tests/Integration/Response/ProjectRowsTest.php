<?php

declare(strict_types=1);

namespace JardisSupport\Response\Tests\Integration\Response;

use JardisSupport\Response\Handler\Response\ProjectRows;
use PHPUnit\Framework\TestCase;

/**
 * The outer door cuts every row of a list down to the outer contract of the list.
 */
class ProjectRowsTest extends TestCase
{
    public function testCutsEveryRowToTheTwoNamedFields(): void
    {
        $rows = [
            ['id' => 1, 'orderNumber' => 'ORD-1', 'status' => 'open', 'total' => 10],
            ['id' => 2, 'orderNumber' => 'ORD-2', 'status' => 'paid', 'total' => 20],
        ];

        $cut = (new ProjectRows())($rows, 'orderNumber', 'status');

        $this->assertSame([
            ['orderNumber' => 'ORD-1', 'status' => 'open'],
            ['orderNumber' => 'ORD-2', 'status' => 'paid'],
        ], $cut);
    }

    public function testFieldOrderFollowsTheGivenNames(): void
    {
        $rows = [['id' => 1, 'orderNumber' => 'ORD-1', 'status' => 'open']];

        $cut = (new ProjectRows())($rows, 'status', 'id', 'orderNumber');

        $this->assertSame(['status', 'id', 'orderNumber'], array_keys($cut[0]));
    }

    public function testKeysThatAreNotNamedAreDropped(): void
    {
        $rows = [['orderNumber' => 'ORD-1', 'internalId' => 7, 'tenant' => 'x']];

        $cut = (new ProjectRows())($rows, 'orderNumber');

        $this->assertSame([['orderNumber' => 'ORD-1']], $cut);
    }

    public function testNullValueStaysNull(): void
    {
        $rows = [['orderNumber' => 'ORD-1', 'dueDate' => null]];

        $cut = (new ProjectRows())($rows, 'orderNumber', 'dueDate');

        $this->assertSame([['orderNumber' => 'ORD-1', 'dueDate' => null]], $cut);
        $this->assertArrayHasKey('dueDate', $cut[0]);
    }

    public function testNoRowsGiveNoRows(): void
    {
        $this->assertSame([], (new ProjectRows())([], 'orderNumber'));
    }

    public function testRowsThatAreNoListAreRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        (new ProjectRows())(['a' => ['orderNumber' => 'ORD-1']], 'orderNumber');
    }

    public function testObjectRowsAreCutByTheirPublicPropertiesIntoArrays(): void
    {
        $first = new class {
            public int $id = 1;
            public string $orderNumber = 'ORD-1';
            public ?string $dueDate = null;
            /** @var list<object> */
            public array $lines = [];
        };
        $second = clone $first;
        $second->id = 2;
        $second->orderNumber = 'ORD-2';
        $line = new \stdClass();
        $line->sku = 'A-1';
        $second->lines = [$line];

        $cut = (new ProjectRows())([$first, $second], 'orderNumber', 'dueDate', 'lines');

        $this->assertSame([
            ['orderNumber' => 'ORD-1', 'dueDate' => null, 'lines' => []],
            ['orderNumber' => 'ORD-2', 'dueDate' => null, 'lines' => [$line]],
        ], $cut);
        $this->assertSame(1, $first->id, 'the row object itself is left untouched');
    }

    public function testArrayAndObjectRowsMayStandInOneList(): void
    {
        $object = new \stdClass();
        $object->id = 2;
        $object->orderNumber = 'ORD-2';

        $cut = (new ProjectRows())([['id' => 1, 'orderNumber' => 'ORD-1'], $object], 'orderNumber');

        $this->assertSame([['orderNumber' => 'ORD-1'], ['orderNumber' => 'ORD-2']], $cut);
    }

    public function testPropertyThatIsNotPublicCountsAsMissing(): void
    {
        $row = new class {
            public string $orderNumber = 'ORD-1';
            protected string $status = 'open';
        };

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Row 0 lacks the field "status"');

        (new ProjectRows())([$row], 'orderNumber', 'status');
    }

    public function testPropertyThatIsNotInitialisedCountsAsMissing(): void
    {
        $row = new class {
            public string $orderNumber = 'ORD-1';
            public string $status;
        };

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Row 0 lacks the field "status"');

        (new ProjectRows())([$row], 'orderNumber', 'status');
    }

    public function testRowThatIsNeitherArrayNorObjectIsRefusedWithItsIndex(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Row 1 is neither an array nor an object (string)');

        (new ProjectRows())([['orderNumber' => 'ORD-1'], 'ORD-2'], 'orderNumber');
    }

    public function testMissingKeyIsRefusedWithIndexAndField(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Row 2 lacks the field "status"');

        (new ProjectRows())([
            ['orderNumber' => 'ORD-1', 'status' => 'open'],
            ['orderNumber' => 'ORD-2', 'status' => 'paid'],
            ['orderNumber' => 'ORD-3'],
        ], 'orderNumber', 'status');
    }

    public function testCutWithoutAnyFieldIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ProjectRows())([['orderNumber' => 'ORD-1']]);
    }
}
