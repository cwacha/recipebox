<?php

declare(strict_types=1);

namespace App\Http;

/** Only paths inside this application are accepted as the place to go after signing in. */
final class SafePath
{
    public static function next(string $next): string
    {
        $valid = preg_match('#^/(?![/\\\\])[^\s]*$#', $next) === 1
            && !str_starts_with($next, '/login')
            && !str_starts_with($next, '/logout');

        return $valid ? $next : '/';
    }
}
