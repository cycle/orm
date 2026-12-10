<?php

declare(strict_types=1);

namespace Cycle\ORM\Tests\Unit\Heap;

use Cycle\Database\Injection\ValueInterface;
use Cycle\ORM\Heap\Node;
use Cycle\ORM\Tests\Fixtures\Enum\TypeStringEnum;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Node::class, 'compare')]
final class NodeComparisonTest
{
    public function equalValuesProvider(): iterable
    {
        yield from [
            // Null
            [null, null],
            // Bool
            [true, true],
            [true, 1],
            [true, '1'],
            [false, '0'],
            [false, 0],
            // Numeric
            [3, 3.0],
            [199, 199.0],
            [1, '1'],
            [-1, '-1'],
            [2, '2'],
            [0, '0'],
            [10, '10'],
            [2.1, '2.1'],
            [199.0, '199.0'],
            ['1', 1],
            ['2.5', 2.5],
            [3.0, 3],
            // String
            ['', b''],
        ];

        // Datetime
        $t = new \DateTime();
        yield 'same datetime object' => [$t, $t];
        yield 'same mutable and immutable' => [$t, \DateTimeImmutable::createFromInterface($t)];
        yield 'different objects from same mutable' => [
            \DateTimeImmutable::createFromInterface($t),
            \DateTimeImmutable::createFromInterface($t),
        ];
        // Custom object
        $obj = $this->createStringableObject('obj');
        yield 'same custom objects' => [$obj, $obj];
        yield 'Stringable object that returns "1" with int 1' => [$this->createStringableObject('1'), 1];
        yield 'Objects with ValueInterface' => [
            $this->createObjectWithValueInterface('foo'),
            $this->createObjectWithValueInterface('foo'),
        ];

        yield 'ValueInterface objects of different classes' => [
            $this->createObjectWithValueInterface('foo'),
            $this->createAnotherObjectWithValueInterface('foo'),
        ];

        $obj1 = $this->createStringableObject('obj');
        $obj2 = $this->createStringableObject('o', 'b', 'j');
        \assert($obj1->__toString() === $obj2->__toString());
        \assert((array) $obj1 !== (array) $obj2);
        yield 'different custom objects with same result from __toString()' => [$obj1, $obj2];

        yield 'Stringable and string' => [$obj1, 'obj'];
        yield 'Not Stringable, same class same props' => [
            $this->createNotStringableObject(null, 'foo'),
            $this->createNotStringableObject(null, 'foo'),
        ];
    }

    public function notEqualValuesProvider(): iterable
    {
        yield from [
            // Null
            [null, "\0"],
            [null, 0],
            [null, -1],
            [null, 1],
            [null, ''],
            [null, false],
            [null, true],
            // Numeric
            [0, '00'],
            [0, "\0"],
            [0, '0x0'],
            [2, '1'],
            [300.0, 400],
            [0.0, 'abc'],
            [1.5, 'abc'],
            // Array
            [[], null],
            [[], true],
            [[], false],
            [[], ''],
            // Bool
            [false, true],
            [false, -1],
            [false, ''],
            [false, 2],
            [true, -1],
            [true, '-1'],
            [true, '-2'],
            [null, ''],
            [true, 2],
            [true, 0],
        ];
        // Datetime
        yield 'different Datetime same second' => [
            new \DateTimeImmutable('2026-01-01 12:00:00.000001'),
            new \DateTimeImmutable('2026-01-01 12:00:00.000002'),
        ];
        // Custom object
        yield 'different objects' => [$this->createStringableObject('foo'), $this->createStringableObject('bar')];
        yield 'Different objects with ValueInterface' => [
            $this->createObjectWithValueInterface('foo'),
            $this->createObjectWithValueInterface('bar'),
        ];
        yield 'Stringable and string' => [$this->createStringableObject('foo'), 'bar'];
        yield 'Not Stringable, same class different props' => [
            $this->createNotStringableObject(null, 'bar'),
            $this->createNotStringableObject(null, 'foo'),
        ];
        yield 'Equals classes with different names' => [
            $this->createNotStringableObject(null, 'foo'),
            $this->createNotStringableObject2(null, 'foo'),
        ];
        yield 'ValueInterface and Stringable with the same text' => [
            $this->createObjectWithValueInterface('foo'),
            $this->createStringableObject('foo'),
        ];
        yield 'Stringable and not Stringable' => [
            $this->createStringableObject('foo'),
            $this->createNotStringableObject(null, 'foo'),
        ];
        yield 'Stringable and bool' => [$this->createStringableObject('1'), true];
        yield 'Datetime and not Stringable' => [
            new \DateTimeImmutable(),
            $this->createNotStringableObject(null, 'foo'),
        ];
        yield 'Datetime and its string form' => [new \DateTimeImmutable('2026-01-01 12:00:00'), '2026-01-01 12:00:00'];
        yield 'mutable Datetime and int' => [new \DateTime('@0'), 0];
        yield 'Not Stringable and string' => [$this->createNotStringableObject(null, 'foo'), 'foo'];
        yield 'Enum and its backing value' => [TypeStringEnum::User, 'user'];
    }

    #[DataProvider('notEqualValuesProvider')]
    public function testCompareNotEqual(mixed $a, mixed $b): void
    {
        Assert::notSame(Node::compare($a, $b), 0, 'Shouldn\'t be same: ' . $this->exportVars($a, $b));
    }

    #[DataProvider('equalValuesProvider')]
    public function testCompareEqual(mixed $a, mixed $b): void
    {
        Assert::same(Node::compare($a, $b), 0, 'Should be same: ' . $this->exportVars($a, $b));
    }

    private function exportVars(mixed $a, mixed $b): string
    {
        return sprintf(
            '$a = (%s) %s and $b = (%s) %s',
            \get_debug_type($a),
            \var_export($a, true),
            \get_debug_type($b),
            \var_export($b, true),
        );
    }

    private function createObjectWithValueInterface(string ...$toConcat): object
    {
        return new class($toConcat) implements ValueInterface {
            public function __construct(private array $toConcat) {}

            public function rawValue(): string
            {
                return \implode('', $this->toConcat);
            }

            public function rawType(): int
            {
                return 1;
            }
        };
    }

    private function createAnotherObjectWithValueInterface(string $value): object
    {
        return new class($value) implements ValueInterface {
            public function __construct(private string $value) {}

            public function rawValue(): string
            {
                return $this->value;
            }

            public function rawType(): int
            {
                return 1;
            }
        };
    }

    private function createStringableObject(string ...$toConcat): object
    {
        return new class($toConcat) implements \Stringable {
            public function __construct(private array $toConcat) {}

            public function __toString(): string
            {
                return \implode('', $this->toConcat);
            }
        };
    }

    private function createNotStringableObject(mixed $a = null, mixed $b = null): object
    {
        return new class($a, $b) {
            public function __construct(
                private mixed $a,
                private mixed $b,
            ) {}
        };
    }

    private function createNotStringableObject2(mixed $a = null, mixed $b = null): object
    {
        return new class($a, $b) {
            public function __construct(
                private mixed $a,
                private mixed $b,
            ) {}
        };
    }
}
