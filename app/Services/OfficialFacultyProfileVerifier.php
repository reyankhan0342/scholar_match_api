<?php

namespace App\Services;

/**
 * Conservative, optional check for individually identified faculty pages.
 * Does not establish that a faculty member's appointment is current.
 */
class OfficialFacultyProfileVerifier
{
    /**
     * @param list<string> $researchAreas
     * @return array{verified: bool, reason: string}
     */
    public function verify(string $url, string $name, string $title, array $researchAreas, ?string $universityDomain): array
    {
        if (! $this->isOfficialHttpsUrl($url, $universityDomain)) {
            return $this->result(false, 'invalid_official_url');
        }

        if (! function_exists('curl_init')) {
            return $this->result(false, 'curl_not_available');
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $records = @dns_get_record($host, DNS_A);
        $addresses = [];

        foreach (is_array($records) ? $records : [] as $record) {
            $ip = $record['ip'] ?? null;

            if (is_string($ip) && $this->isPublicIpv4($ip)) {
                $addresses[] = $ip;
            }
        }

        if ($addresses === []) {
            return $this->result(false, 'no_public_ipv4');
        }

        $body = '';
        $tooLarge = false;
        $maxBytes = 512 * 1024;
        $handle = curl_init($url);

        if ($handle === false) {
            return $this->result(false, 'request_unavailable');
        }

        try {
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_PROXY => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'ScholarMatchFacultyVerifier/1.0',
                CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml'],
                CURLOPT_RESOLVE => [$host.':443:'.$addresses[0]],
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;

                        return 0;
                    }

                    $body .= $chunk;

                    return strlen($chunk);
                },
            ]);

            if (defined('CURLOPT_PROTOCOLS_STR')) {
                curl_setopt($handle, CURLOPT_PROTOCOLS_STR, 'https');
            } elseif (defined('CURLOPT_PROTOCOLS')) {
                curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }

            $ok = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $contentType = strtolower((string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE));
        } finally {
            curl_close($handle);
        }

        if ($tooLarge) {
            return $this->result(false, 'page_too_large');
        }

        if ($ok === false || $status !== 200) {
            return $this->result(false, 'page_not_accessible');
        }

        if (! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/xhtml+xml')) {
            return $this->result(false, 'not_html');
        }

        return $this->evaluateHtml($body, $name, $title, $researchAreas);
    }

    public function isOfficialHttpsUrl(string $url, ?string $domain): bool
    {
        if ($domain === null || $domain === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $domain = strtolower(trim($domain, '.'));

        return strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['pass'])
            && ! isset($parts['port'])
            && ($host === $domain || str_ends_with($host, '.'.$domain));
    }

    /**
     * Tests the evidence visible in the supplied page only, not current employment.
     * @param list<string> $researchAreas
     * @return array{verified: bool, reason: string}
     */
    public function evaluateHtml(string $html, string $name, string $title, array $researchAreas): array
    {
        $withoutScripts = preg_replace('~<(?:script|style|nav|footer)\b[^>]*>.*?</(?:script|style|nav|footer)>~isu', ' ', $html) ?? $html;
        // Preserve word boundaries between HTML elements (e.g. </h1><p>).
        $separated = preg_replace('~<[^>]*>~u', ' ', $withoutScripts) ?? $withoutScripts;
        $text = html_entity_decode($separated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        $normalizedName = trim((string) preg_replace('/^(?:professor|prof\.?|副教授|教授)\s*/iu', '', $name));

        // Chinese and other CJK personal names are commonly two characters long.
        // Retain the stricter minimum for non-CJK names.
        $containsCjk = (bool) preg_match('/[\x{3400}-\x{9FFF}]/u', $normalizedName);
        $minimumNameLength = $containsCjk ? 2 : 3;

        if (mb_strlen($normalizedName) < $minimumNameLength) {
            return $this->result(false, 'invalid_name');
        }

        // A missing name should be distinguished from a missing identity heading.
        $namePosition = mb_stripos($text, $normalizedName);

        if ($namePosition === false) {
            return $this->result(false, 'name_not_found');
        }

        // Require an identity-bearing heading instead of accepting any name on a directory page.
        $headingIdentity = false;
        if (preg_match_all('~<h[1-4]\b[^>]*>(.*?)</h[1-4]>~isu', $withoutScripts, $headings)) {
            foreach ($headings[1] as $heading) {
                $headingText = html_entity_decode(strip_tags($heading), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (mb_stripos($headingText, $normalizedName) !== false) {
                    $headingIdentity = true;
                    break;
                }
            }
        }

        if (! $headingIdentity) {
            return $this->result(false, 'person_heading_not_found');
        }

        $nearName = mb_substr($text, max(0, $namePosition - 160), mb_strlen($normalizedName) + 320);

        if ($title === 'Associate Professor') {
            $hasRank = (bool) preg_match('/\bassociate\s+professor\b|副教授/iu', $nearName);
        } elseif ($title === 'Professor') {
            $hasRank = (bool) preg_match('/(?<!assistant\s)(?<!associate\s)\bprofessor\b|(?<!副)教授/iu', $nearName);
        } else {
            return $this->result(false, 'ineligible_rank');
        }

        if (! $hasRank) {
            return $this->result(false, 'rank_not_found_near_name');
        }

        $matchedArea = false;

        foreach ($researchAreas as $area) {
            $area = trim((string) $area);

            if (mb_strlen($area) >= 4 && mb_stripos($text, $area) !== false) {
                $matchedArea = true;
                break;
            }
        }

        if (! $matchedArea) {
            return $this->result(false, 'research_area_not_found');
        }

        return $this->result(true, 'page_evidence_found');
    }

    private function isPublicIpv4(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        $parts = array_map('intval', explode('.', $ip));

        // Additional non-public ranges not covered consistently by FILTER_FLAG_NO_RES_RANGE.
        return ! ($parts[0] === 100 && $parts[1] >= 64 && $parts[1] <= 127)
            && ! ($parts[0] === 198 && ($parts[1] === 18 || $parts[1] === 19));
    }

    /** @return array{verified: bool, reason: string} */
    private function result(bool $verified, string $reason): array
    {
        return compact('verified', 'reason');
    }
}
