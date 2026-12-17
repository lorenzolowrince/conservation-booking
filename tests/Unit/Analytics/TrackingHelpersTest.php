<?php

namespace Tests\Unit\Analytics;

use App\Analytics\Tracking\PropertySanitiser;
use App\Analytics\Tracking\SourceClassifier;
use App\Analytics\Tracking\UserAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TrackingHelpersTest extends TestCase
{
    public static function agents(): array
    {
        return [
            'Chrome on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'Chrome', 'Windows', 'desktop'],
            'Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge', 'Windows', 'desktop'],
            'Safari on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari', 'iOS', 'mobile'],
            'Chrome on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/131.0 Mobile/15E148 Safari/604.1', 'Chrome', 'iOS', 'mobile'],
            'Samsung phone' => ['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0 Mobile Safari/537.36', 'Samsung Internet', 'Android', 'mobile'],
            'Android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36', 'Chrome', 'Android', 'tablet'],
            'Firefox on Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.1; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox', 'macOS', 'desktop'],
            'Facebook app' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0]', 'Facebook app', 'iOS', 'mobile'],
        ];
    }

    #[DataProvider('agents')]
    public function test_user_agents_are_reduced_to_browser_os_and_device(string $ua, string $browser, string $os, string $device): void
    {
        $agent = UserAgent::parse($ua);

        $this->assertSame([$browser, $os, $device], [$agent->browser, $agent->os, $agent->device]);
        $this->assertFalse(UserAgent::isBot($ua));
    }

    public function test_bots_are_recognised(): void
    {
        foreach ([
            'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0 Safari/537.36',
            'Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36 Chrome-Lighthouse',
            'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
            'curl/8.4.0',
            '',
        ] as $ua) {
            $this->assertTrue(UserAgent::isBot($ua), $ua);
        }
    }

    public function test_traffic_sources(): void
    {
        $this->assertSame(['direct', null], SourceClassifier::classify(null, []));
        $this->assertSame(['organic', 'google.com.my'], SourceClassifier::classify('www.google.com.my', []));
        $this->assertSame(['social', 'facebook.com'], SourceClassifier::classify('lm.facebook.com', []));
        $this->assertSame(['referral', 'sabahtourism.com'], SourceClassifier::classify('www.sabahtourism.com', []));
        $this->assertSame(['paid', 'google.com'], SourceClassifier::classify('www.google.com', ['gclid' => 'x']));
        $this->assertSame(['email', null], SourceClassifier::classify(null, ['utm_medium' => 'Email']));
        $this->assertSame(['social', null], SourceClassifier::classify(null, ['utm_source' => 'instagram']));
        $this->assertSame(['social', null], SourceClassifier::classify(null, ['fbclid' => 'x']));
        $this->assertSame(['referral', null], SourceClassifier::classify(null, ['utm_source' => 'partner-site']));
    }

    public function test_event_properties_never_keep_personal_details(): void
    {
        $clean = PropertySanitiser::clean([
            'category' => 'subscription',
            'package_name' => 'Danum 3D2N',
            'amount' => 1250.5,
            'first' => true,
            'email' => 'x',
            'phone_number' => 'x',
            'card' => 'x',
            'name' => 'Ali',
            'message' => 'reach me at ali@example.com',
            'ref' => '4111 1111 1111 1111',
            'ic' => '900101-12-5678',
            'day' => '2026-12-17',
            'nested' => ['a' => 1],
            'bad key!' => 'x',
        ], 10);

        $this->assertSame([
            'category' => 'subscription',
            'package_name' => 'Danum 3D2N',
            'amount' => 1250.5,
            'first' => true,
            'day' => '2026-12-17',
        ], $clean);

        $this->assertNull(PropertySanitiser::clean(['a', 'b'], 10));
        $this->assertCount(2, PropertySanitiser::clean(['a' => 1, 'b' => 2, 'c' => 3], 2));
    }
}
