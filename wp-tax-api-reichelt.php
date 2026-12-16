<?php declare(strict_types=1);

/**
 * Plugin Name:       Taxmod Reichelt
 * Description:       Reichelt for the Taxonomy Modeller: prices from Reichelt's product feed (Awin) for the purchasing page.
 * Version:           0.0.7
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Author:            Stefan Fambach (SteFam), Claude (Anthropic AI)
 * Author URI:        https://www.fambach.net
 * License:           PolyForm Noncommercial 1.0.0
 * License URI:       https://polyformproject.org/licenses/noncommercial/1.0.0/
 * Text Domain:       taxapireichelt
 * GitHub Plugin URI: sfambach/wp_tax_api_reichelt
 * Primary Branch:    main
 *
 * @see https://github.com/sfambach/wp-taxonomy-modeler/blob/main/docs/pakete/import/module-schnitt.md
 */

if (! defined('ABSPATH')) {
    exit;
}

// The nightly renewal stops with the module (hook names written out: nothing of the module or the modeller is loaded
// here). taxmod_awin_nightly_reichelt is the modeller's AwinFeedTab::nightlyHook('reichelt'); the other one is 0.0.4's.
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('taxmod_awin_nightly_reichelt');
    wp_clear_scheduled_hook('taxmod_reichelt_feed_nightly');
});

$taxapireicheltAutoloader = __DIR__ . '/vendor/autoload.php';

if (! is_readable($taxapireicheltAutoloader)) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p><strong>Taxmod Reichelt:</strong> '
            . esc_html__('run "composer install" in the plugin folder — the autoloader is missing.', 'taxapireichelt')
            . '</p></div>';
    });

    return;
}

require_once $taxapireicheltAutoloader;

TaxApiReichelt\WordPress\Plugin::boot();
