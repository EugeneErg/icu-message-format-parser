<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Choice;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

use function array_key_exists;
use function count;
use function is_string;

/**
 * Builds the variator: a selector tree whose leaves are variant keys.
 * Formatting the variator with real values yields the key of the matching variant.
 */
final readonly class VariatorBuilder
{
    /**
     * @param array<string, class-string<AbstractSelect>> $classes selector type name => class, used when no prototype is known
     */
    public function __construct(private array $classes = [])
    {
    }

    /**
     * The selector to ask first: one that every variant chooses by, or the variants of the branches without it would be
     * lost; and one that has the same options for all of them, when there is one.
     *
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases
     *
     * @return array{string, string}|null
     */
    private static function first(array $cases): array|null
    {
        $shared = null;

        foreach ($cases === [] ? [] : $cases[array_key_first($cases)] as $class => $names) {
            foreach (array_keys($names) as $name) {
                $choices = array_filter($cases, static fn (array $classes): bool => array_key_exists($name, $classes[$class] ?? []));

                if (count($choices) !== count($cases)) {
                    continue;
                }

                $dimension = [$class, $name];
                $shared ??= $dimension;
                $choices = array_map(static fn (array $classes): array|string|null => $classes[$class][$name] ?? null, $choices);
                $options = self::options($choices);

                if (array_filter($choices, static fn (array|string|null $choice): bool => !is_string($choice) && array_diff($options, $choice ?? []) !== []) === []) {
                    return $dimension;
                }
            }
        }

        return $shared;
    }

    /**
     * @param array<string, string|string[]|null> $choices
     *
     * @return list<string>
     */
    private static function options(array $choices): array
    {
        return array_values(array_unique(array_filter($choices, is_string(...))));
    }

    /**
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases variant key => selector choices
     * @param array<string, AbstractSelect> $prototypes dimension => original selector (keeps offset)
     */
    public function build(array $cases, array $prototypes = []): Types
    {
        return new Types([$this->node($cases, $prototypes)]);
    }

    /**
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases
     * @param array<string, AbstractSelect> $prototypes
     */
    private function node(array $cases, array $prototypes): AbstractSelect|Pattern
    {
        $dimension = self::first($cases);

        if ($dimension !== null) {
            [$class, $name] = $dimension;
            $choices = [];

            foreach ($cases as $key => $classes) {
                $choices[$key] = $classes[$class][$name];
                unset($cases[$key][$class][$name]);
            }

            return $this->select($class, $name, $choices, $cases, $prototypes);
        }

        return new Pattern((string) array_key_first($cases));
    }

    /**
     * @param array<string, string|string[]|null> $choices
     * @param array<string, array<string, array<string, string|string[]|null>>> $cases
     * @param array<string, AbstractSelect> $prototypes
     */
    private function select(string $class, string $name, array $choices, array $cases, array $prototypes): AbstractSelect
    {
        $grouped = [];

        foreach ($choices as $key => $choice) {
            // what is `other` in a branch without an option is that option's too
            foreach (is_string($choice) ? [] : self::options($choices) as $option) {
                if (Choice::merge($class, $name, $option, $choice) !== false) {
                    $grouped[$option][$key] = $cases[$key];
                }
            }

            $grouped[is_string($choice) ? $choice : AbstractSelect::OTHER][$key] = $cases[$key];
        }

        if (!isset($grouped[AbstractSelect::OTHER])) {
            // `other` was pruned as contradictory: any branch can serve as fallback
            $grouped[AbstractSelect::OTHER] = array_pop($grouped) ?? [];
        }

        $options = [];

        foreach ($grouped as $option => $subCases) {
            $options[$option] = new Types([$this->node($subCases, $prototypes)]);
        }

        $prototype = $prototypes[$class . '|' . $name] ?? null;

        if ($prototype !== null) {
            return $prototype->withOptions($options);
        }

        $selectClass = $this->classes[$class] ?? throw InvalidMessageException::unknownType($class);

        return $selectClass::create($name, array_map(static fn (Types $types): array => $types->types, $options));
    }
}
