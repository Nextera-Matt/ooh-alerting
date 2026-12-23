<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use InvalidArgumentException;
use MattHodges\OohAlerting\PhraseMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhraseMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function subjects(): iterable
    {
        yield 'whole word' => ['server down since 1am', 'down'];
        yield 'any case' => ['SERVER DOWN', 'down'];
        yield 'next to punctuation' => ['Site (down)!', 'down'];
        yield 'next to an underscore' => ['db_down alert', 'down'];
        yield 'phrase' => ['Possible Data Loss on backup', 'data loss'];
        yield 'phrase with uneven spacing' => ["data \t loss", 'data loss'];
        yield 'keyword with regex characters' => ['Seeing 5xx (all) today', '5xx (all)'];
        yield 'invalid UTF-8 elsewhere in the subject' => ["caf\xE9 is down", 'down'];

        yield 'Download' => ['Download link', null];
        yield 'downgrade' => ['Please downgrade my plan', null];
        yield 'Markdown' => ['Markdown not rendering', null];
        yield 'accented letter after the word' => ['downé', null];
        yield 'phrase inside longer words' => ['metadata losses', null];
        yield 'phrase words apart' => ['data and loss', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('subjects')]
    public function testFind(string $subject, ?string $expected): void
    {
        $matcher = new PhraseMatcher(['down', 'data loss', '5xx (all)']);

        self::assertSame($expected, $matcher->find($subject));
    }

    public function testNoPhrasesNeverMatch(): void
    {
        self::assertNull((new PhraseMatcher([]))->find('server down'));
    }

    public function testBlankPhraseIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PhraseMatcher(['down', '  ']);
    }
}
