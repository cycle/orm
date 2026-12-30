<?php

declare(strict_types=1);

namespace Cycle\ORM\Heap;

use Cycle\Database\Injection\ValueInterface;
use Cycle\ORM\Heap\Traits\RelationTrait;
use Cycle\ORM\Reference\ReferenceInterface;
use Cycle\ORM\Relation\SpecialValue;
use Cycle\ORM\RelationMap;
use JetBrains\PhpStorm\ExpectedValues;

/**
 * Node (metadata) carries meta information about entity state, changes forwards data to other points through
 * inner states.
 */
final class Node
{
    use RelationTrait;

    // Different entity states in a pool
    public const NEW = 1;
    public const MANAGED = 2;
    public const SCHEDULED_INSERT = 3;
    public const SCHEDULED_UPDATE = 4;
    public const SCHEDULED_DELETE = 5;
    public const DELETED = 6;

    private ?State $state = null;

    /** @var array<string, mixed> */
    private array $rawData = [];

    /**
     * @param array<string, mixed> $data
     * @param non-empty-string $role
     */
    public function __construct(
        #[ExpectedValues(valuesFromClass: self::class)]
        private int $status,
        private array $data,
        private string $role,
    ) {
        $this->updateRawData();
    }

    /**
     * @template T
     *
     * @param T $value
     *
     * @return (T is ValueInterface
     *     ? string
     *     : (T is \DateTimeInterface
     *         ? \DateTimeImmutable
     *         : (T is \Stringable ? string : T)))
     *
     * @internal
     */
    public static function convertToSolid(mixed $value): mixed
    {
        return match (true) {
            !\is_object($value) => $value,
            $value instanceof ValueInterface => $value->rawValue(),
            $value instanceof \DateTimeInterface => $value instanceof \DateTimeImmutable
                ? $value
                : \DateTimeImmutable::createFromInterface($value),
            $value instanceof \Stringable => $value->__toString(),
            default => $value,
        };
    }

    public static function compare(mixed $a, mixed $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if ($a === null xor $b === null) {
            return 1;
        }

        $ta = [\gettype($a), \gettype($b)];

        // array, boolean, double, integer, object, string
        \sort($ta, \SORT_STRING);

        if ($ta[0] === 'object' || $ta[1] === 'object') {
            // Both are objects
            if ($ta[0] === $ta[1]) {
                if ($a instanceof \DateTimeInterface && $b instanceof \DateTimeInterface) {
                    return $a <=> $b;
                }
                if ($a instanceof ValueInterface && $b instanceof ValueInterface) {
                    return $a->rawValue() <=> $b->rawValue();
                }
                if ($a instanceof \Stringable && $b instanceof \Stringable) {
                    return $a->__toString() <=> $b->__toString();
                }
                return (int) ($a::class !== $b::class || (array) $a !== (array) $b);
            }
            // Object and string/int
            if ($ta[1] === 'string' || $ta[0] === 'integer') {
                $a = self::convertToSolid($a);
                $b = self::convertToSolid($b);
                // A date, an enum or another object with no string form is never equal to a scalar.
                if (!\is_scalar($a) || !\is_scalar($b)) {
                    return -1;
                }
                return (string) $a <=> (string) $b;
            }
            return -1;
        }

        if ($ta[1] === 'string') {
            if ($a === '' || $b === '') {
                return -1;
            }
            if ($ta[0] === 'integer') {
                return \is_numeric($a) && \is_numeric($b) ? (int) ((string) $a !== (string) $b) : -1;
            }
            if ($ta[0] === 'double') {
                return \is_numeric($a) && \is_numeric($b) ? (int) ((float) $a !== (float) $b) : -1;
            }
        }

        if ($ta[0] === 'boolean') {
            $a = \filter_var($a, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE);
            $b = \filter_var($b, \FILTER_VALIDATE_BOOLEAN, \FILTER_NULL_ON_FAILURE);
            return (int) ($a !== $b);
        }

        if ($ta === ['double', 'integer']) {
            return (int) ((float) $a !== (float) $b);
        }

        return 1;
    }

    /**
     * @return non-empty-string $role
     */
    public function getRole(): string
    {
        return $this->role;
    }

    /**
     * @internal
     */
    public function createState(): State
    {
        return $this->state ??= new State($this->status, $this->data, $this->rawData);
    }

    /**
     * @internal
     */
    public function setState(State $state): self
    {
        $this->state = $state;
        return $this;
    }

    /**
     * Current point state (set of changes).
     *
     * @internal
     */
    public function getState(): ?State
    {
        return $this->state;
    }

    /**
     * @internal
     */
    public function hasState(): bool
    {
        return $this->state !== null;
    }

    /**
     * Reset point state and flush all the changes.
     *
     * @internal
     */
    public function resetState(): void
    {
        $this->state = null;
    }

    /**
     * Get current state.
     */
    public function getStatus(): int
    {
        return $this->state?->getStatus() ?? $this->status;
    }

    /**
     * The intial (post-load) node date. Does not change during the transaction.
     *
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Sync the point state and return data diff.
     */
    public function syncState(RelationMap $relMap, State $state): array
    {
        $changes = \array_udiff_assoc($state->getTransactionData(), $this->data, [self::class, 'compare']);

        foreach ($state->getRelations() as $name => $value) {
            if (SpecialValue::isNotSet($value)) {
                continue;
            }

            if ($value instanceof ReferenceInterface) {
                $changes[$name] = $value->hasValue() ? $value->getValue() : $value;
            }
            $this->setRelation($name, $value);
        }

        // DELETE handled separately
        $this->status = self::MANAGED;
        $this->data = $state->getTransactionData();
        $this->updateRawData();
        $this->state = null;

        return $changes;
    }

    /**
     * Reset state.
     */
    public function __destruct()
    {
        unset($this->data, $this->rawData, $this->state, $this->relations);
    }

    /**
     * Keeps a solid copy only of the values that differ from it: an immutable value is compared by itself.
     */
    private function updateRawData(): void
    {
        $this->rawData = [];
        foreach ($this->data as $field => $value) {
            if (!\is_object($value)) {
                continue;
            }
            $solid = self::convertToSolid($value);
            if ($solid !== $value) {
                $this->rawData[$field] = $solid;
            }
        }
    }
}
