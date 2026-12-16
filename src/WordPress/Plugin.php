<?php declare(strict_types=1);

namespace TaxApiReichelt\WordPress;

use Taxmod\Core\Description\InputKind;
use Taxmod\WordPress\Admin\ListPage;
use Taxmod\WordPress\Import\StoredSecret;
use Taxmod\WordPress\Import\StoredSecrets;
use TaxApiReichelt\Core\AwinFeed;
use TaxApiReichelt\Core\FeedError;

/**
 * The boundary: a settings tab with the feed address (sealed, it carries the Awin key), the state of the kept list and a
 * test search, and the search as offers «Reichelt» for the purchasing page of Taxmod Stock (filter
 * `taxmod_supplier_offers`, D-1027 E6). Reichelt has no API and stops robots at its shop; its product feed for Awin
 * publishers is the official way (Stefan 16.12.2026). The mail reader that lived here moved to Taxmod Mail Readers (D-1591).
 *
 * @see https://github.com/sfambach/wp-taxonomy-modeler/blob/main/docs/pakete/import/module-schnitt.md
 */
final class Plugin
{
    public const VERSION = '0.0.5';
    /**
     * The oldest modeller this release stands on (U3, W1-07): the gate asks it and the notice names it, so the two cannot
     * drift. A plain string — read before the modeller is loaded, it must name none of its classes (outage of 26.11.2026).
     */
    public const MIN_MODELLER = '0.2.343';
    public const TAB          = 'reichelt';

    public static function boot(): void
    {
        add_action('plugins_loaded', static function (): void {
            load_plugin_textdomain('taxapireichelt', false, dirname(plugin_basename(dirname(__DIR__, 2) . '/wp-tax-api-reichelt.php')) . '/languages');

            // D-1661: ListPage::button with `action` from 0.2.304; D-1713 limits + StoredSecrets from 0.2.343.
            if (! class_exists(\Taxmod\WordPress\Plugin::class, false) || version_compare(\Taxmod\WordPress\Plugin::VERSION, self::MIN_MODELLER, '<')) {
                add_action('admin_notices', static fn () => print '<div class="notice notice-warning"><p><strong>Taxmod Reichelt:</strong> '
                    . esc_html(sprintf(
                        /* translators: %s: the oldest Taxonomy Modeller version this module runs with */
                        __('needs the Taxonomy Modeller %s or later.', 'taxapireichelt'),
                        self::MIN_MODELLER
                    )) . '</p></div>');

                return;
            }

            add_filter('taxmod_supplier_offers', [self::class, 'offers'], 20, 2);
            // Nightly renewal of the list (Stefan 16.12.2026), so the purchasing page seldom waits for a download.
            add_action(FeedClient::NIGHTLY, static fn () => FeedClient::nightly(self::address()));
            add_action('init', static function (): void {
                if ((is_admin() || wp_doing_cron()) && ! wp_next_scheduled(FeedClient::NIGHTLY)) {
                    wp_schedule_event(FeedClient::nextNight(), 'daily', FeedClient::NIGHTLY);
                }
            });
            // One tab «Reichelt» (D-1007): Taxmod Mail Readers registers it first, with the mail reader; the feed joins it after
            // (priority 31), keeping the reader so the part «Mail» stays. Alone, the tab is this module's.
            add_filter('taxmod_config_tabs', [self::class, 'tab'], 31);
        });
    }

    /**
     * The tab «Reichelt» with the feed, joined to the one Taxmod Mail Readers may have registered: its reader and its guide stay.
     *
     * @param array<string, array<string, mixed>> $tabs
     * @return array<string, array<string, mixed>>
     */
    public static function tab(mixed $tabs): array
    {
        $tabs  = is_array($tabs) ? $tabs : [];
        $there = is_array($tabs[self::TAB] ?? null) ? $tabs[self::TAB] : [];
        $mail  = isset($there['guide']) && is_callable($there['guide']) ? $there['guide'] : null;
        $tabs[self::TAB] = [
            ...$there,
            'title'   => 'Reichelt',
            'version' => self::VERSION,
            'guide'   => static fn (): string => self::guide() . ($mail === null ? '' : (string) $mail()),
            'render'  => static fn (): string => self::render(),
            'save'    => static fn (array $post): bool|string => self::save($post),
        ];

        return $tabs;
    }

    /**
     * Reichelt's offers appended to those of other suppliers; without a feed address there are none, on a failure the
     * reason goes along under `errors` so the page can say it.
     *
     * @param array<string, mixed> $offers `list` of offers plus optional `errors` (merchant => text)
     * @return array<string, mixed>
     */
    public static function offers(mixed $offers, string $query): array
    {
        $offers = is_array($offers) ? $offers : [];

        if (self::address()->values() === null) {
            return $offers;
        }

        try {
            [$found, $failed] = self::client()->search($query);
            $offers['list']   = [...(array) ($offers['list'] ?? []), ...$found];

            if ($failed !== null) {
                $offers['errors'][AwinFeed::MERCHANT] = self::message($failed);
            }
        } catch (FeedError $e) {
            $offers['errors'][AwinFeed::MERCHANT] = self::message($e);
        }

        return $offers;
    }

    /** The address (never shown again once stored), the state of the kept list and a test search, which writes nothing. */
    private static function render(): string
    {
        $address = self::address();
        $html    = '<h3>' . esc_html__('Feed', 'taxapireichelt') . '</h3>';

        if ($address->broken()) {
            $html .= '<div class="notice notice-warning inline"><p>' . esc_html__('The stored address no longer opens — the salts in wp-config.php changed. Enter it again.', 'taxapireichelt') . '</p></div>';
        }

        $placeholder = $address->isStored() ? __('stored — leave empty to keep it', 'taxapireichelt') : 'https://productdata.awin.com/datafeed/download/apikey/…';
        $rows = $address->fromConstant() ? [] : [
            ['label' => __('Feed address', 'taxapireichelt'), 'control' => ListPage::field(InputKind::Secret, 'taxapireichelt_url', '', ['id' => 'taxapireichelt_url', 'size' => 60, 'placeholder' => $placeholder]), 'for' => 'taxapireichelt_url',
                'hint' => __('From ui.awin.com › Toolbox › Create-a-Feed: the download link of a CSV feed of the Reichelt programme. It holds your Awin key and is stored encrypted.', 'taxapireichelt')],
            ...($address->isStored() ? [['label' => __('Delete the stored address and the kept list', 'taxapireichelt'), 'control' => ListPage::field(InputKind::Flag, 'taxapireichelt_forget')]] : []),
        ];
        $html .= $address->fromConstant() ? '<p>' . esc_html__('The feed address comes from TAXREICHELT_FEED_URL in wp-config.php.', 'taxapireichelt') . '</p>' : '';
        $age   = FeedClient::age();
        $state = $age === null
            ? __('No list kept yet; it is loaded on the first search.', 'taxapireichelt')
            : sprintf(
                /* translators: 1: number of articles, 2: hours since loading */
                __('%1$s articles, loaded %2$s hours ago. It is renewed every night, or on the first search after a day.', 'taxapireichelt'),
                number_format_i18n(FeedClient::count()),
                number_format_i18n($age / HOUR_IN_SECONDS, 1)
            );
        $failed = FeedClient::failed();

        if ($failed !== null) {
            $state .= ' ' . sprintf(
                /* translators: 1: date and time, 2: the reason */
                __('The nightly renewal of %1$s failed: %2$s', 'taxapireichelt'),
                wp_date(get_option('date_format') . ' ' . get_option('time_format'), $failed['at']),
                self::message(FeedError::kept($failed['reason'], $failed['detail']))
            );
        }

        // One settings block for every supplier module (D-1521, design night check 16.12.): name, field, explanation beside it.
        $rows[] = ['label' => __('Kept list', 'taxapireichelt'), 'control' => '<label>' . ListPage::field(InputKind::Flag, 'taxapireichelt_load') . ' ' . esc_html__('Load the feed again when saving', 'taxapireichelt') . '</label>', 'hint' => $state];
        $html .= ListPage::settings($rows);

        $query = isset($_GET['taxapireichelt_test']) ? sanitize_text_field(wp_unslash((string) $_GET['taxapireichelt_test'])) : '';
        $html .= '<h3>' . esc_html__('Test search', 'taxapireichelt') . '</h3><p>' . ListPage::field(InputKind::Line, '', $query === '' ? 'BC547C' : $query, ['id' => 'taxapireichelt_test', 'placeholder' => 'BC547C']) . ' '
            . ListPage::button(__('Search', 'taxapireichelt'), action: 'taxapireichelt-test') . '</p>'
            . '<p class="description">' . esc_html(sprintf(
                /* translators: %d: downloads per day */
                __('A search reads the kept list only; the feed is downloaded at most %d times a day.', 'taxapireichelt'),
                FeedClient::PER_DAY
            )) . '</p>';
        // D-1661: the button's act is the page again with the part number (assets/test-search.js), not the settings form.
        wp_enqueue_script('taxapireichelt-test-search', plugins_url('assets/test-search.js', dirname(__DIR__, 2) . '/wp-tax-api-reichelt.php'), [], self::VERSION, true);

        if ($query === '' || $address->values() === null) {
            return $html;
        }

        try {
            [$offers, $failed] = self::client()->search($query);
        } catch (FeedError $e) {
            return $html . '<div class="notice notice-error inline"><p>' . esc_html(self::message($e)) . '</p></div>';
        }

        if ($failed !== null) {
            $html .= '<div class="notice notice-warning inline"><p>' . esc_html(self::message($failed)) . '</p></div>';
        }

        $rows = [];

        foreach ($offers as $offer) {
            $rows[] = [$offer['url'] === '' ? esc_html($offer['number']) : \Taxmod\WordPress\Admin\Link::to($offer['url'], $offer['number']),
                esc_html(trim($offer['maker'] . ' ' . $offer['maker_number'])), esc_html($offer['description']),
                esc_html(isset($offer['stock']) ? (string) $offer['stock'] : '—'), esc_html($offer['breaks'][0][1] . ' ' . $offer['currency'])];
        }

        return $html . \Taxmod\WordPress\Admin\Table::plain([[__('Order no.', 'taxapireichelt')], [__('Maker', 'taxapireichelt')], [__('Description', 'taxapireichelt')],
            [__('In stock', 'taxapireichelt')], [__('Price', 'taxapireichelt')]], $rows, __('Nothing found.', 'taxapireichelt'));
    }

    /**
     * The modeller has checked capability and nonce (D-945); the address is sanitized here. A string answers why nothing was saved
     * (shown by the modeller with the «Not saved:» notice; an older modeller still shows «Saved.»).
     *
     * @param array<string, mixed> $post already unslashed
     */
    private static function save(array $post): bool|string
    {
        $address = self::address();

        if (! $address->fromConstant()) {
            if (! empty($post['taxapireichelt_forget'])) {
                $address->forget();
                FeedClient::forget();

                return true;
            }

            $url = is_string($post['taxapireichelt_url'] ?? null) ? trim(esc_url_raw($post['taxapireichelt_url'])) : '';

            $refused = self::refusal($url);

            if ($refused !== null) {
                return $refused;
            }

            $address->save([$url]);
        }

        if (! empty($post['taxapireichelt_load']) && $address->values() !== null) {
            try {
                self::client()->load();
            } catch (FeedError $e) {
                return self::message($e);
            }
        }

        return $address->values() !== null;
    }

    /**
     * Earth e2e 16.12.: a typed address on the wrong host was dropped under «Saved.» — why it is not taken, or null when it is (an
     * empty field keeps the stored address). The modeller shows the reason instead of «Saved.».
     */
    public static function refusal(string $url): ?string
    {
        return $url === '' || AwinFeed::isFeedUrl($url)
            ? null
            : __('The address is not an Awin feed download (https://productdata.awin.com/datafeed/…); the stored one is kept.', 'taxapireichelt');
    }

    private static function client(): FeedClient
    {
        return new FeedClient(self::address());
    }

    private static function message(FeedError $e): string
    {
        return match ($e->reason) {
            'no_url'      => __('No Reichelt feed address stored.', 'taxapireichelt'),
            'bad_url'     => __('The stored address is not an Awin feed download (https://productdata.awin.com/datafeed/…).', 'taxapireichelt'),
            'empty_query' => __('Nothing to search for.', 'taxapireichelt'),
            'busy'        => __('Too many calls just now; Awin is left alone for a minute.', 'taxapireichelt'),
            /* translators: %s: the downloads allowed per day */
            'day_used'    => sprintf(__('The %s feed downloads of today are used up; the kept list still answers.', 'taxapireichelt'), $e->detail),
            /* translators: %s: what Awin answered */
            'refused'     => sprintf(__('Awin gave no usable feed: %s', 'taxapireichelt'), $e->detail),
            /* translators: %s: the transport error */
            default       => sprintf(__('Awin not reachable: %s', 'taxapireichelt'), $e->detail),
        };
    }

    /** The box «How to connect» beside the tab (D-963). */
    public static function guide(): string
    {
        return '<ol><li>' . esc_html__('Sign up as a publisher at awin.com with this website and join the programme «reichelt elektronik DE».', 'taxapireichelt') . '</li><li>'
            . esc_html__('Once accepted: Toolbox › Create-a-Feed, pick Reichelt, format CSV, and copy the download link.', 'taxapireichelt') . '</li><li>'
            . esc_html__('Enter it under «Feed», tick «Load the feed again when saving», save, and try the test search.', 'taxapireichelt') . '</li></ol><p>'
            . esc_html__('The purchasing page of Taxmod Stock then shows Reichelt\'s price per position in the Reichelt column. The feed is read into a list on this site and renewed at most once a day; a search never asks Reichelt.', 'taxapireichelt') . '</p>';
    }

    /** The feed address — it carries the Awin key — sealed in the modeller's vault (D-951), a constant in wp-config.php first (D-944). */
    public static function address(): StoredSecrets
    {
        return new StoredSecrets(new StoredSecret('taxmod_reichelt_feed_url', 'reichelt', 'TAXREICHELT_FEED_URL'));
    }
}
