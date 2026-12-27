<?php

declare(strict_types=1);

namespace App;

final class Csrf
{
    /**
     * False for a form or script on another site. Browsers send Sec-Fetch-Site on HTTPS and localhost, and Origin elsewhere.
     *
     * @param array<string, mixed> $server
     */
    public static function passes(array $server): bool
    {
        if (isset($server['HTTP_SEC_FETCH_SITE'])) {
            return in_array($server['HTTP_SEC_FETCH_SITE'], ['same-origin', 'none'], true);
        }

        return !isset($server['HTTP_ORIGIN'])
            || preg_replace('#^https?://#', '', $server['HTTP_ORIGIN']) === ($server['HTTP_HOST'] ?? '');
    }
}
