<?php declare(strict_types=1);

namespace TaxApiReichelt\WordPress;

use TaxApiReichelt\Core\ReicheltShop;

/**
 * The boundary: Reichelt's prices from its Awin product feed for the purchasing page of Taxmod Stock, through the modeller's
 * building block `AwinFeedTab` (offers, settings tab «Reichelt» with the feed address, kept list and test search). The tab
 * joins the mail part of Taxmod Mail Readers (D-1007); the mail reader that lived here moved there (D-1591).
 *
 * @see https://github.com/sfambach/wp-taxonomy-modeler/blob/main/docs/pakete/import/module-schnitt.md
 */
final class Plugin
{
    public const VERSION = '0.0.6';
    /**
     * The oldest modeller this release stands on (U3, W1-07): the gate asks it and the notice names it, so the two cannot
     * drift. A plain string — read before the modeller is loaded, it must name none of its classes (outage of 26.11.2026).
     * The modeller release with the Awin feed building block (with its nightly renewal, D-1780).
     */
    public const MIN_MODELLER = '0.2.406';

    public static function boot(): void
    {
        add_action('plugins_loaded', static function (): void {
            load_plugin_textdomain('taxapireichelt', false, dirname(plugin_basename(dirname(__DIR__, 2) . '/wp-tax-api-reichelt.php')) . '/languages');

            if (! class_exists(\Taxmod\WordPress\Plugin::class, false) || version_compare(\Taxmod\WordPress\Plugin::VERSION, self::MIN_MODELLER, '<')) {
                add_action('admin_notices', static fn () => print '<div class="notice notice-warning"><p><strong>Taxmod Reichelt:</strong> '
                    . esc_html(sprintf(
                        /* translators: %s: the oldest Taxonomy Modeller version this module runs with */
                        __('needs the Taxonomy Modeller %s or later.', 'taxapireichelt'),
                        self::MIN_MODELLER
                    )) . '</p></div>');

                return;
            }

            // The nightly renewal of 0.0.4/0.0.5 runs in the modeller's building block now (taxmod_awin_nightly_reichelt).
            if (wp_next_scheduled('taxmod_reichelt_feed_nightly')) {
                wp_clear_scheduled_hook('taxmod_reichelt_feed_nightly');
            }

            add_action('admin_init', [self::class, 'forgetOldList']);

            (new \Taxmod\WordPress\Import\AwinFeedTab(ReicheltShop::SLUG, ReicheltShop::MERCHANT, ReicheltShop::CONSTANT, self::VERSION, self::guide(...)))->register();
        });
    }

    /**
     * Up to 0.0.5 the module kept its own list (wp-content/taxmod-reichelt/) and state; since 0.0.6 the modeller's building
     * block keeps it in wp-content/taxmod-awin/. The old one is removed once (Earth-e2e 16.12.): the folder, its state, its
     * nightly failure and its call counter. The next search or night loads the feed anew. Only a stat while nothing is left.
     */
    public static function forgetOldList(): void
    {
        $dir = WP_CONTENT_DIR . '/taxmod-reichelt';

        if (! is_dir($dir)) {
            return;
        }

        foreach (['feed.tsv', 'feed.tsv.next', 'feed.tsv.download', '.htaccess', 'index.php'] as $file) {
            if (is_file($dir . '/' . $file)) {
                unlink($dir . '/' . $file);
            }
        }

        @rmdir($dir);

        foreach (['taxmod_reichelt_feed', 'taxmod_reichelt_feed_failed', 'taxmod_calls_reichelt-awin'] as $option) {
            delete_option($option);
        }
    }

    /** The box «How to connect» beside the tab (D-963). */
    public static function guide(): string
    {
        return '<ol><li>' . esc_html__('Sign up as a publisher at awin.com with this website and join the programme «reichelt elektronik DE».', 'taxapireichelt') . '</li><li>'
            . esc_html__('Once accepted: Toolbox › Create-a-Feed, pick Reichelt, format CSV, and copy the download link.', 'taxapireichelt') . '</li><li>'
            . esc_html__('Enter it under «Feed», tick «Load the feed again when saving», save, and try the test search.', 'taxapireichelt') . '</li></ol><p>'
            . esc_html__('The purchasing page of Taxmod Stock then shows Reichelt\'s price per position in the Reichelt column. The feed is read into a list on this site and renewed at most once a day; a search never asks Reichelt.', 'taxapireichelt') . '</p>';
    }
}
