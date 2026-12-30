<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeVariableInterface;

use function array_key_exists;
use function is_string;

/**
 * Common base of select, plural and selectordinal arguments.
 */
abstract readonly class AbstractSelect implements ICUTypeInterface, ICUTypeVariableInterface
{
    public const OTHER = 'other';

    public function __construct(public string $value)
    {
    }

    /**
     * Options in ICU serialisation order, `other` is always the last one.
     * Keys are option names (PHP turns numeric names into int keys).
     *
     * @return array<array-key, Types>
     */
    abstract public function getOptions(): array;

    /**
     * Same argument (name, offset, …) with another set of options.
     *
     * @param array<array-key, Types> $options must contain `other`
     */
    abstract public function withOptions(array $options): static;

    public function getValue(): string
    {
        return $this->value;
    }

    /**
     * What the options are chosen by: selectors of one type and one choice name always choose alike.
     */
    public function getChoiceName(): string
    {
        return $this->value;
    }

    /**
     * Key that identifies the selector dimension (type + choice name).
     */
    public function getDimension(): string
    {
        return static::getName() . '|' . $this->getChoiceName();
    }

    /**
     * @param array<array-key, Types> $replace
     */
    public function replaceRecursive(array $replace): static
    {
        return $this->mapOptions(static fn (Types $types): Types => $types->replaceRecursive($replace));
    }

    /**
     * @param callable(Types, string): Types $callback
     */
    public function mapOptions(callable $callback): static
    {
        $options = [];

        foreach ($this->getOptions() as $key => $option) {
            $options[$key] = $callback($option, (string) $key);
        }

        return $this->withOptions($options);
    }

    public function getAllVariants(array $cases = []): array
    {
        return $this->variantsOf($this->getOptions(), $cases);
    }

    public function getAllVariables(): array
    {
        $result = [];

        foreach ($this->getOptions() as $option) {
            $result[] = $option->getAllVariables();
        }

        return array_values(array_unique(array_merge(...$result)));
    }

    /**
     * @param array<array-key, Types> $options
     * @param array<string, array<string, string|string[]|null>> $cases
     *
     * @return Variant[]
     */
    protected function variantsOf(array $options, array $cases): array
    {
        $result = [];
        $other = $options[self::OTHER];
        unset($options[self::OTHER]);

        if ($options === []) {
            return $other->getAllVariants($cases);
        }

        // `other` means "none of the explicit options": keeping the list lets two
        // selectors over the same variable be combined consistently.
        $choices = [...array_map(static fn (int|string $name): array => [(string) $name, $options[$name]], array_keys($options)), [array_map('strval', array_keys($options)), $other]];

        foreach ($choices as [$choice, $option]) {
            // a selector inside an option of one over the same variable: what contradicts it is never shown
            $under = array_key_exists($this->getChoiceName(), $cases[static::getName()] ?? [])
                ? Choice::merge(static::getName(), $this->getChoiceName(), $cases[static::getName()][$this->getChoiceName()], $choice)
                : $choice;

            if ($under !== false) {
                $subCases = $cases;
                $subCases[static::getName()][$this->getChoiceName()] = $under;
                $numbers = is_string($choice) ? Choice::numbers(static::getName(), $this->getChoiceName(), $choice, array_map('strval', array_keys($options))) : [];
                $result[] = array_filter(array_map(
                    fn (Variant $variant): Variant|null => $variant->excluding(static::getName(), $this->getChoiceName(), $numbers),
                    $option->getAllVariants($subCases),
                ));
            }
        }

        return array_merge(...$result);
    }

    abstract public static function getName(): string;

    /**
     * @param array<mixed> $options option name => list of elements (plural types also accept `offset` => int)
     */
    abstract public static function create(string $value, array $options = []): self;
}
