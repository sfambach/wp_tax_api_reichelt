<?php declare(strict_types=1);

/**
 * The feed client without WordPress: a stubbed option store, a fake transport that answers with the fixture (gzip), the
 * address from the constant. Checks that a first search loads the feed once, a second one reads the kept list only, a
 * failed renewal keeps the old list answering, and that no other address than Awin's is asked.
 */

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/reichelt-check-' . getmypid());
define('TAXREICHELT_FEED_URL', 'https://productdata.awin.com/datafeed/download/apikey/x/fid/1/format/csv/compression/gzip/');

$options = [];
function get_option(string $name, mixed $default = false): mixed { global $options; return $options[$name] ?? $default; }
function update_option(string $name, mixed $value, mixed $autoload = null): bool { global $options; $options[$name] = $value; return true; }
function delete_option(string $name): bool { global $options; unset($options[$name]); return true; }
function wp_mkdir_p(string $dir): bool { return is_dir($dir) || mkdir($dir, 0777, true); }
function esc_html__(string $text, string $domain = 'default'): string { return $text; }
function __(string $text, string $domain = 'default'): string { return $text; }
function register_deactivation_hook(string $file, callable $callback): void {}
function wp_salt(string $scheme = 'auth'): string { return 'salt'; }

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

use Taxmod\Core\Http\HttpRequest;
use Taxmod\Core\Http\HttpResponse;
use Taxmod\Core\Http\HttpTransport;
use TaxApiReichelt\Core\FeedError;
use TaxApiReichelt\WordPress\FeedClient;
use TaxApiReichelt\WordPress\Plugin;

final class FakeAwin implements HttpTransport
{
    public array $asked = [];
    public bool $fail = false;

    public function send(HttpRequest $request): HttpResponse
    {
        $this->asked[] = $request->url;

        return $this->fail ? new HttpResponse(500, 'oops', '') : new HttpResponse(200, (string) gzencode((string) file_get_contents(dirname(__DIR__, 2) . '/tests/Core/fixtures/feed.csv')), '');
    }
}

$failed = 0;
$check = static function (string $what, bool $ok) use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? '  OK   ' : '  FAIL ') . $what . "\n";
};

$awin = new FakeAwin();
$client = new FeedClient(Plugin::address(), $awin);
[$offers, $why] = $client->search('BC547C');
$check('first search loads the feed once and finds BC 547C', count($awin->asked) === 1 && ($offers[0]['number'] ?? '') === 'BC 547C' && $why === null);
$check('only Awin was asked', $awin->asked === [TAXREICHELT_FEED_URL]);
$check('the kept list counts 3 articles', FeedClient::count() === 3 && FeedClient::age() !== null);
$check('the list folder is closed to the web', is_file(WP_CONTENT_DIR . '/taxmod-reichelt/.htaccess'));
$client->search('LM317T');
$check('a second search reads the kept list only', count($awin->asked) === 1);

$options[FeedClient::STATE]['at'] = time() - 2 * DAY_IN_SECONDS;
$awin->fail = true;
[$offers, $why] = $client->search('1N4148');
$check('a failed renewal keeps the old list answering and says why', ($offers[0]['number'] ?? '') === '1N 4148' && $why instanceof FeedError && $why->reason === 'refused');

// The nightly renewal: nothing while the list is fresh; a failure is kept, not thrown; a success clears it.
$awin->fail = false;
$options[FeedClient::STATE]['at'] = time();
$asked = count($awin->asked);
FeedClient::nightly(Plugin::address(), $awin);
$check('nightly leaves a fresh list alone', count($awin->asked) === $asked);
$options[FeedClient::STATE]['at'] = time() - 2 * DAY_IN_SECONDS;
$awin->fail = true;
FeedClient::nightly(Plugin::address(), $awin);
$check('a failed night is kept for the settings', (FeedClient::failed()['reason'] ?? '') === 'refused' && count($awin->asked) === $asked + 1);
$awin->fail = false;
FeedClient::nightly(Plugin::address(), $awin);
$check('a good night renews the list and clears the failure', FeedClient::failed() === null && FeedClient::age() !== null && FeedClient::age() < 60);

FeedClient::forget();
$awin->fail = true;
try {
    $client->search('BC547C');
    $check('without a list a failed load is an error', false);
} catch (FeedError $e) {
    $check('without a list a failed load is an error', $e->reason === 'refused');
}

// Taxmod Mail Readers registers the tab «reichelt» first (Earth-e2e 16.12.: the feed field was missing); the feed joins it.
$reader = new stdClass();
$tabs = Plugin::tab(['reichelt' => ['title' => 'Reichelt', 'version' => '9.9', 'reader' => $reader, 'guide' => static fn (): string => '<p>MAIL</p>', 'render' => static fn (): string => '', 'save' => static fn (): null => null]]);
$check('the tab of Mail Readers keeps its reader and gets the feed', ($tabs['reichelt']['reader'] ?? null) === $reader && $tabs['reichelt']['version'] === Plugin::VERSION
    && str_contains(($tabs['reichelt']['guide'])(), 'awin.com') && str_contains(($tabs['reichelt']['guide'])(), 'MAIL'));
$alone = Plugin::tab([]);
$check('alone the tab is the module\'s', isset($alone['reichelt']['render']) && ! isset($alone['reichelt']['reader']));

// Earth e2e 16.12.: a typed address on the wrong host is refused with its reason (the modeller shows it instead of «Saved.»);
// Awin's own address and an empty field (keep the stored one) are taken.
$check('a wrong host gives the reason, Awin\'s address and an empty field none',
    str_contains((string) Plugin::refusal('https://example.org/datafeed/x.csv'), 'not an Awin feed download')
    && Plugin::refusal(TAXREICHELT_FEED_URL) === null && Plugin::refusal('') === null);

array_map('unlink', array_filter(glob(WP_CONTENT_DIR . '/taxmod-reichelt/{,.}*', GLOB_BRACE) ?: [], 'is_file'));
@rmdir(WP_CONTENT_DIR . '/taxmod-reichelt');
@rmdir(WP_CONTENT_DIR);

echo $failed === 0 ? "feed-client-check: green\n" : "feed-client-check: {$failed} red\n";
exit($failed === 0 ? 0 : 1);
