<?php declare(strict_types=1);

namespace TaxApiReichelt\WordPress;

use Taxmod\Core\Http\CallLimit;
use Taxmod\Core\Http\HttpRequest;
use Taxmod\Core\Http\HttpTransport;
use Taxmod\WordPress\Http\WpHttpTransport;
use Taxmod\WordPress\Import\StoredSecrets;
use TaxApiReichelt\Core\AwinFeed;
use TaxApiReichelt\Core\FeedError;

/**
 * The Reichelt feed on this site: downloaded from Awin over the modeller's limited port (D-1713) only when asked — a search
 * of the purchasing page or the settings — and the kept list is older than a day; read into a slim list in a folder of
 * its own under wp-content that the web cannot open. A search reads that list, never the web.
 */
final class FeedClient
{
    /** Downloads a day at most: the feed is renewed daily, the rest is for a failed try. */
    public const PER_DAY = 3;

    /** Age at which the kept list is renewed on the next search. */
    public const FRESH = DAY_IN_SECONDS;

    /** When the list was last read and how many articles it has; not secret. */
    public const STATE = 'taxmod_reichelt_feed';

    /** The nightly renewal (Stefan 16.12.2026: «täglich, wöchentlich reicht auch»), run by WordPress cron — on Strato by its hourly cron job. */
    public const NIGHTLY = 'taxmod_reichelt_feed_nightly';

    /** The last nightly try that failed (reason and when), until one succeeds; not secret. */
    public const FAILED = 'taxmod_reichelt_feed_failed';

    private readonly HttpTransport $transport;

    public function __construct(private readonly StoredSecrets $url, ?HttpTransport $transport = null)
    {
        // D-1713: the supplier's limits on the modeller's port; no brake of the module's own. The whole range takes a while.
        $this->transport = $transport ?? WpHttpTransport::limited(
            static fn (string $reason): \Throwable => FeedError::unreachable($reason),
            CallLimit::perSecond('reichelt-awin', 1, self::PER_DAY),
            static fn (string $why, CallLimit $limit): \Throwable => $why === 'day' ? FeedError::dayUsed($limit->perDay) : FeedError::busy(),
            timeout: 180,
        );
    }

    /**
     * The offers for a search; renews the list first when it is missing or older than a day. When renewing fails but an
     * older list is kept, that one answers and the failure goes along.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?FeedError} the offers and why the list could not be renewed, if so
     */
    public function search(string $query): array
    {
        $failed = null;

        if (self::age() === null || self::age() > self::FRESH) {
            try {
                $this->load();
            } catch (FeedError $e) {
                if (! is_readable(self::file())) {
                    throw $e;
                }

                $failed = $e;
            }
        }

        $slim = fopen(self::file(), 'rb');

        if ($slim === false) {
            throw FeedError::unreachable('list not readable');
        }

        try {
            return [AwinFeed::search($slim, $query), $failed];
        } finally {
            fclose($slim);
        }
    }

    /** Downloads the feed now and replaces the kept list. @return int the articles read */
    public function load(): int
    {
        $url = ($this->url->values() ?? throw FeedError::noUrl())[0];

        if (! AwinFeed::isFeedUrl($url)) {
            throw FeedError::badUrl();
        }

        $response = $this->transport->send(new HttpRequest('GET', $url, ['Accept' => 'text/csv, application/gzip, */*']));

        if ($response->status >= 400 || $response->body === '') {
            throw FeedError::refused('HTTP ' . $response->status);
        }

        self::folder();
        $raw  = self::file() . '.download';
        $next = self::file() . '.next';
        file_put_contents($raw, $response->body);
        unset($response);
        $in  = gzopen($raw, 'rb');
        $out = fopen($next, 'wb');

        if ($in === false || $out === false) {
            @unlink($raw);

            throw FeedError::unreachable('cannot write ' . self::folder());
        }

        try {
            $count = AwinFeed::slim($in, $out);
        } finally {
            gzclose($in);
            fclose($out);
            @unlink($raw);
        }

        if ($count === 0) {
            @unlink($next);

            throw FeedError::refused('no articles');
        }

        rename($next, self::file());
        update_option(self::STATE, ['at' => time(), 'count' => $count], false);

        return $count;
    }

    /**
     * The nightly renewal: loads the feed when an address is stored and the kept list is older than a day (a search may
     * have renewed it already). A failure is kept for the settings, never thrown — cron has no one to tell.
     */
    public static function nightly(StoredSecrets $url, ?HttpTransport $transport = null): void
    {
        $age = self::age();

        if ($url->values() === null || ($age !== null && $age < self::FRESH - HOUR_IN_SECONDS)) {
            return;
        }

        try {
            (new self($url, $transport))->load();
            delete_option(self::FAILED);
        } catch (FeedError $e) {
            update_option(self::FAILED, ['at' => time(), 'reason' => $e->reason, 'detail' => $e->detail], false);
        }
    }

    /** @return array{at: int, reason: string, detail: string}|null the last nightly failure, null after a success */
    public static function failed(): ?array
    {
        $failed = get_option(self::FAILED, null);

        return is_array($failed) && isset($failed['at'], $failed['reason']) ? ['at' => (int) $failed['at'], 'reason' => (string) $failed['reason'], 'detail' => (string) ($failed['detail'] ?? '')] : null;
    }

    /** The next night at 04:00 site time, for the first schedule. */
    public static function nextNight(): int
    {
        $night = new \DateTimeImmutable('today 04:00', wp_timezone());

        return ($night->getTimestamp() > time() ? $night : $night->modify('+1 day'))->getTimestamp();
    }

    /** Seconds since the list was read, null when there is none. */
    public static function age(): ?int
    {
        $state = get_option(self::STATE, []);

        return is_array($state) && isset($state['at']) && is_readable(self::file()) ? max(0, time() - (int) $state['at']) : null;
    }

    /** The articles of the kept list. */
    public static function count(): int
    {
        $state = get_option(self::STATE, []);

        return is_array($state) ? (int) ($state['count'] ?? 0) : 0;
    }

    /** Removes the kept list (the address was deleted). */
    public static function forget(): void
    {
        @unlink(self::file());
        delete_option(self::STATE);
        delete_option(self::FAILED);
    }

    private static function file(): string
    {
        return WP_CONTENT_DIR . '/taxmod-reichelt/feed.tsv';
    }

    /** The folder, made on first use and closed to the web (prices are public, the list need not be). */
    private static function folder(): string
    {
        $dir = dirname(self::file());

        if (! is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        if (! is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            file_put_contents($dir . '/index.php', "<?php\n// Silence.\n");
        }

        return $dir;
    }
}
