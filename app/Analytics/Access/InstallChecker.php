<?php

namespace App\Analytics\Access;

use App\Analytics\Models\Website;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;
use RuntimeException;
use Throwable;

/**
 * "Check installation": opens the website's home page and looks for the
 * tracking script with this website's tracking ID. Only public addresses
 * are fetched (also after redirects), so the check cannot be used to reach
 * the server's own network.
 */
class InstallChecker
{
    /** @return array{status: string, message: string} status: found | wrong_id | missing | unreachable */
    public function check(Website $website): array
    {
        try {
            $ips = $this->assertPublic($website->url);
            $host = parse_url($website->url, PHP_URL_HOST);
            $response = Http::timeout(10)
                ->withUserAgent('Mozilla/5.0 (compatible; SiteAnalyticsInstallCheck/1.0)')
                ->withOptions([
                    // Connect to the address just checked, not a fresh DNS answer.
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:80:{$ips[0]}", "{$host}:443:{$ips[0]}"]],
                    'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => fn (RequestInterface $request, $response, UriInterface $uri) => $this->assertPublic((string) $uri),
                ]])
                ->get($website->url);
        } catch (Throwable $e) {
            return ['status' => 'unreachable', 'message' => 'The page could not be opened: '.mb_substr($e->getMessage(), 0, 160)];
        }

        if (! $response->successful()) {
            return ['status' => 'unreachable', 'message' => 'The page answered with HTTP '.$response->status().'.'];
        }

        $html = mb_substr($response->body(), 0, 2_000_000);
        if (str_contains($html, $website->tracking_id)) {
            return ['status' => 'found', 'message' => 'The tracking script with this tracking ID is on the home page.'];
        }
        if (preg_match('/data-site-id=["\'](TRK-[A-Z0-9]{12})["\']/', $html, $m)) {
            return ['status' => 'wrong_id', 'message' => "The tracking script is on the page, but with a different tracking ID ({$m[1]}). Copy the snippet again."];
        }

        return ['status' => 'missing', 'message' => 'The tracking script was not found on the home page. Pages built by JavaScript or behind a login cannot be checked this way: open the site with data-debug on the script tag and watch the browser console instead.'];
    }

    /** @return non-empty-list<string> the host's addresses, all public */
    private function assertPublic(string $url): array
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Only http and https addresses can be checked.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new RuntimeException('The domain name could not be found.');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('That address is on a private network.');
            }
        }

        return array_values($ips);
    }
}
