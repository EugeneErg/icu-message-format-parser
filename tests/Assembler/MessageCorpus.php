<?php

declare(strict_types=1);

namespace Tests\Assembler;

/**
 * Real-life-like messages used to check that rebuilt messages stay equivalent.
 */
final class MessageCorpus
{
    /**
     * Messages that the minimal assembler must rebuild exactly as written.
     *
     * @return iterable<string, array{string}>
     */
    public static function canonical(): iterable
    {
        yield 'plain text' => ['Hello world'];

        yield 'variable only' => ['Hello {name}!'];

        yield 'single select' => ['{gender, select, male {He} female {She} other {They}} came.'];

        yield 'select and plural' => ['{gender, select, male {He} female {She} other {They}} liked {count, plural, one {1 post} other {# posts}}.'];

        yield 'three independent selects' => ['{a, select, x {X} other {O}} and {b, select, y {Y} other {P}} and {c, select, z {Z} other {Q}}!'];

        yield 'exact plural cases' => ['You have {n, plural, =0 {no messages} one {one message} other {# messages}} in {folder, select, inbox {Inbox} other {{folder}}}.'];

        yield 'selectordinal' => ['{n, selectordinal, one {#st} two {#nd} few {#rd} other {#th}} place for {g, select, f {her} other {him}}'];

        yield 'literal hash outside plural' => ['{n, plural, one {a} other {b}} #tag'];

        yield 'nested select keeps literal hash' => ['{n, plural, one {{g, select, m {# M} other {O}}} other {{g, select, m {# MM} other {OO}}}}'];

        yield 'five selectors' => ['{a, select, x {A1} y {A2} other {A3}} {b, select, x {B1} y {B2} other {B3}} {c, select, x {C1} y {C2} other {C3}} {d, plural, one {# D} few {# Dd} other {# Ds}} {e, select, x {E1} other {E2}}'];

        yield 'typed arguments' => ['{count, plural, one {# file} other {# files}} of {size, number, ::compact-short} on {d, date, short}'];

        yield 'plural with offset' => ['{n, plural, offset:1 =0 {nobody} =1 {only you} one {you and # other} other {you and # others}}'];

        yield 'selectordinal with offset' => ['{n, selectordinal, offset:1 one {#st} other {#th}} and {g, select, f {her} other {him}}'];

        yield 'quoted text' => ["{n, plural, one {'{'#'}'} other {it's #}}"];
    }

    /**
     * Messages that are rebuilt equivalent but not necessarily identical.
     *
     * @return iterable<string, array{string}>
     */
    public static function equivalent(): iterable
    {
        yield from self::canonical();

        yield 'offset' => ['{host_gender, select, female {{guests, plural, offset:1 =0 {{host} does not give a party.} =1 {{host} invites {guest} to her party.} =2 {{host} invites {guest} and one other person to her party.} other {{host} invites {guest} and # other people to her party.}}} male {{guests, plural, offset:1 =0 {{host} does not give a party.} =1 {{host} invites {guest} to his party.} =2 {{host} invites {guest} and one other person to his party.} other {{host} invites {guest} and # other people to his party.}}} other {{guests, plural, offset:1 =0 {{host} does not give a party.} =1 {{host} invites {guest} to their party.} =2 {{host} invites {guest} and one other person to their party.} other {{host} invites {guest} and # other people to their party.}}}}'];

        yield 'same variable twice' => ['{a, select, x {X} other {O}}-{a, select, x {Y} other {P}}'];

        yield 'same variable, different options' => ['{a, select, x {X} other {O}}-{a, select, y {Y} other {P}}'];

        yield 'select nested in one branch' => ['{a, select, x {{b, select, y {XY} other {XO}}} other {O}}'];

        yield 'plural inside select' => ['{g, select, f {She has {n, plural, one {# cat} other {# cats}}} other {He has {n, plural, one {# cat} other {# cats}}}}'];

        yield 'nested plurals' => ['{a, plural, one {{b, plural, one {# b} other {# bs}}} other {{b, plural, one {# b} other {# bs}} and more}}'];

        yield 'select in one branch, another select after' => ['{n, plural, one {{h, select, x {X} other {O}}.} other {A}} {g, select, x {G} other {H}}'];

        yield 'other options in another branch' => ['{g, select, a {{n, plural, two {T} other {O}}} other {{n, plural, one {U} other {V}}}}'];

        yield 'with an offset and without' => ['{n, plural, offset:1 =0 {no} one {{g} and # other} other {{g} and # others}} {n, plural, one {# like} other {# likes}}'];

        yield 'exact number and its category' => ['{n, plural, =1 {A} other {B}} {n, plural, one {x} other {y}}'];

        yield 'plural in a plural over the same number' => ['{n, plural, =1 {{n, plural, one {a} other {b}}} other {{n, plural, offset:1 one {# c} other {# d}}}}'];

        yield 'numeric options' => ['{a, select, 1 {X} 2 {O} other {O}} {b, select, 1 {Y} other {P}}'];

        yield 'exact number like other, not like one' => ['{n, plural, =1 {items} one {item} other {items}}'];

        yield 'empty branch' => ['You have {new, select, yes {new } other {}}messages'];
    }
}
