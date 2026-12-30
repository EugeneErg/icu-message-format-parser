<?php

declare(strict_types=1);

namespace Tests\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\CasesAssemblerInterface;
use EugeneErg\ICUMessageFormatParser\Assembler\MinimalCasesAssembler;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\Parser;
use MessageFormatter;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Messages nobody would think of, the same ones every run: selectors over the same arguments side by side and inside each
 * other, with exact numbers and offsets. What is built from their variants has to format as they do.
 *
 * @internal
 */
final class RandomMessagesTest extends TestCase
{
    private const TEXTS = ['a', 'b c', ' x ', "it''s", '<b>', '.', "'{'", 'Ж', '{a}', '{b}', '{n, number}', '{m, number}'];

    private Randomizer $random;

    protected function setUp(): void
    {
        $this->random = new Randomizer(new Mt19937(7));
    }

    #[RequiresPhpExtension('intl')]
    #[Test]
    #[TestWith([new MinimalCasesAssembler()])]
    #[TestWith([new TreeCasesAssembler()])]
    public function rebuiltMessageFormatsAsTheOriginal(CasesAssemblerInterface $assembler): void
    {
        $parser = new Parser();
        $checked = 0;

        for ($number = 0; $number < 100; ++$number) {
            $message = $this->message(2);
            $rebuilt = (string) $parser->casesToTypes($parser->typesToCases($parser->parse($message)), $assembler);

            foreach ([0, 1, 2, 3, 5] as $n) {
                foreach (['x', 'q'] as $g) {
                    $values = ['a' => 'A', 'b' => 'B', 'n' => $n, 'm' => $n + 1, 'g' => $g, 'h' => 'x'];
                    $expected = $this->format($message, $values);

                    if ($expected !== null) {
                        $this->assertSame($expected, $this->format($rebuilt, $values), $message . "\n" . $rebuilt . "\n" . json_encode($values));
                        ++$checked;
                    }
                }
            }
        }

        $this->assertGreaterThan(500, $checked);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function format(string $message, array $values): string|null
    {
        try {
            $text = (new MessageFormatter('en', $message))->format($values);
        } catch (Throwable) {
            return null;
        }

        return $text === false ? null : $text;
    }

    private function message(int $depth): string
    {
        $message = '';

        for ($left = $this->random->getInt(1, 3); $left > 0; --$left) {
            $message .= match ($depth === 0 ? 0 : $this->random->getInt(0, 4)) {
                0, 1 => self::TEXTS[$this->random->getInt(0, 11)],
                2 => $this->plural('plural', $depth),
                3 => $this->plural('selectordinal', $depth),
                default => '{' . ['g', 'h'][$this->random->getInt(0, 1)] . ', select, x {' . $this->message($depth - 1) . '} other {' . $this->message($depth - 1) . '}}',
            };
        }

        return $message;
    }

    private function plural(string $type, int $depth): string
    {
        $options = '';

        foreach (['=0', '=1', 'one', 'two', 'few'] as $option) {
            if ($this->random->getInt(0, 2) === 0) {
                $options .= ' ' . $option . ' {' . $this->message($depth - 1) . ($this->random->getInt(0, 1) === 0 ? '#' : '') . '}';
            }
        }

        return '{' . ['n', 'm'][$this->random->getInt(0, 1)] . ', ' . $type . ',' . ($this->random->getInt(0, 2) === 0 ? ' offset:1' : '')
            . $options . ' other {' . $this->message($depth - 1) . '#}}';
    }
}
