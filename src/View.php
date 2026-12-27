<?php

declare(strict_types=1);

namespace App;

final class View
{
    /**
     * Renders views/$name.php inside views/layout.php.
     *
     * @param array<string, mixed> $vars
     */
    public static function page(string $name, string $title, bool $hasKey, array $vars = []): string
    {
        $content = self::file($name, $vars);

        return self::file('layout', ['title' => $title, 'hasKey' => $hasKey, 'content' => $content]);
    }

    /** Every value in a view goes through this. */
    public static function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function money(float $amount): string
    {
        return 'Tk ' . number_format($amount, 2);
    }

    /** A saved time (UTC), as a date in Bangladesh. */
    public static function date(string $time): string
    {
        return (new \DateTimeImmutable($time))->setTimezone(new \DateTimeZone('Asia/Dhaka'))->format('j M, Y');
    }

    /** @param array<string, mixed> $vars */
    private static function file(string $name, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        $e = self::e(...);
        $money = self::money(...);
        ob_start();
        require __DIR__ . "/../views/$name.php";

        return (string) ob_get_clean();
    }
}
