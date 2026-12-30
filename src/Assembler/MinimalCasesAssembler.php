<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Factorizer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Renderer;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Row;
use EugeneErg\ICUMessageFormatParser\Assembler\Minimal\Tokenizer;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Choice;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

/**
 * Builds a compact message: text shared by variants is written once and selectors
 * only wrap the words that actually differ.
 *
 *     He liked 1 post. / He liked {count} posts. / She liked 1 post. / …
 *     → {gender, select, male {He} female {She} other {They}} liked {count, plural, one {1 post} other {# posts}}.
 */
final readonly class MinimalCasesAssembler implements CasesAssemblerInterface
{
    /**
     * @param int<1, max> $exhaustiveLimit up to this number of selectors every split order is evaluated
     */
    public function __construct(
        private int $exhaustiveLimit = 4,
        private Tokenizer $tokenizer = new Tokenizer(),
        private VariatorLeaves $leaves = new VariatorLeaves(),
    ) {
    }

    public function assemble(Cases $cases): Types
    {
        $selectors = $this->leaves->selectors($cases);
        $rows = [];

        $leaves = $this->leaves->collect($cases);
        $known = $this->options($leaves);

        foreach ($leaves as $leaf) {
            $variant = $cases->types[$leaf['key']] ?? throw InvalidMessageException::missingCase($leaf['key']);
            $tokens = $this->tokenizer->tokenize($variant);

            foreach ($this->paths($leaf['path'], $leaf['options'], $known) as $path) {
                $rows[] = new Row($path, $tokens);
            }
        }

        $renderer = new Renderer($selectors);
        $nodes = (new Factorizer($selectors, $renderer, $this->exhaustiveLimit))
            ->factorize($rows, array_keys($selectors));

        return $renderer->render($nodes)->withNumericPluralArguments();
    }

    /**
     * Every option of a dimension, in whatever branch it is.
     *
     * @param list<array{key: string, path: array<string, string>, options: array<string, list<string>>}> $leaves
     *
     * @return array<string, list<string>>
     */
    private function options(array $leaves): array
    {
        $result = [];

        foreach ($leaves as ['options' => $options]) {
            foreach ($options as $dimension => $names) {
                $result[$dimension] = array_values(array_unique([...$result[$dimension] ?? [], ...$names]));
            }
        }

        return $result;
    }

    /**
     * The path of a variant, and the same for the options that the selector has in another branch only: where there is no
     * `two`, two is `other`. Without them the branches could not be split by one selector.
     *
     * @param array<string, string> $path
     * @param array<string, list<string>> $options
     * @param array<string, list<string>> $known
     *
     * @return list<array<string, string>>
     */
    private function paths(array $path, array $options, array $known): array
    {
        $result = [$path];

        foreach ($path as $dimension => $option) {
            [$type, $name] = explode('|', $dimension, 2);
            $covered = array_filter(
                array_diff($known[$dimension], $options[$dimension]),
                static fn (string $missing): bool => Choice::fallback($type, $name, $missing, $options[$dimension]) === $option,
            );

            foreach ($result as $row) {
                foreach ($covered as $missing) {
                    $result[] = [...$row, $dimension => $missing];
                }
            }
        }

        return $result;
    }
}
