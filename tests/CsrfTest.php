<?php

declare(strict_types=1);

namespace App\Tests;

use App\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    public function testOnlyAnotherSiteIsRefused(): void
    {
        $this->assertTrue(Csrf::passes(['HTTP_SEC_FETCH_SITE' => 'same-origin']));
        $this->assertFalse(Csrf::passes(['HTTP_SEC_FETCH_SITE' => 'cross-site']));
        $this->assertTrue(Csrf::passes(['HTTP_ORIGIN' => 'http://shop.test:8080', 'HTTP_HOST' => 'shop.test:8080']));
        $this->assertFalse(Csrf::passes(['HTTP_ORIGIN' => 'http://evil.test', 'HTTP_HOST' => 'shop.test:8080']));
        $this->assertTrue(Csrf::passes([])); // curl
    }
}
