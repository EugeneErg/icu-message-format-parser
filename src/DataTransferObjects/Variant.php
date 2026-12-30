<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeMergeInterface;

use function array_key_exists;
use function count;
use function in_array;

final readonly class Variant
{
    public Types $types;

    /**
     * @param array<string, array<string, string|string[]|null>> $cases
     * @param array<string, array<string, list<string>>> $excluded exact numbers that the category in $cases is not for:
     *                                                             "=1" when the plural has it besides `one`
     */
    public function __construct(
        Types|null $types = null,
        public array $cases = [],
        public array $excluded = [],
    ) {
        $this->types = $types ?? new Types();
    }

    /**
     * The variant of an option whose plural has options for these numbers besides it; null when it is for one of them.
     *
     * @param list<string> $numbers
     *
     * @internal
     */
    public function excluding(string $type, string $name, array $numbers): self|null
    {
        return $numbers === [] ? $this : $this->merge(new self(excluded: [$type => [$name => $numbers]]));
    }

    public function merge(self $variant): self|null
    {
        $cases = $this->mergeCases($variant->cases);

        if ($cases === null) {
            return null;
        }

        $excluded = $this->excluded;

        foreach ($variant->excluded as $type => $names) {
            foreach ($names as $name => $numbers) {
                $excluded[$type][$name] = [...$excluded[$type][$name] ?? [], ...$numbers];
            }
        }

        foreach ($excluded as $type => $names) {
            foreach ($names as $name => $numbers) {
                if (in_array($cases[$type][$name] ?? null, $numbers, true)) {
                    return null;
                }
            }
        }

        $left = $this->types->types;
        $right = $variant->types->types;

        if (count($left) === 0 || count($right) === 0) {
            return new self(
                types: new Types(array_merge($left, $right)),
                cases: $cases,
                excluded: $excluded,
            );
        }

        $last = array_pop($left);
        $first = array_shift($right);
        $merge = $last instanceof ICUTypeMergeInterface && $first instanceof $last
            ? $last->merge($first)
            : [$last, $first];

        return new self(
            types: new Types(array_merge($left, $merge, $right)),
            cases: $cases,
            excluded: $excluded,
        );
    }

    /**
     * Combines the selector choices of two variants. A choice is either an explicit
     * option (string) or "none of these options" (string[], the `other` branch;
     * null is accepted as an empty list for backward compatibility).
     * Returns null when the choices contradict each other.
     *
     * @param array<string, array<string, string|string[]|null>> $cases
     *
     * @return array<string, array<string, string|string[]|null>>|null
     */
    private function mergeCases(array $cases): array|null
    {
        foreach ($this->cases as $class => $values) {
            foreach ($values as $name => $value) {
                if (!isset($cases[$class]) || !array_key_exists($name, $cases[$class])) {
                    $cases[$class][$name] = $value;

                    continue;
                }

                $merged = Choice::merge($class, $name, $value, $cases[$class][$name]);

                if ($merged === false) {
                    return null;
                }

                $cases[$class][$name] = $merged;
            }
        }

        return $cases;
    }
}
