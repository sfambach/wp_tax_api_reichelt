<?php declare(strict_types=1);

namespace TaxApiReichelt\Core;

/**
 * Who Reichelt is to the Awin feed building block of the modeller (`Taxmod\WordPress\Import\AwinFeedTab`): the tab key, the
 * name the register knows (the offers' column on the purchasing page) and the wp-config.php constant for the feed address.
 * Reichelt has no API and stops robots at its shop with a security check; its product feed for Awin publishers is the
 * official way (Stefan 16.12.2026).
 */
final class ReicheltShop
{
    public const SLUG     = 'reichelt';
    public const MERCHANT = 'Reichelt';
    public const CONSTANT = 'TAXREICHELT_FEED_URL';
}
