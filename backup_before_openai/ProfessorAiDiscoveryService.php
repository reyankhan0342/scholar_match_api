<?php

namespace App\Services;

use App\Models\StudentResearchProposal;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ScholarMatch: SAVED RESEARCH PROPOSAL ONLY -> Tavily live web evidence ->
 * OpenRouter research fit analysis. No professor data is written to MySQL.
 */
class ProfessorAiDiscoveryService
{
    public function discover(int $userId, array $university, int $proposalId): array
    {
        $proposal = StudentResearchProposal::query()
            ->where('user_id', $userId)->whereKey($proposalId)->first();
        if (!$proposal) {
            throw new RuntimeException('Research proposal does not exist for this student.');
        }
        if ($proposal->status === 'archived') {
            throw new RuntimeException('Research proposal is archived. Edit or create a current proposal.');
        }
        $proposalData = $this->proposalOnly($proposal);
        $substance = trim(implode(' ', array_map(
            fn ($v) => is_string($v) ? $v : (is_array($v) ? implode(' ', $v) : ''),
            [
                $proposalData['abstract'], $proposalData['research_objectives'],
                $proposalData['research_methodology'], $proposalData['expected_outcomes'],
            ]
        )));
        if (mb_strlen($substance) < 80) {
            throw new RuntimeException('Research proposal needs at least 80 characters of abstract, objectives or methodology before matching.');
        }

        $tavilyKey = trim((string) config('scholarmatch_research.tavily_key', ''));
        $openRouterKey = trim((string) config('scholarmatch_research.openrouter_key', ''));
        $model = trim((string) config('scholarmatch_research.openrouter_model', ''));
        if ($tavilyKey === '') {
            throw new RuntimeException('Tavily key missing. Add TAVILY_API_KEY to .env.');
        }
        if ($openRouterKey === '') {
            throw new RuntimeException('OpenRouter key missing. Add OPENROUTER_API_KEY to .env.');
        }
        if ($model === '') {
            throw new RuntimeException('OPENROUTER_MODEL is missing.');
        }

        $name = trim((string) ($university['name'] ?? ''));
        $country = trim((string) ($university['country'] ?? 'China'));
        if ($name === '') {
            throw new RuntimeException('University name missing.');
        }
        $domain = $this->universityDomain($university['website_url'] ?? null);
        $searchCount = max(1, min(4, (int) config('scholarmatch_research.searches_per_discovery', 2)));
        $queries = $this->queries($name, $country, $domain, $proposalData);
        $sources = [];
        $searchErrors = [];

        foreach (array_slice($queries, 0, $searchCount) as $query) {
            try {
                foreach ($this->search($tavilyKey, $query, $domain) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $url = $this->safeUrl($row['url'] ?? null);
                    if (!$url || ($domain !== null && !$this->isOnDomain($url, $domain))) {
                        continue;
                    }
                    $key = rtrim($url, '/');
                    if (!isset($sources[$key])) {
                        $sources[$key] = [
                            'url' => $url,
                            'title' => $this->clip((string) ($row['title'] ?? ''), 220),
                            'content' => $this->clip((string) ($row['content'] ?? ''), 2000),
                            'extracted' => false,
                        ];
                    }
                }
            } catch (RuntimeException $e) {
                $searchErrors[] = $e->getMessage();
            }
        }
        if ($sources === []) {
            if ($searchErrors !== []) {
                throw new RuntimeException($searchErrors[0]);
            }
            return $this->response($university, $proposal, [],
                'No relevant official faculty sources found with the current free search budget.');
        }

        // Prefer individual faculty pages for full-text extraction, while retaining
        // news articles as evidence. Tavily Extract may use additional free credits.
        $extractLimit = max(0, min(5, (int) config('scholarmatch_research.extract_pages', 3)));
        if ($extractLimit > 0) {
            $sorted = array_values($sources);
            usort($sorted, fn ($a, $b) => $this->profileLikelihood($b) <=> $this->profileLikelihood($a));
            $urls = array_column(array_slice($sorted, 0, $extractLimit), 'url');
            $extracted = $this->extract($tavilyKey, $urls);
            foreach ($extracted as $url => $text) {
                $key = rtrim($url, '/');
                if (isset($sources[$key]) && $text !== '') {
                    $sources[$key]['content'] = $this->clip($text, 6500);
                    $sources[$key]['extracted'] = true;
                }
            }
        }

        // Faculty evidence goes to the AI first. Publication-only search results
        // are deliberately excluded: author != verified current professor.
        $ranked = array_values(array_filter(
            $sources,
            fn (array $source) => $this->profileLikelihood($source) > 0
        ));
        usort($ranked, fn ($a, $b) => $this->profileLikelihood($b) <=> $this->profileLikelihood($a));

        if ($ranked === []) {
            return $this->response(
                $university,
                $proposal,
                [],
                'Official university sources were found, but none appeared to be faculty profiles or faculty directories. Publication authors alone are not verified professors.'
            );
        }

        $evidence = [];
        $byId = [];
        $index = 1;
        foreach (array_slice($ranked, 0, 12) as $source) {
            $id = 'S'.$index++;
            $byId[$id] = $source;
            $evidence[] = [
                'source_id' => $id,
                'url' => $source['url'],
                'title' => $source['title'],
                'excerpt_or_page_text' => $source['content'],
            ];
        }

        $input = [
            'selected_university' => [
                'name' => $name,
                'country' => $country,
                'website' => $university['website_url'] ?? null,
            ],
            'saved_research_proposal_ONLY' => $proposalData,
            'live_tavily_university_evidence' => $evidence,
        ];
        $requestBody = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => (string) config('scholarmatch_research.system_prompt')],
                ['role' => 'user', 'content' => json_encode(
                    $input,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
                    JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                )],
            ],
            // The free Nemotron model does not guarantee response_format.
            // We request JSON via text and validate server-side instead.
            'max_tokens' => 8192,
        ];
        $ai = Http::withToken($openRouterKey)->acceptJson()
            ->connectTimeout(15)->timeout(125)
            ->post('https://openrouter.ai/api/v1/chat/completions', $requestBody);
        if (!$ai->successful()) {
            throw new RuntimeException(match ($ai->status()) {
                400 => 'OpenRouter rejected the request. Check model and response settings.',
                401 => 'OpenRouter key is invalid.',
                402 => 'OpenRouter needs credits for the selected model.',
                403 => 'OpenRouter model permission denied.',
                404 => 'OpenRouter model not found.',
                429 => 'OpenRouter free model rate limit or quota reached.',
                default => 'OpenRouter request failed (HTTP '.$ai->status().').',
            });
        }
        $content = $ai->json('choices.0.message.content');
        $raw = is_string($content) ? trim($content) : '';
        $finishReason = (string) $ai->json('choices.0.finish_reason', 'unknown');
        $decoded = $this->decodeJson($raw);

        if (!is_array($decoded) || !is_array($decoded['professors'] ?? null)) {
            // Log only response metadata. Never log AI output, research proposals,
            // authorization headers, access tokens, or API keys.
            \Illuminate\Support\Facades\Log::warning(
                'ScholarMatch OpenRouter response validation failed',
                [
                    'finish_reason' => $finishReason,
                    'content_type' => get_debug_type($content),
                    'content_length' => strlen($raw),
                    'content_empty' => $raw === '',
                    'json_error' => json_last_error_msg(),
                    'decoded_keys' => is_array($decoded)
                        ? array_slice(array_keys($decoded), 0, 10)
                        : [],
                    'professors_array_present' => is_array($decoded['professors'] ?? null),
                    'completion_tokens' => $ai->json('usage.completion_tokens'),
                ]
            );

            throw new RuntimeException(
                $finishReason === 'length'
                    ? 'OpenRouter response was truncated by its output token limit.'
                    : 'OpenRouter returned invalid professor JSON. Check Laravel logs.'
            );
        }
        $professors = $this->normalize($decoded['professors'], $byId, $domain, $name);
        // Non-sensitive metrics help distinguish missing evidence from AI guesses.
        \Illuminate\Support\Facades\Log::info('ScholarMatch faculty discovery summary', [
            'official_sources' => count($sources),
            'faculty_candidate_sources' => count($ranked),
            'ai_candidates' => count($decoded['professors']),
            'verified_professors' => count($professors),
        ]);
        $note = trim((string) ($decoded['coverage_note'] ?? ''));
        $note .= ' Sources are a limited sample, not a complete university faculty directory.';
        if ($searchErrors !== []) {
            $note .= ' Some web search requests failed.';
        }
        return $this->response($university, $proposal, $professors, trim($note));
    }

    private function proposalOnly(StudentResearchProposal $proposal): array
    {
        $keys = [
            'title', 'abstract', 'research_field', 'research_objectives',
            'research_methodology', 'expected_outcomes', 'target_degree',
        ];
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->clip((string) ($proposal->{$key} ?? ''), 9000);
        }
        $keywords = $proposal->keywords;
        $result['keywords'] = is_array($keywords)
            ? array_values(array_slice(array_filter(array_map(
                fn ($k) => is_string($k) ? $this->clip($k, 80) : '', $keywords
            )), 0, 25)) : [];
        return $result;
    }

    /**
     * Faculty-first search within the university official domain.
     * With two Tavily searches, both queries are executed.
     * Research keywords are never used to discover publication authors as faculty.
     */
    private function queries(string $university, string $country, ?string $domain, array $proposal): array
    {
        $phrases = is_array($proposal['keywords'] ?? null) ? $proposal['keywords'] : [];
        if (!empty($proposal['research_field'])) {
            array_unshift($phrases, (string) $proposal['research_field']);
        }
        $phrases = array_values(array_unique(array_filter(array_map(
            fn ($v) => is_string($v) ? trim($v) : '', $phrases
        ))));
        if ($phrases === []) {
            $phrases = [(string) ($proposal['title'] ?? '')];
        }
        $focus = $this->clip(implode(' ', array_slice($phrases, 0, 2)), 95);
        $prefix = $domain !== null ? 'site:'.$domain.' ' : '';

        return [
            // Broad discovery first: personal faculty pages and directories.
            $prefix.($domain !== null ? '' : '"'.$university.'" ').'faculty professor associate professor 教师 教授 副教授 profile',
            // Research-fit faculty, rather than papers or research portal results.
            $prefix.'professor associate professor faculty biography research '.$focus,
            // Optional calls if the configured search budget is increased.
            $prefix.'教授 副教授 教师 个人主页 导师',
            $prefix.'faculty members academic staff school department '.$focus,
        ];
    }

    private function search(string $key, string $query, ?string $domain): array
    {
        $body = [
            'query' => $query,
            'search_depth' => 'basic',
            'max_results' => 8,
            'include_answer' => false,
            'include_raw_content' => false,
            'include_images' => false,
        ];
        if ($domain !== null) {
            $body['include_domains'] = [$domain];
        }
        $response = Http::withToken($key)->acceptJson()
            ->connectTimeout(12)->timeout(40)
            ->post('https://api.tavily.com/search', $body);
        if (!$response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'Tavily key is invalid or lacks permission.',
                429 => 'Tavily rate limit reached.',
                432 => 'Tavily credits exhausted.',
                default => 'Tavily search failed (HTTP '.$response->status().').',
            });
        }
        $result = $response->json('results', []);
        return is_array($result) ? $result : [];
    }

    private function extract(string $key, array $urls): array
    {
        if ($urls === []) {
            return [];
        }
        try {
            $response = Http::withToken($key)->acceptJson()
                ->connectTimeout(12)->timeout(45)
                ->post('https://api.tavily.com/extract', [
                    'urls' => $urls,
                    'extract_depth' => 'basic',
                    'include_images' => false,
                ]);
            if (!$response->successful()) {
                return []; // fall back to real search snippets; never invent content.
            }
            $out = [];
            foreach ($response->json('results', []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $url = $row['url'] ?? null;
                $text = $row['raw_content'] ?? null;
                if (is_string($url) && is_string($text)) {
                    $out[$url] = $text;
                }
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function normalize(array $rows, array $sources, ?string $domain, string $universityName): array
    {
        $seen = [];
        $out = [];

        foreach (array_slice($rows, 0, 30) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['name'] ?? ''));
            $sourceIds = array_values(array_unique(array_filter(
                is_array($row['source_ids'] ?? null) ? $row['source_ids'] : [],
                fn ($id) => is_string($id) && isset($sources[$id])
            )));
            if ($name === '' || $sourceIds === []) {
                continue;
            }

            $text = '';
            $urls = [];
            foreach ($sourceIds as $id) {
                $urls[] = $sources[$id]['url'];
                $text .= ' '.$sources[$id]['title'].' '.$sources[$id]['content'];
            }
            if (!$this->nameInText($name, $text)) {
                continue;
            }

            $dedup = mb_strtolower($name);
            if (isset($seen[$dedup])) {
                continue;
            }
            $seen[$dedup] = true;

            // A university-domain source mentioning the person is not necessarily
            // their personal faculty profile. Require profile-like URL/title and
            // the same person's name before accepting the official profile ID.
            $profileId = $row['official_profile_source_id'] ?? null;
            $profile = null;
            $profileText = '';
            if (is_string($profileId) && in_array($profileId, $sourceIds, true)) {
                $candidate = $sources[$profileId];
                $candidateText = $candidate['title'].' '.$candidate['content'];
                if (($domain === null || $this->isOnDomain($candidate['url'], $domain))
                    && $this->profileLikelihood($candidate) > 0
                    && $this->nameInText($name, $candidateText)) {
                    $profile = $candidate['url'];
                    $profileText = $candidateText;
                }
            }

            // This endpoint returns *professors*, not arbitrary publication authors.
            // The linked faculty page must support their position.
            if ($profile === null || !preg_match(
                '~(?:associate professor|professor|副教授|教授)~iu',
                $profileText
            )) {
                continue;
            }

            // Strict email rule: the email must appear in the person's own
            // verified official personal faculty page, not in a generic snippet
            // or unrelated directory. For best accuracy the backend must retrieve
            // the full profile page, not just a Tavily search preview.
            $email = trim((string) ($row['email'] ?? ''));
            $emailSourceId = $row['email_source_id'] ?? null;
            if ($profile === null || empty($sources[$profileId]['extracted']) || !is_string($emailSourceId)
                || $emailSourceId !== $profileId
                || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || mb_stripos($profileText, $email) === false) {
                $email = null;
                $emailSourceId = null;
            }

            $areas = $this->supportedStrings($row['research_areas'] ?? [], $text, 8, 110);
            $specializations = $this->supportedStrings($row['research_specialization'] ?? [], $text, 8, 110);

            $publications = [];
            foreach (array_slice(is_array($row['publications'] ?? null) ? $row['publications'] : [], 0, 10) as $paper) {
                if (!is_array($paper)) {
                    continue;
                }
                $paperTitle = trim((string) ($paper['title'] ?? ''));
                if ($paperTitle === '' || mb_stripos($text, $paperTitle) === false) {
                    continue;
                }
                $year = $paper['year'] ?? null;
                $year = is_numeric($year) && (int) $year >= 1900 && (int) $year <= (int) date('Y') + 1
                    ? (int) $year : null;
                $doi = trim((string) ($paper['doi'] ?? ''));
                $url = $this->safeUrl($paper['url'] ?? null);
                // Do not trust invented DOI or paper links that do not appear
                // anywhere in the provided evidence.
                if ($doi !== '' && mb_stripos($text, $doi) === false) {
                    $doi = '';
                }
                if ($url !== null && mb_stripos($text, $url) === false) {
                    $url = null;
                }
                $publications[] = [
                    'title' => $this->clip($paperTitle, 300),
                    'year' => $year,
                    'doi' => $doi !== '' ? $doi : null,
                    'url' => $url,
                ];
            }

            $lab = trim((string) ($row['research_lab'] ?? ''));
            if ($lab === '' || mb_stripos($text, $lab) === false) {
                $lab = null;
            }
            $recruitment = trim((string) ($row['recruitment_status'] ?? ''));
            if ($recruitment === '' || mb_stripos($text, $recruitment) === false) {
                $recruitment = null;
            }

            $out[] = [
                'name' => $this->clip($name, 140),
                'title' => $this->supportedText($row['title'] ?? '', $text, 110),
                'university' => $universityName,
                'department' => $this->supportedText($row['department'] ?? '', $text, 140),
                'school' => $this->supportedText($row['school'] ?? '', $text, 140),
                // Tavily search/extract text does not supply verified image URLs.
                // Until official image HTML is explicitly retrieved and linked
                // to this professor, never present a guessed profile photo.
                'profile_photo_url' => null,
                'email' => $email,
                'email_source_id' => $emailSourceId,
                'official_profile_source_id' => $profile !== null ? $profileId : null,
                'official_profile_url' => $profile,
                'research_areas' => $areas,
                'research_specialization' => $specializations,
                'publications' => $publications,
                'research_lab' => $lab,
                'masters_supervisor' => $this->verifiedSupervisor($row['masters_supervisor'] ?? null, $text, 'master'),
                'phd_supervisor' => $this->verifiedSupervisor($row['phd_supervisor'] ?? null, $text, 'phd'),
                'recruitment_status' => $recruitment,
                'match_score' => max(0, min(100, (int) ($row['match_score'] ?? 0))),
                'match_reason' => $this->clip((string) ($row['match_reason'] ?? ''), 850),
                'source_ids' => $sourceIds,
                'sources' => array_values(array_unique($urls)),
                'verification_note' => $this->clip((string) ($row['verification_note'] ?? ''), 450),
            ];
        }

        usort($out, fn ($a, $b) => $b['match_score'] <=> $a['match_score']);
        return array_slice($out, 0, 20);
    }

    private function supportedText(mixed $value, string $evidence, int $limit): string
    {
        $value = is_string($value) ? trim($value) : '';
        return $value !== '' && mb_stripos($evidence, $value) !== false
            ? $this->clip($value, $limit) : '';
    }

    private function supportedStrings(mixed $values, string $evidence, int $limit, int $length): array
    {
        if (!is_array($values)) {
            return [];
        }
        $result = [];
        foreach ($values as $value) {
            $supported = $this->supportedText($value, $evidence, $length);
            if ($supported !== '') {
                $result[] = $supported;
            }
            if (count($result) >= $limit) {
                break;
            }
        }
        return array_values(array_unique($result));
    }

    private function verifiedSupervisor(mixed $value, string $evidence, string $kind): ?bool
    {
        // Do not infer supervision status from academic rank alone. A future
        // source-specific extractor can validate explicit supervision claims.
        return null;
    }

    private function nameInText(string $name, string $text): bool
    {
        if (mb_stripos($text, $name) !== false) {
            return true;
        }
        $parts = preg_split('/\s+/u', $name) ?: [];
        if (count($parts) >= 2 && count($parts) <= 4) {
            return mb_stripos($text, implode(' ', array_reverse($parts))) !== false;
        }
        return false;
    }

    /** Rank likely official personal pages above directories and publications. */
    private function profileLikelihood(array $source): int
    {
        $url = mb_strtolower((string) ($source['url'] ?? ''));
        $title = mb_strtolower((string) ($source['title'] ?? ''));
        $content = mb_strtolower($this->clip((string) ($source['content'] ?? ''), 900));
        $score = 0;

        if (preg_match('~(?:faculty|teacher|people|staff|professor|profile|person|jiaoshi|jsxx|szdw)~iu', $url)) {
            $score += 5;
        }
        if (preg_match('~(?:faculty|professor|associate professor|teacher|教师|教授|副教授|导师|师资)~iu', $title)) {
            $score += 4;
        }
        if (preg_match('~(?:faculty|associate professor|professor|教师|教授|副教授)~iu', $content)) {
            $score += 2;
        }
        if (preg_match('~(?:publication|publications|article|journal|research-portal|paper|doi|/works?/|/pub/)~iu', $url)) {
            $score -= 12;
        }
        if (preg_match('~(?:publication|journal|research output|research portal|article)~iu', $title)
            && !preg_match('~(?:faculty|staff|professor|教师|教授|副教授)~iu', $title)) {
            $score -= 8;
        }
        return max(0, $score);
    }

    private function decodeJson(string $raw): ?array
    {
        $raw = trim(preg_replace('/^```(?:json)?\s*|\s*```$/iu', '', trim($raw)) ?? $raw);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
        return is_array($decoded) ? $decoded : null;
    }

    private function response(array $university, StudentResearchProposal $proposal, array $professors, string $note): array
    {
        return [
            'university' => [
                'id' => $university['id'] ?? null,
                'name' => $university['name'] ?? '',
                'country' => $university['country'] ?? '',
            ],
            'proposal' => ['id' => $proposal->id, 'title' => $proposal->title],
            'matching_basis' => 'research_proposal_only',
            'count' => count($professors),
            'coverage_note' => $note,
            'professors' => $professors,
            'stored_in_database' => false,
        ];
    }

    private function clip(string $text, int $length): string
    {
        return mb_substr(trim($text), 0, $length);
    }

    private function universityDomain(mixed $site): ?string
    {
        if (!is_string($site) || trim($site) === '') {
            return null;
        }
        $url = str_contains($site, '://') ? trim($site) : 'https://'.trim($site);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== '' ? preg_replace('/^www\./', '', $host) : null;
    }

    private function isOnDomain(string $url, string $domain): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }

    private function safeUrl(mixed $url): ?string
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' ? $url : null;
    }
}
