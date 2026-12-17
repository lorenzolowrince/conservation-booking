<?php

namespace App\Analytics\Tracking;

/**
 * Where a visit came from: direct, organic (search), paid, social, referral
 * or email. UTM tags and ad click IDs win over the referring site.
 */
class SourceClassifier
{
    private const SEARCH = '/(^|\.)(google\.[a-z.]+|bing\.com|yahoo\.[a-z.]+|duckduckgo\.com|baidu\.com|yandex\.[a-z.]+|'
        .'ecosia\.org|naver\.com|search\.brave\.com|startpage\.com|qwant\.com|sogou\.com|seznam\.cz|so\.com|yep\.com)$/';

    private const SOCIAL = '/(^|\.)(facebook\.com|fb\.com|fb\.me|instagram\.com|t\.co|twitter\.com|x\.com|linkedin\.com|lnkd\.in|'
        .'youtube\.com|youtu\.be|tiktok\.com|pinterest\.[a-z.]+|reddit\.com|whatsapp\.com|wa\.me|telegram\.org|t\.me|'
        .'threads\.net|xiaohongshu\.com|weibo\.com|wechat\.com|line\.me|snapchat\.com|tumblr\.com|vk\.com|quora\.com)$/';

    private const SOCIAL_NAMES = '/^(facebook|fb|instagram|ig|twitter|x|linkedin|youtube|tiktok|pinterest|reddit|whatsapp|telegram|threads|xiaohongshu|weibo|wechat|line)$/';

    private const SEARCH_NAMES = '/^(google|bing|yahoo|duckduckgo|baidu|yandex|ecosia|naver)$/';

    /**
     * @param  ?string  $referrerHost  null when there is none, or it is the website itself
     * @param  array<string, string>  $query  the landing URL's query parameters
     * @return array{0: string, 1: ?string}  [source type, referrer domain]
     */
    public static function classify(?string $referrerHost, array $query): array
    {
        $domain = $referrerHost ? self::normaliseHost($referrerHost) : null;
        $medium = strtolower(trim((string) ($query['utm_medium'] ?? '')));
        $source = strtolower(trim((string) ($query['utm_source'] ?? '')));

        if (in_array($medium, ['email', 'e-mail', 'e_mail', 'newsletter'], true) || in_array($source, ['email', 'newsletter'], true)) {
            return ['email', $domain];
        }
        if (preg_match('/^(cpc|ppc|paid|paidsearch|paid[_-]search|paid[_-]social|cpm|cpv|display|ads?|banner)$/', $medium)
            || array_intersect(['gclid', 'gbraid', 'wbraid', 'msclkid', 'dclid'], array_keys($query))) {
            return ['paid', $domain];
        }
        if (in_array($medium, ['social', 'social-media', 'social_media', 'sm'], true)) {
            return ['social', $domain];
        }
        if ($medium === 'organic') {
            return ['organic', $domain];
        }

        if ($domain !== null) {
            return match (true) {
                (bool) preg_match(self::SEARCH, $domain) => ['organic', $domain],
                (bool) preg_match(self::SOCIAL, $domain) => ['social', $domain],
                default => ['referral', $domain],
            };
        }

        // No referrer, but tagged links: classify by utm_source / click IDs.
        if (isset($query['fbclid']) || preg_match(self::SOCIAL_NAMES, $source)) {
            return ['social', null];
        }
        if (preg_match(self::SEARCH_NAMES, $source)) {
            return ['organic', null];
        }
        if ($source !== '' || $medium === 'referral') {
            return ['referral', null];
        }

        return ['direct', null];
    }

    /** "www.", "m." and Facebook's "l."/"lm." link-shim prefixes are dropped. */
    public static function normaliseHost(string $host): string
    {
        $host = strtolower(rtrim($host, '.'));

        return (string) preg_replace('/^(www\d?|m|mobile|l|lm)\./', '', $host);
    }
}
