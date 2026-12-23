<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use InvalidArgumentException;
use RuntimeException;

/**
 * Finds whole words or phrases in text, ignoring case.
 *
 * "down" matches "Server DOWN!" and "db_down" but not "Download", "downgrade"
 * or "Markdown". Inflections are separate words, so list "outage" and
 * "outages" if both should match.
 */
final readonly class PhraseMatcher
{
    /** @var array<string, string> Phrase => regular expression */
    private array $patterns;

    /**
     * @param list<string> $phrases
     */
    public function __construct(array $phrases)
    {
        $patterns = [];
        foreach ($phrases as $phrase) {
            $words = preg_split('/\s+/u', $phrase, -1, PREG_SPLIT_NO_EMPTY);
            if ($words === false || $words === []) {
                throw new InvalidArgumentException('Phrases must be non-blank UTF-8 text.');
            }

            $body = implode('\s+', array_map(static fn (string $word): string => preg_quote($word, '/'), $words));
            // \b counts "_" as part of a word, which would miss "db_down".
            $patterns[$phrase] = '/(?<![\p{L}\p{M}\p{N}])' . $body . '(?![\p{L}\p{M}\p{N}])/iu';
        }

        $this->patterns = $patterns;
    }

    /**
     * Returns the first configured phrase found in the text, or null.
     */
    public function find(string $text): ?string
    {
        // Invalid UTF-8 makes preg_match() fail, which must not read as "no match".
        $text = mb_scrub($text, 'UTF-8');

        foreach ($this->patterns as $phrase => $pattern) {
            $result = preg_match($pattern, $text);
            if ($result === false) {
                throw new RuntimeException('Phrase matching failed: ' . preg_last_error_msg());
            }
            if ($result === 1) {
                return (string) $phrase;
            }
        }

        return null;
    }
}
