<?php

namespace App\Support;

use Illuminate\Support\Str;
use Normalizer;

final class Slug
{
    /**
     * Build a URL slug from a name.
     *
     * The language argument is null so Persian letters stay in the slug.
     * Laravel's default ASCII transliteration turns a name such as "عطر" into an unreadable string.
     */
    public static function fromName(string $name): string
    {
        return self::normalize(Str::slug(trim($name), '-', null));
    }

    /**
     * Keep a slug the user typed. Replace it only when it is empty or still matches the previous name.
     */
    public static function synchronize(?string $currentSlug, ?string $previousName, ?string $nextName): string
    {
        $current = self::normalize($currentSlug);
        $generatedFromPrevious = self::fromName((string) $previousName);

        if ($current !== '' && $current !== $generatedFromPrevious) {
            return $current;
        }

        return self::fromName((string) $nextName);
    }

    /**
     * Use the typed slug when it contains something. Otherwise build one from the name.
     */
    public static function prepare(?string $slug, ?string $name): string
    {
        $normalized = self::normalize($slug);

        if ($normalized !== '') {
            return $normalized;
        }

        return self::fromName((string) $name);
    }

    /**
     * Match MySQL utf8mb4_unicode_ci comparison: trim, compose Unicode, and ignore case.
     */
    public static function normalize(?string $slug): string
    {
        $slug = trim((string) $slug);

        if ($slug === '') {
            return '';
        }

        if (class_exists(Normalizer::class)) {
            $composed = Normalizer::normalize($slug, Normalizer::FORM_C);

            if (is_string($composed) && $composed !== '') {
                $slug = $composed;
            }
        }

        return mb_strtolower($slug, 'UTF-8');
    }
}
