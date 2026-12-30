<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use function in_array;
use function is_string;

/**
 * What a variant says of a selector: an option it is under ("one", "=1", "male"), or the options it is not under, for
 * `other`.
 *
 * "=1" and "one" of plurals over one number are not a contradiction: 1 is `one` in every language that has the form.
 *
 * @internal
 */
final class Choice
{
    /**
     * By CLDR, a language that has the category has the number in it, of cardinals and of ordinals alike. There are no
     * more such numbers: 0 is `one` in French and `other` in English. ICU asks for the category of -1 as for that of 1.
     */
    private const CATEGORIES = [0 => 'zero', 1 => 'one', 2 => 'two'];

    /**
     * What the options of a plural are chosen by. With an offset the category is that of another number, so
     * `{n, plural, offset:1 …}` and `{n, plural, …}` choose on their own.
     */
    public static function name(string $argument, int $offset): string
    {
        return $offset === 0 ? $argument : $argument . ' offset:' . $offset;
    }

    /**
     * The category an exact option of a plural is sure to be in when the language has it: "one" for "=1", or for "=2"
     * with an offset of 1.
     */
    public static function category(string $type, string $name, string $option): string|null
    {
        if (!in_array($type, [Plural::getName(), SelectOrdinal::getName()], true) || preg_match('/\\A=(\\d+)\\z/', $option, $match) !== 1) {
            return null;
        }

        $offset = preg_match('/ offset:(-?\\d+)\\z/', $name, $shift) === 1 ? (int) $shift[1] : 0;

        return self::CATEGORIES[abs((int) $match[1] - $offset)] ?? null;
    }

    /**
     * The exact options among $options that are sure to be in the category.
     *
     * @param list<string> $options
     *
     * @return list<string>
     */
    public static function numbers(string $type, string $name, string $category, array $options): array
    {
        return array_values(array_filter($options, static fn (string $option): bool => self::category($type, $name, $option) === $category));
    }

    /**
     * The options of a plural that $given, which has no option for $option, shows for it: "one" for "=1", or `other`.
     *
     * @param list<string> $given
     */
    public static function fallback(string $type, string $name, string $option, array $given): string
    {
        $category = self::category($type, $name, $option);

        return $category !== null && in_array($category, $given, true) ? $category : AbstractSelect::OTHER;
    }

    /**
     * Both choices at once; false when they contradict each other. Null is an empty list.
     *
     * @param string|string[]|null $left
     * @param string|string[]|null $right
     *
     * @return false|string|string[]
     */
    public static function merge(string $type, string $name, array|string|null $left, array|string|null $right): array|false|string
    {
        if (is_string($left) && is_string($right)) {
            return match (true) {
                $left === $right, self::category($type, $name, $left) === $right => $left,
                self::category($type, $name, $right) === $left => $right,
                default => false,
            };
        }

        if (is_string($left) || is_string($right)) {
            /** @var string $chosen */
            $chosen = is_string($left) ? $left : $right;
            $excluded = (is_string($left) ? $right : $left) ?? [];

            return in_array($chosen, $excluded, true) || in_array(self::category($type, $name, $chosen), $excluded, true) ? false : $chosen;
        }

        return array_values(array_unique([...$left ?? [], ...$right ?? []]));
    }
}
