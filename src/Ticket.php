<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

final readonly class Ticket
{
    private function __construct(
        public string $id,
        public string $clientId,
        public string $subject,
    ) {
    }

    /**
     * Validates one raw item from a ticket feed.
     *
     * A missing subject is allowed: email tickets often have none, and a VIP
     * client must still page. Without an id or client id there is nothing to
     * deduplicate or classify on.
     *
     * @throws InvalidTicket
     */
    public static function fromFeed(mixed $raw): self
    {
        if (!is_array($raw)) {
            throw new InvalidTicket('ticket is not an array');
        }

        $subject = $raw['subject'] ?? '';
        if (!is_string($subject)) {
            throw new InvalidTicket('subject is not a string');
        }

        return new self(
            self::identifier($raw, 'id'),
            self::identifier($raw, 'client_id'),
            $subject,
        );
    }

    /**
     * @param array<mixed> $raw
     */
    private static function identifier(array $raw, string $field): string
    {
        $value = $raw[$field] ?? null;
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidTicket("{$field} is missing or invalid");
        }

        return $value;
    }
}
