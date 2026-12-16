<?php declare(strict_types=1);

namespace TaxApiReichelt\Core;

/**
 * Why the Reichelt feed could not be loaded or searched; the boundary words it (code plus detail, no user text in the core).
 */
final class FeedError extends \RuntimeException
{
    private function __construct(public readonly string $reason, public readonly string $detail)
    {
        parent::__construct($reason . ': ' . $detail);
    }

    /** A failure kept from before (the nightly renewal's), read back to be worded. */
    public static function kept(string $reason, string $detail): self
    {
        return new self($reason, $detail);
    }

    public static function noUrl(): self
    {
        return new self('no_url', '');
    }

    /** The stored address is not a feed download of Awin's product data service. */
    public static function badUrl(): self
    {
        return new self('bad_url', '');
    }

    public static function emptyQuery(): self
    {
        return new self('empty_query', '');
    }

    /** The downloads of the day are used up (D-1713). */
    public static function dayUsed(int $perDay): self
    {
        return new self('day_used', (string) $perDay);
    }

    /** Awin answered «too many» (HTTP 429) a moment ago; it is left alone for a minute (D-1713). */
    public static function busy(): self
    {
        return new self('busy', '');
    }

    /** Awin answered, but not with a feed: an HTTP error, or a file without the columns needed. */
    public static function refused(string $message): self
    {
        return new self('refused', $message);
    }

    public static function unreachable(string $message): self
    {
        return new self('unreachable', $message);
    }
}
