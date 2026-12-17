<?php

namespace App\Analytics\Tracking;

/**
 * Browser, operating system and device category from the User-Agent header.
 * Only these coarse labels are kept; the header itself is never stored.
 */
class UserAgent
{
    private const BOT = '/bot\b|bot\/|crawl|spider|slurp|archiver|facebookexternalhit|embedly|link ?preview|preview\b|'
        .'headless|phantomjs|puppeteer|playwright|selenium|webdriver|lighthouse|pagespeed|gtmetrix|pingdom|uptime|'
        .'statuscake|curl\/|wget\/|python|java\/|go-http|okhttp|axios|node-fetch|httpclient|libwww|scrapy|'
        .'semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot|perplexity|ccbot|applebot|yandex(bot|images)/i';

    public function __construct(
        public readonly string $browser,
        public readonly string $os,
        public readonly string $device,
    ) {}

    public static function isBot(?string $ua): bool
    {
        $ua = trim((string) $ua);

        return strlen($ua) < 20 || (bool) preg_match(self::BOT, $ua);
    }

    /** @param  bool  $touch  the browser reports a touch screen (tells an iPad from a Mac) */
    public static function parse(?string $ua, bool $touch = false): self
    {
        $ua = (string) $ua;

        $browser = match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'EdgA/') || str_contains($ua, 'EdgiOS/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'UCBrowser') => 'UC Browser',
            str_contains($ua, 'YaBrowser') => 'Yandex Browser',
            str_contains($ua, 'FBAN') || str_contains($ua, 'FBAV') => 'Facebook app',
            str_contains($ua, 'Instagram') => 'Instagram app',
            str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'FxiOS/') || str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'Chromium/') => 'Chrome',
            str_contains($ua, 'Safari/') && str_contains($ua, 'Version/') => 'Safari',
            str_contains($ua, 'MSIE') || str_contains($ua, 'Trident/') => 'Internet Explorer',
            default => 'Other',
        };

        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPod') => 'iOS',
            str_contains($ua, 'iPad') => 'iPadOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Other',
        };

        // iPads since iPadOS 13 say "Macintosh"; only the touch screen gives them away.
        if ($os === 'macOS' && $touch) {
            $os = 'iPadOS';
        }

        $device = match (true) {
            $os === 'iPadOS' || (bool) preg_match('/Tablet|Kindle|Silk\//i', $ua)
                || ($os === 'Android' && ! str_contains($ua, 'Mobile')) => 'tablet',
            $os === 'iOS' || $os === 'Android' || str_contains($ua, 'Mobi') => 'mobile',
            default => 'desktop',
        };

        return new self($browser, $os, $device);
    }
}
