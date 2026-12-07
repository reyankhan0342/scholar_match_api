<?php

namespace App\Services;

use App\Models\StudentResearchProposal;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * OpenAI-only, proposal-only professor discovery.
 * Drop-in replacement for the existing ProfessorAiDiscoveryService.
 * The controller and Flutter API endpoint stay unchanged.
 */
class ProfessorAiDiscoveryService
{
    public function discover(int $userId, array $university, int $proposalId): array
    {
        $proposal = StudentResearchProposal::query()
            ->where('user_id', $userId)
            ->whereKey($proposalId)
            ->first();

        if (!$proposal) {
            throw new RuntimeException('Research proposal not found for this student.');
        }
        if ($proposal->status !== 'ready') {
            throw new RuntimeException('Please mark your research proposal Ready before matching.');
        }

        $universityName = trim((string) ($university['name'] ?? ''));
        if ($universityName === '') {
            throw new RuntimeException('Selected university has no name.');
        }
        $country = trim((string) ($university['country'] ?? 'China'));
        $website = trim((string) ($university['website_url'] ?? ''));
        $domain = $this->domainFromWebsite($website);

        $proposalData = [
            'title' => $this->clip($proposal->title, 255),
            'research_field' => $this->clip($proposal->research_field, 255),
            'abstract' => $this->clip($proposal->abstract, 6000),
            'keywords' => is_array($proposal->keywords)
                ? array_slice($proposal->keywords, 0, 25) : [],
            'research_objectives' => $this->clip($proposal->research_objectives, 4000),
            'research_methodology' => $this->clip($proposal->research_methodology, 4000),
            'expected_outcomes' => $this->clip($proposal->expected_outcomes, 4000),
        ];
        $substance = implode(' ', array_map(
            fn ($v) => is_array($v) ? implode(' ', $v) : (string) $v,
            array_values($proposalData)
        ));
        if (mb_strlen(trim($substance)) < 80) {
            throw new RuntimeException('Research proposal does not have enough content to match.');
        }

        $key = trim((string) config('scholarmatch_openai.key'));
        $model = trim((string) config('scholarmatch_openai.model', 'gpt-4.1-mini'));
        if ($key === '') {
            throw new RuntimeException('OPENAI_API_KEY is not configured on the Laravel server.');
        }

        $instructions = <<<'PROMPT'
You are ScholarMatch, a strict academic faculty discovery assistant.
Use the web_search tool to find current, documented professors and associate professors
at EXACTLY the selected university, whose research matches the given saved proposal.
The matching basis is ONLY the submitted research proposal. Ignore user CV, degree,
software experience and general profile. Never return researchers from other institutions.
Prioritize official university faculty pages, laboratory pages and verified university domains.
Do not invent names, positions, research areas, match percentages, emails or URLs.
If a source is only a publication and cannot establish the person's current faculty position,
exclude that person. Do not infer email addresses from patterns.
Return JSON only, no Markdown, in this shape:
{
  "professors": [
    {
      "name": "string",
      "title": "Professor or Associate Professor",
      "department": "string",
      "research_areas": ["string"],
      "match_score": 75,
      "match_reason": "explain evidence-backed research overlap",
      "official_profile_url": "https://official university URL",
      "email": null,
      "verification_note": "state what was actually verified",
      "sources": ["https://official university URL"]
    }
  ],
  "coverage_note": "state any uncertainty or gaps"
}
Return at most 8 people. Match scores represent topic similarity, not admission chance.
Every person must have an official university profile URL; if no credible profiles
are found, return an empty professors array and explain this in coverage_note.
PROMPT;

        $payload = [
            'model' => $model,
            'instructions' => $instructions,
            'tools' => [['type' => 'web_search']],
            'tool_choice' => 'auto',
            'input' => json_encode([
                'selected_university' => [
                    'name' => $universityName,
                    'country' => $country,
                    'official_website' => $website,
                ],
                'research_proposal_only' => $proposalData,
                'task' => 'Search current official university faculty sources. Return matching professors as JSON.',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'max_output_tokens' => 3600,
            'store' => false,
        ];

        try {
            $http = Http::withToken($key)
                ->acceptJson()
                ->connectTimeout(15)
                ->timeout(170)
                ->post('https://api.openai.com/v1/responses', $payload);
        } catch (\Throwable $e) {
            Log::warning('ScholarMatch OpenAI connection failed', ['type' => get_class($e)]);
            throw new RuntimeException('OpenAI connection failed. Check server network and retry.');
        }

        if (!$http->successful()) {
            Log::warning('ScholarMatch OpenAI request failed', ['http_status' => $http->status(), 'error_code' => $http->json('error.code')]);
            throw new RuntimeException(match ($http->status()) {
                400 => 'OpenAI rejected the model or web search parameters. Check OPENAI_MODEL.',
                401 => 'OpenAI API key is invalid or revoked.',
                403 => 'OpenAI API project lacks required permissions.',
                429 => 'OpenAI quota, rate limit or billing restriction. Check API billing.',
                default => 'OpenAI discovery failed (HTTP '.$http->status().').',
            });
        }

        $body = $http->json();
        if (($body['status'] ?? '') !== 'completed') {
            throw new RuntimeException('OpenAI research did not finish. Please try again.');
        }
        $text = '';
        foreach (($body['output'] ?? []) as $item) {
            if (($item['type'] ?? '') !== 'message') continue;
            foreach (($item['content'] ?? []) as $part) {
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string) ($part['text'] ?? '');
                }
            }
        }
        $text = trim($text);
        $parsed = json_decode($text, true);
        if (!is_array($parsed)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $parsed = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }
        if (!is_array($parsed) || !is_array($parsed['professors'] ?? null)) {
            Log::warning('ScholarMatch OpenAI returned non-JSON faculty output', [
                'text_length' => strlen($text),
                'response_status' => $body['status'] ?? null,
            ]);
            throw new RuntimeException('OpenAI returned an unexpected research format. Retry once.');
        }

        $professors = [];
        $seen = [];
        foreach (array_slice($parsed['professors'], 0, 8) as $person) {
            if (!is_array($person)) continue;
            $name = trim((string) ($person['name'] ?? ''));
            $title = trim((string) ($person['title'] ?? ''));
            $profile = $this->safeUrl($person['official_profile_url'] ?? null);
            if ($name === '' || !preg_match('/(professor)/i', $title) || !$profile) continue;
            // When the university's official domain is available, reject other sites.
            if ($domain !== null && !$this->onDomain($profile, $domain)) continue;
            $dedupe = mb_strtolower($name);
            if (isset($seen[$dedupe])) continue;
            $seen[$dedupe] = true;

            $sources = [];
            foreach (($person['sources'] ?? []) as $source) {
                $url = $this->safeUrl($source);
                if ($url !== null && ($domain === null || $this->onDomain($url, $domain))) {
                    $sources[] = $url;
                }
            }
            $sources[] = $profile;
            $sources = array_slice(array_values(array_unique($sources)), 0, 5);

            $score = $person['match_score'] ?? null;
            $score = is_numeric($score) ? max(0, min(100, (int) $score)) : 0;
            $email = trim((string) ($person['email'] ?? ''));
            // Web-search-generated emails cannot be independently verified here.
            // Suppress them until an official-page verification pass is added.
            $email = null;

            $professors[] = [
                'name' => $this->clip($name, 160),
                'title' => $this->clip($title, 90),
                'department' => $this->clip($person['department'] ?? '', 200),
                'research_areas' => array_values(array_filter(array_slice(
                    is_array($person['research_areas'] ?? null) ? $person['research_areas'] : [], 0, 10
                ), 'is_string')),
                'match_score' => $score,
                'match_reason' => $this->clip($person['match_reason'] ?? '', 1300),
                'official_profile_url' => $profile,
                'email' => $email,
                'verification_note' => 'AI-researched; open the official link and verify current appointment and contact information.',
                'sources' => $sources,
            ];
        }

        return [
            'university' => [
                'id' => $university['id'] ?? null,
                'name' => $universityName,
                'country' => $country,
            ],
            'proposal' => ['id' => $proposal->id, 'title' => $proposal->title],
            'matching_basis' => 'research_proposal_only',
            'provider' => 'openai',
            'count' => count($professors),
            'coverage_note' => $this->clip($parsed['coverage_note'] ?? '', 2000)
                .' AI results require manual verification using official source links.',
            'professors' => $professors,
            'stored_in_database' => false,
        ];
    }

    private function clip(mixed $text, int $length): string
    {
        return mb_substr(trim((string) ($text ?? '')), 0, $length);
    }

    private function safeUrl(mixed $value): ?string
    {
        if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_URL)) return null;
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return $scheme === 'https' ? $value : null;
    }

    private function domainFromWebsite(string $site): ?string
    {
        if ($site === '') return null;
        $url = str_contains($site, '://') ? $site : 'https://'.$site;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== '' ? preg_replace('/^www\./', '', $host) : null;
    }

    private function onDomain(string $url, string $domain): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }
}
