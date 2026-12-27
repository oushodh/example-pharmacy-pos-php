<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;
use Oushodh\Model\Medicine as Answer;

/** One API answer, ready for a page. A null in the answer is left out. */
final readonly class Medicine
{
    public string $uuid;

    public string $name;

    public function __construct(private Answer $answer)
    {
        $this->uuid = $answer->uuid;
        $this->name = $answer->productName;
    }

    /** @return array{uuid: string, product_name: string, generic_name: ?string, manufacturer: ?string} */
    public function row(): array
    {
        return [
            'uuid' => $this->uuid,
            'product_name' => $this->name,
            'generic_name' => $this->answer->genericName,
            'manufacturer' => $this->answer->manufacturer?->name,
        ];
    }

    /** @return array<string, string> */
    public function facts(): array
    {
        $a = $this->answer;

        return array_filter([
            'Generic name' => $a->genericName,
            'Strength' => $a->strength,
            'Dosage form' => $a->dosageForm,
            'Manufacturer' => $a->manufacturer?->name,
            'Pack' => implode(', ', array_filter([$a->size, $a->unit])),
            'DGDA registration' => implode(', ', $a->raw['dar_numbers'] ?? []),
            'Record changed' => (new DateTimeImmutable($a->lastUpdated))->setTimezone(new DateTimeZone('Asia/Dhaka'))->format('j M, Y'),
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    /** @return list<array{label: string, amount: float, source: string}> */
    public function prices(): array
    {
        $prices = $this->answer->prices;
        $rows = [];

        if ($prices->unit) {
            $rows[] = self::price('One unit', $prices->unit->amount, $prices->unit->source);
        }
        foreach ($prices->sizes as $size) {
            $rows[] = self::price($size->size === null ? 'One unit' : "One unit, $size->size", $size->amount, $size->source);
        }
        if ($prices->strip) {
            $rows[] = self::price($prices->strip->units === null ? 'One strip' : "Strip of {$prices->strip->units}", $prices->strip->amount, $prices->strip->source);
        }
        foreach ($prices->packs as $pack) {
            $rows[] = self::price($pack->label, $pack->amount, $pack->source);
        }

        return $rows;
    }

    /** The file name of the main picture, for this app's own /images route. */
    public function picture(): ?string
    {
        $file = basename((string) parse_url($this->answer->productImage ?? '', PHP_URL_PATH));

        return self::isPictureName($file) ? $file : null;
    }

    /** A name that starts with a dot is refused too: ".." would leave the picture folder. */
    public static function isPictureName(string $file): bool
    {
        return preg_match('/^(?!\.)[A-Za-z0-9._-]+$/D', $file) === 1;
    }

    /** @return array{label: string, amount: float, source: string} */
    private static function price(string $label, float $amount, string $source): array
    {
        return ['label' => $label, 'amount' => $amount, 'source' => $source === 'dgda' ? 'DGDA price list' : 'another source'];
    }
}
