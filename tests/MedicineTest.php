<?php

declare(strict_types=1);

namespace App\Tests;

use App\Medicine;
use Oushodh\Model\Medicine as Answer;
use PHPUnit\Framework\TestCase;

final class MedicineTest extends TestCase
{
    /** @param array<string, mixed> $over */
    private static function medicine(array $over): Medicine
    {
        return new Medicine(new Answer(Fixtures::medicine($over)));
    }

    public function testANullIsLeftOut(): void
    {
        $facts = self::medicine(['strength' => null, 'manufacturer' => null, 'unit' => null])->facts();

        $this->assertSame(['Generic name', 'Dosage form', 'Record changed'], array_keys($facts));
        $this->assertSame([], self::medicine([])->prices());
    }

    public function testEveryPriceKeepsItsSource(): void
    {
        $prices = self::medicine(['prices' => ['currency' => 'BDT', 'unit' => ['amount' => 1.2, 'source' => 'dgda'],
            'sizes' => [['size' => '15 gm tube', 'amount' => 30, 'source' => 'other']],
            'strip' => ['amount' => 12, 'units' => 10, 'source' => 'dgda'], 'packs' => [['label' => 'Box', 'amount' => 120, 'units' => null, 'source' => 'other']]]])->prices();

        $this->assertSame(['One unit', 'One unit, 15 gm tube', 'Strip of 10', 'Box'], array_column($prices, 'label'));
        $this->assertSame(['DGDA price list', 'another source', 'DGDA price list', 'another source'], array_column($prices, 'source'));
    }

    public function testDatesAreInBangladeshTime(): void
    {
        $this->assertSame('24 Dec, 2026', self::medicine(['last_updated' => '2026-12-23T19:39:19Z'])->facts()['Record changed']);
    }

    public function testOnlyAPlainFileNameIsAPicture(): void
    {
        $this->assertSame('abc.jpg', self::medicine(['product_image' => 'https://api.oushodh.dev/v1/images/abc.jpg'])->picture());
        $this->assertNull(self::medicine([])->picture());
        foreach (['..', '.env', '../meta', 'a b.jpg', "a.jpg\n", ''] as $name) {
            $this->assertFalse(Medicine::isPictureName($name));
        }
    }
}
