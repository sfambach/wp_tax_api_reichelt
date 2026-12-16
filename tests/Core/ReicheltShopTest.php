<?php declare(strict_types=1);

namespace TaxApiReichelt\Tests\Core;

use PHPUnit\Framework\TestCase;
use TaxApiReichelt\Core\ReicheltShop;
use Taxmod\Core\Import\AwinFeed;

/** The modeller's feed reader with a Reichelt-shaped feed (synthetic): «BC 547C» is found as BC547C, under Reichelt's name. */
final class ReicheltShopTest extends TestCase
{
    public function testReicheltsSpacedNumberAndTheMakersFindTheArticleUnderReicheltsName(): void
    {
        $in  = fopen(__DIR__ . '/fixtures/feed.csv', 'rb');
        $out = fopen('php://memory', 'w+b');
        self::assertNotFalse($in);
        self::assertNotFalse($out);
        self::assertSame(3, AwinFeed::slim($in, $out));

        foreach (['BC 547C', 'BC547C', '4016138015117'] as $query) {
            rewind($out);
            $offer = AwinFeed::search($out, $query, ReicheltShop::MERCHANT)[0];
            self::assertSame(['Reichelt', 'BC 547C', 'DIOTEC', 12500, [[1, 0.05]]], [$offer['merchant'], $offer['number'], $offer['maker'], $offer['stock'], $offer['breaks']], $query);
        }
    }

    public function testTheTabKeyIsTheOneMailReadersUsesForReichelt(): void
    {
        self::assertSame('reichelt', ReicheltShop::SLUG);
    }
}
