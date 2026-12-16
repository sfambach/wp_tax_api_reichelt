<?php declare(strict_types=1);

namespace TaxApiReichelt\Core;

use Taxmod\Core\Renderer\DecimalText;

/**
 * Reichelt's product data feed as Awin hands it to its publishers (Reichelt has no API and stops robots at its shop with a
 * security check; the feed is the official way, Stefan 16.12.2026). The feed is one CSV of the whole range: it is read
 * once into a slim local list of the columns the purchasing page needs, and a search reads that list, never the web.
 *
 * ```mermaid
 * flowchart LR
 *   A["productdata.awin.com · Feed (CSV, gz)"] -->|"auf Klick, höchstens 1× am Tag"| S["schlanke Liste (TSV)"] --> Q["Suche je Position"] --> O["Angebote «Reichelt»: Nr., Preis, Lager"]
 * ```
 *
 * The feed names a single price per article (`search_price`, the shop price for private customers, VAT included) — it
 * goes out as one break from 1. Prices stay in the feed's currency; the modeller converts (D-1027).
 *
 * @see https://wiki.awin.com/index.php/Product_Feeds_for_Publishers
 */
final class AwinFeed
{
    public const MERCHANT = 'Reichelt';
    public const SOURCE   = 'Awin';
    public const HOST     = 'productdata.awin.com';

    /** Hits per search at most. */
    public const LIMIT = 10;

    /**
     * The columns of the slim list, in order; each one taken from the first feed column of its list that the feed has.
     * `number` is Reichelt's article number (Awin: `merchant_product_id`).
     */
    public const COLUMNS = [
        'number' => ['merchant_product_id'],
        'mpn'    => ['mpn', 'model_number'],
        'ean'    => ['ean', 'product_gtin', 'upc'],
        'maker'  => ['brand_name', 'manufacturer'],
        'name'   => ['product_name'],
        'price'  => ['search_price', 'store_price', 'display_price'],
        'currency' => ['currency'],
        'stock'  => ['stock_quantity'],
        'in_stock' => ['in_stock', 'is_for_sale'],
        'url'    => ['merchant_deep_link', 'aw_deep_link'],
    ];

    /** Without these the feed is of no use. */
    private const NEEDED = ['number', 'name', 'price'];

    /**
     * Whether an address is a feed download of Awin's product data service (https, the right host) — the module asks no
     * other address, so a stored address cannot send the site elsewhere.
     */
    public static function isFeedUrl(string $url): bool
    {
        $parts = parse_url(trim($url));

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && mb_strtolower((string) ($parts['host'] ?? '')) === self::HOST
            && str_starts_with((string) ($parts['path'] ?? ''), '/datafeed/');
    }

    /**
     * Reads the feed (CSV, gzip or plain; comma, semicolon, tab or pipe) from `$in` and writes the slim list to `$out`,
     * one article a line, tab separated, in the order of {@see COLUMNS}.
     *
     * @param resource $in  readable, e.g. `gzopen()` of the downloaded file (reads plain files too)
     * @param resource $out writable
     * @return int the articles written
     */
    public static function slim($in, $out): int
    {
        $head = self::line($in);

        if ($head === null) {
            throw FeedError::refused('empty feed');
        }

        $delimiter = self::delimiter($head);
        $names     = array_map(static fn (string $name): string => mb_strtolower(trim($name, " \t\"\u{FEFF}")), str_getcsv(self::bomless($head), $delimiter, '"', ''));
        $at        = [];

        foreach (self::COLUMNS as $column => $candidates) {
            foreach ($candidates as $candidate) {
                $index = array_search($candidate, $names, true);

                if ($index !== false) {
                    $at[$column] = $index;
                    break;
                }
            }
        }

        $missing = array_diff(self::NEEDED, array_keys($at));

        if ($missing !== []) {
            throw FeedError::refused('feed without ' . implode(', ', array_map(static fn (string $c): string => self::COLUMNS[$c][0], $missing)));
        }

        $count = 0;

        while (($line = self::line($in)) !== null) {
            if (trim($line) === '') {
                continue;
            }

            $cells = str_getcsv($line, $delimiter, '"', '');
            $row   = [];

            foreach (array_keys(self::COLUMNS) as $column) {
                $row[] = isset($at[$column]) ? self::clean((string) ($cells[$at[$column]] ?? '')) : '';
            }

            // D-1501: the price in the stored form (0.05), whether the feed writes «0.05» or «0,05».
            $row[5] = DecimalText::typed($row[5]) ?? '';

            if ($row[0] === '' || $row[5] === '') {
                continue;
            }

            fwrite($out, implode("\t", $row) . "\n");
            $count++;
        }

        return $count;
    }

    /**
     * The offers of the slim list for a search: the articles whose Reichelt number, maker number or EAN is the query first
     * (spaces, dashes and dots ignored: «BC 547C» is «BC547C»), then those whose name holds every word of it.
     *
     * @param resource $slim the slim list, readable
     * @return list<array{merchant: string, number: string, maker: string, maker_number: string, description: string, stock?: int, breaks: list<array{0: int, 1: float}>, currency: string, min: int, mult: int, url: string, via: string}>
     */
    public static function search($slim, string $query, int $limit = self::LIMIT): array
    {
        $query = trim($query);

        if ($query === '') {
            throw FeedError::emptyQuery();
        }

        $key   = self::key($query);
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($query)) ?: [], static fn (string $w): bool => $w !== ''));
        $exact = [];
        $loose = [];

        while (($line = fgets($slim)) !== false) {
            $row = explode("\t", rtrim($line, "\n"));

            if (count($row) < count(self::COLUMNS)) {
                continue;
            }

            if ($key !== '' && ($key === self::key($row[0]) || $key === self::key($row[1]) || $key === self::key($row[2]))) {
                $exact[] = self::offer($row);
                continue;
            }

            if (count($loose) < $limit && self::holds(mb_strtolower($row[4] . ' ' . $row[0] . ' ' . $row[1]), $words)) {
                $loose[] = self::offer($row);
            }
        }

        return array_slice([...$exact, ...$loose], 0, $limit);
    }

    /** A number for comparing: lower case, without spaces, dashes, dots and slashes. */
    public static function key(string $number): string
    {
        return (string) preg_replace('/[\s\-\.\/_]+/u', '', mb_strtolower(trim($number)));
    }

    /**
     * @param list<string> $row a line of the slim list
     * @return array<string, mixed>
     */
    private static function offer(array $row): array
    {
        [$number, $mpn, , $maker, $name, $price, $currency, $stock, $inStock, $url] = $row;
        $offer = [
            'merchant'     => self::MERCHANT,
            'number'       => $number,
            'maker'        => $maker,
            'maker_number' => $mpn,
            'description'  => $name,
            'breaks'       => [[1, (float) $price]],
            'currency'     => $currency === '' ? 'EUR' : strtoupper($currency),
            'min'          => 1,
            'mult'         => 1,
            'url'          => $url,
            'via'          => self::SOURCE,
        ];

        // The stock only when the feed knows it: a count, else «not in stock» as 0; «in stock» without a count says nothing of how many.
        if (is_numeric($stock)) {
            $offer['stock'] = max(0, (int) $stock);
        } elseif (in_array(mb_strtolower($inStock), ['0', 'no', 'false', 'nein'], true)) {
            $offer['stock'] = 0;
        }

        return $offer;
    }

    /** @param list<string> $words */
    private static function holds(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return $words !== [];
    }

    /**
     * One CSV record, quoted line breaks included.
     *
     * @param resource $in
     */
    private static function line($in): ?string
    {
        $line = fgets($in);

        if ($line === false) {
            return null;
        }

        while (substr_count($line, '"') % 2 === 1 && ($more = fgets($in)) !== false) {
            $line .= $more;
        }

        return rtrim($line, "\r\n");
    }

    private static function delimiter(string $head): string
    {
        $best = ',';

        foreach ([';', "\t", '|'] as $candidate) {
            if (substr_count($head, $candidate) > substr_count($head, $best)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    private static function bomless(string $line): string
    {
        return str_starts_with($line, "\u{FEFF}") ? substr($line, 3) : $line;
    }

    /** A cell for the slim list: one line, no tabs, HTML entities read. */
    private static function clean(string $cell): string
    {
        return trim((string) preg_replace('/[\t\r\n]+/', ' ', html_entity_decode($cell, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
