<?php declare(strict_types=1);

/**
 * The upgrade from 0.0.5: the module's own list (wp-content/taxmod-reichelt/) and its options are removed once
 * (Earth-e2e 16.12.); a second call finds nothing and does nothing.
 */

define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/reichelt-old-' . getmypid());

$options = ['taxmod_reichelt_feed' => ['at' => 1, 'count' => 3], 'taxmod_reichelt_feed_failed' => ['at' => 1], 'taxmod_calls_reichelt-awin' => [], 'taxmod_awin_reichelt' => ['at' => 2]];
function delete_option(string $name): bool { global $options; unset($options[$name]); return true; }

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$dir = WP_CONTENT_DIR . '/taxmod-reichelt';
mkdir($dir, 0777, true);
foreach (['feed.tsv', '.htaccess', 'index.php'] as $file) {
    file_put_contents($dir . '/' . $file, 'x');
}

TaxApiReichelt\WordPress\Plugin::forgetOldList();
$ok = ! is_dir($dir) && array_keys($options) === ['taxmod_awin_reichelt'];
TaxApiReichelt\WordPress\Plugin::forgetOldList();
@rmdir(WP_CONTENT_DIR);

echo ($ok ? '  OK   ' : '  FAIL ') . "the old list, its state, failure and counter are gone; the new state stays\n";
echo $ok ? "old-list-check: green\n" : "old-list-check: 1 red\n";
exit($ok ? 0 : 1);
