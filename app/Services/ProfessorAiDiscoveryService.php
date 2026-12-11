<?php

namespace App\Services;

use App\Ai\Agents\StructuredConfigurableAgent;
use App\Ai\Prompts\ProfessorMatchingPrompt;
use App\Ai\Schemas\ProfessorDiscoverySchema;
use App\Ai\Tools\DatabaseSearch;
use App\Models\StudentResearchProposal;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Responses\StructuredAgentResponse;
use RuntimeException;
use UnexpectedValueException;

class ProfessorAiDiscoveryService
{
    public function __construct(
        private readonly AiService $ai,
    ) {}

    /**
     * @param  array<string, mixed>  $university
     * @return array<string, mixed>
     */
    public function discover(int $userId, array $university, int $proposalId): array
    {
        $proposal = StudentResearchProposal::query()
            ->where('user_id', $userId)
            ->whereKey($proposalId)
            ->first();

        if (! $proposal) {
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
            'keywords' => is_array($proposal->keywords) ? array_slice($proposal->keywords, 0, 25) : [],
            'research_objectives' => $this->clip($proposal->research_objectives, 4000),
            'research_methodology' => $this->clip($proposal->research_methodology, 4000),
            'expected_outcomes' => $this->clip($proposal->expected_outcomes, 4000),
        ];

        $substance = implode(' ', array_map(
            fn ($value) => is_array($value) ? implode(' ', $value) : (string) $value,
            array_values($proposalData),
        ));

        if (mb_strlen(trim($substance)) < 80) {
            throw new RuntimeException('Research proposal does not have enough content to match.');
        }

        $prompt = new ProfessorMatchingPrompt;
        $allowedDomains = array_values(array_unique(array_filter([
            ...config('scholarmatch_ai.web_search.allowed_domains', []),
            $domain,
        ])));
        $webSearch = (new WebSearch)
            ->max(min(5, max(1, (int) config('scholarmatch_ai.web_search.max_searches', 3))));

        // Do not send domain filters to the OpenAI Web Search tool.
        // Official university domain validation remains enforced when
        // normalizing professor profiles below.

        $agent = new StructuredConfigurableAgent(
            instructions: $prompt->instructions(),
            tools: [
                new DatabaseSearch($userId, (int) ($university['id'] ?? 0)),
                $webSearch,
            ],
            outputSchema: fn (JsonSchema $schema): array => ProfessorDiscoverySchema::definition($schema),
            maxOutputTokens: (int) config('scholarmatch_ai.professor_matching.max_output_tokens', 3600),
        );

        $response = $this->ai->run(
            $agent,
            $prompt->build([
                'name' => $universityName,
                'country' => $country,
                'website_url' => $website,
            ], $proposalData),
        );

        if (! $response instanceof StructuredAgentResponse) {
            throw new UnexpectedValueException('The AI response did not contain structured output.');
        }

        $parsed = $this->validateResponse($response->toArray());
        $professors = $this->normalizeProfessors($parsed['professors'], $domain, $allowedDomains);

        // Optional, fail-closed live page check. Disabled until explicitly enabled in .env.
        // The proposal is NEVER sent to an external faculty website.
        if ((bool) config('scholarmatch_ai.professor_matching.verify_live_profiles', false)) {
            $verifier = app(OfficialFacultyProfileVerifier::class);
            $verified = [];
            $reasons = [];

            foreach ($professors as $person) {
                $check = $verifier->verify(
                    $person['official_profile_url'],
                    $person['name'],
                    $person['title'],
                    $person['research_areas'],
                    $domain,
                );

                if (! $check['verified']) {
                    $reason = $check['reason'];
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    continue;
                }

                $person['verification_note'] = 'Official HTML page checked for name, rank and a listed research topic; current appointment still requires confirmation.';
                $verified[] = $person;
            }

            Log::info('ScholarMatch official faculty page check summary', [
                'candidates' => count($professors),
                'passed' => count($verified),
                'not_verified_reasons' => $reasons,
            ]);

            $professors = $verified;
        }

        // Proposal-only topical relevance is independent from official-page verification.
        if ((bool) config('scholarmatch_ai.professor_matching.enforce_relevance', false)) {
            $professors = app(ProposalResearchRelevanceFilter::class)->filter($professors, $proposalData);
        }

        return [
            'university' => [
                'id' => $university['id'] ?? null,
                'name' => $universityName,
                'country' => $country,
            ],
            'proposal' => ['id' => $proposal->id, 'title' => $proposal->title],
            'matching_basis' => 'research_proposal_only',
            'provider' => $response->meta->provider,
            'count' => count($professors),
            'coverage_note' => $this->clip($parsed['coverage_note'], 2000)
                .' AI results require manual verification using official source links.',
            'professors' => $professors,
            'stored_in_database' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array{professors: list<array<string, mixed>>, coverage_note: string}
     */
    private function validateResponse(array $response): array
    {
        $validator = Validator::make($response, [
            'professors' => ['present', 'array', 'max:8'],
            'professors.*' => ['required', 'array'],
            'professors.*.name' => ['required', 'string', 'max:160'],
            'professors.*.title' => ['required', 'string', 'max:90'],
            'professors.*.department' => ['present', 'string', 'max:200'],
            'professors.*.research_areas' => ['present', 'array', 'max:10'],
            'professors.*.research_areas.*' => ['string', 'max:160'],
            'professors.*.match_score' => ['required', 'numeric'],
            'professors.*.match_reason' => ['present', 'string', 'max:1300'],
            'professors.*.official_profile_url' => ['required', 'string', 'url', 'max:500'],
            'professors.*.email' => ['present', 'nullable', 'string', 'max:255'],
            'professors.*.verification_note' => ['present', 'string', 'max:500'],
            'professors.*.sources' => ['present', 'array', 'max:5'],
            // Search tools may return citation markers or relative references, not URLs.
            // Normalize them later; only validated HTTPS university URLs are retained.
            'professors.*.sources.*' => ['string', 'max:500'],
            'coverage_note' => ['present', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            // Log field names and failed rule names only, not student proposal data,
            // professor research content, API keys, or complete provider responses.
            Log::warning('ScholarMatch AI professor response validation failed.', [
                'failed_rules' => array_map(
                    static fn (array $rules): array => array_keys($rules),
                    $validator->failed(),
                ),
                'response_keys' => array_keys($response),
                'professor_count' => is_array($response['professors'] ?? null)
                    ? count($response['professors'])
                    : null,
            ]);

            throw new UnexpectedValueException('The AI response did not match the professor result format.');
        }

        return $validator->validated();
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return list<array<string, mixed>>
     */
    private function normalizeProfessors(array $people, ?string $domain, array $allowedDomains): array
    {
        $professors = [];
        $seen = [];
        $statistics = [
            'ai_candidates' => count($people),
            'invalid_name' => 0,
            'invalid_title' => 0,
            'invalid_profile' => 0,
            'directory_profile' => 0,
            'domain_mismatch' => 0,
            'duplicates' => 0,
            'accepted' => 0,
        ];

        foreach (array_slice($people, 0, 8) as $person) {
            $name = trim($person['name']);
            $title = trim($person['title']);
            $profile = $this->safeUrl($person['official_profile_url']);

            if ($name === '') {
                $statistics['invalid_name']++;
                continue;
            }

            // Support English and Chinese professor designations.
            if (preg_match('/副教授/u', $title)) {
                $title = 'Associate Professor';
            } elseif (preg_match('/教授/u', $title)) {
                $title = 'Professor';
            } elseif (preg_match('/associate professor/i', $title)) {
                $title = 'Associate Professor';
            } elseif (preg_match('/(?<!assistant )professor/i', $title)) {
                $title = 'Professor';
            } else {
                $statistics['invalid_title']++;
                continue;
            }

            if ($profile === null) {
                $statistics['invalid_profile']++;
                continue;
            }

            if ($this->isLikelyFacultyDirectory($profile)) {
                $statistics['directory_profile']++;
                continue;
            }

            if (! $this->isAllowedSource($profile, $domain, $allowedDomains)) {
                $statistics['domain_mismatch']++;
                Log::info("ScholarMatch rejected professor source domain", ["host" => strtolower((string) parse_url($profile, PHP_URL_HOST)), "expected_domain" => $domain]);
                continue;
            }

            $dedupeKey = mb_strtolower($name);

            if (isset($seen[$dedupeKey])) {
                $statistics['duplicates']++;
                continue;
            }

            $seen[$dedupeKey] = true;
            $sources = [];

            foreach ($person['sources'] as $source) {
                $url = $this->safeUrl($source);

                if ($url !== null && $this->isAllowedSource($url, $domain, $allowedDomains)) {
                    $sources[] = $url;
                }
            }

            $sources[] = $profile;

            $professors[] = [
                'name' => $name,
                'title' => $title,
                'department' => $person['department'],
                'research_areas' => array_values(array_filter(
                    $person['research_areas'],
                    static fn (mixed $area): bool => is_string($area) && trim($area) !== '',
                )),
                'match_score' => max(0, min(100, (int) $person['match_score'])),
                'match_reason' => $person['match_reason'],
                'official_profile_url' => $profile,
                'email' => null,
                'verification_note' => 'AI-researched; open the official link and verify current appointment and contact information.',
                'sources' => array_slice(array_values(array_unique($sources)), 0, 5),
            ];
            $statistics['accepted']++;
        }

        // Diagnostic counts only. No student proposal, names, emails or URLs in logs.
        Log::info('ScholarMatch professor candidate filtering summary', $statistics);

        return $professors;
    }

    private function clip(mixed $value, int $length): string
    {
        return mb_substr(trim((string) ($value ?? '')), 0, $length);
    }

    /**
     * Reject obvious faculty directory URLs. This is not a live identity check.
     */
    private function isLikelyFacultyDirectory(string $url): bool
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return (bool) preg_match(
            '~/(?:people/faculty|researchcenter/list|lwzlm/list|faculty/list|teachers/list|staff/list)\.html?$~i',
            $path,
        );
    }

    private function safeUrl(mixed $value): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($value);

        if (
            strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            return null;
        }

        return $value;
    }

    private function domainFromWebsite(string $website): ?string
    {
        if ($website === '') {
            return null;
        }

        $url = str_contains($website, '://') ? $website : 'https://'.$website;
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== '' ? preg_replace('/^(?:www|en)\./', '', $host) : null;
    }

    private function onDomain(string $url, string $domain): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host === $domain || str_ends_with($host, '.'.$domain);
    }

    /**
     * @param  list<string>  $allowedDomains
     */
    private function isAllowedSource(string $url, ?string $universityDomain, array $allowedDomains): bool
    {
        if ($universityDomain !== null) {
            return $this->onDomain($url, $universityDomain);
        }

        return $allowedDomains === []
            || collect($allowedDomains)->contains(fn (string $domain): bool => $this->onDomain($url, $domain));
    }
}
