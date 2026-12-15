<?php

namespace MagicProSrc\Routing;

use Illuminate\Http\Request;
use MagicProSrc\Config\MagicGlobals;

/**
 * Languages of the site: the settings MULTILANG and SITE_LANGUAGES.
 *
 * The language is the first segment of the address: `/en/art` is the article
 * `art` with the language `en`. The article is one for all languages and
 * decides itself what to show — the engine only hands over the code.
 *
 * Not the language of the admin panel: that one is LANGUAGE and MagicLang.
 */
class SiteLang
{
    /** The attribute of the request the router puts the language into. */
    public const ATTRIBUTE = 'lang';

    /** The site has more than one language. */
    public static function enabled(): bool
    {
        return (bool) (MagicGlobals::$INI['MULTILANG'] ?? false) && self::languages() !== [];
    }

    /**
     * Codes from SITE_LANGUAGES, lowercase, without repeats and without
     * anything but latin letters, digits and a hyphen.
     */
    public static function languages(): array
    {
        $list = [];

        foreach ((array) (MagicGlobals::$INI['SITE_LANGUAGES'] ?? []) as $code) {
            $code = strtolower(trim(is_string($code) ? $code : ''));

            if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code) && ! in_array($code, $list, true)) {
                $list[] = $code;
            }
        }

        return $list;
    }

    /** The main language — the first in the list; empty when there is no list. */
    public static function main(): string
    {
        return self::languages()[0] ?? '';
    }

    public static function isLanguage(mixed $code): bool
    {
        return is_string($code) && in_array(strtolower($code), self::languages(), true);
    }

    /** A code from outside (a form, a token): a language of the list, otherwise the main one. */
    public static function pick(mixed $code): string
    {
        return self::isLanguage($code) ? strtolower($code) : self::main();
    }

    /** The language of the current address; empty when the address has none. */
    public static function current(): string
    {
        $lang = app()->bound('request') ? request()->attributes->get(self::ATTRIBUTE, '') : '';

        return is_string($lang) ? $lang : '';
    }

    /** The best language of the list by Accept-Language; the main one if none fits. */
    public static function fromBrowser(Request $request): string
    {
        // Symfony gives `en-gb` back as `en_GB`
        return self::pick(str_replace('_', '-', (string) $request->getPreferredLanguage(self::languages())));
    }

    /**
     * An address of this site with the prefix of a language.
     *
     * `$lang` empty — the current language, and without it the main one. A
     * prefix already in the address is replaced: `url('/en/art', 'ru')` is
     * `/ru/art`. Left as they are: another host, a file (`/robots.txt`) and
     * every address while the site has one language.
     */
    public static function url(string $path, string $lang = ''): string
    {
        if (! self::enabled() || preg_match('~^([a-z][a-z0-9+.-]*:|//)~i', $path)) {
            return $path;
        }

        $lang = $lang !== '' ? self::pick($lang) : (self::current() ?: self::main());

        // the query and the anchor stay as they are
        $tail = '';
        $cut = strcspn($path, '?#');

        if ($cut < strlen($path)) {
            $tail = substr($path, $cut);
            $path = substr($path, 0, $cut);
        }

        $segments = self::stripLanguage(array_values(array_filter(explode('/', $path), 'strlen')));

        if ($segments !== [] && str_contains($segments[0], '.')) {
            return '/' . implode('/', $segments) . $tail;
        }

        return '/' . implode('/', array_merge([$lang], $segments)) . $tail;
    }

    /**
     * Links for `<head>` of the current page: canonical on its own language,
     * `hreflang` on every language and `x-default` on the address without a
     * prefix, which sends the visitor to the language of the browser.
     * Empty while the site has one language.
     */
    public static function head(): string
    {
        if (! self::enabled()) {
            return '';
        }

        $segments = self::stripLanguage(request()->segments());
        $base = '/' . implode('/', $segments);
        $current = self::current() ?: self::main();

        $lines = ['<link rel="canonical" href="' . e(url(self::url($base, $current))) . '">'];

        foreach (self::languages() as $lang) {
            $lines[] = '<link rel="alternate" hreflang="' . e($lang) . '" href="' . e(url(self::url($base, $lang))) . '">';
        }

        $lines[] = '<link rel="alternate" hreflang="x-default" href="' . e(url($base)) . '">';

        return implode("\n", $lines);
    }

    /** The segments without a language in front. */
    private static function stripLanguage(array $segments): array
    {
        if ($segments !== [] && self::isLanguage($segments[0])) {
            array_shift($segments);
        }

        return array_values($segments);
    }
}
