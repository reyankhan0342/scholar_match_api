<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Conservative, proposal-only lexical relevance gate.
 * This supplements, but does not replace, individual official-page verification.
 */
class ProposalResearchRelevanceFilter
{
    private const GENERIC_TOPICS = [
        'artificial intelligence', 'ai', 'machine learning', 'deep learning',
        'cloud computing', 'computer science', 'software engineering',
        'data science', 'information technology', 'big data',
    ];

    /**
     * @param list<array<string,mixed>> $professors
     * @param array<string,mixed> $proposal
     * @return list<array<string,mixed>>
     */
    public function filter(array $professors, array $proposal): array
    {
        $keywords = is_array($proposal['keywords'] ?? null) ? $proposal['keywords'] : [];
        $allTopics = array_values(array_unique(array_filter(array_map(
            fn (mixed $keyword): string => is_string($keyword) ? $this->normalize($keyword) : '',
            $keywords
        ))));

        $specificTopics = array_values(array_filter(
            $allTopics,
            fn (string $topic): bool => ! in_array($topic, self::GENERIC_TOPICS, true)
        ));

        // Prefer the proposal's distinctive research topics over generic methods.
        // If the proposal has no distinctive keywords, use its available keywords;
        // the match is necessarily less selective in that case.
        $requiredTopics = $specificTopics !== [] ? $specificTopics : $allTopics;

        if ($requiredTopics === []) {
            Log::info('ScholarMatch proposal relevance filtering summary', [
                'candidates' => count($professors),
                'accepted' => 0,
                'reason' => 'proposal_keywords_missing',
            ]);

            return [];
        }

        $accepted = [];
        foreach ($professors as $person) {
            // Require an explicitly listed research area, not the AI's score
            // or match_reason (both can be overly optimistic).
            $areas = is_array($person['research_areas'] ?? null) ? $person['research_areas'] : [];
            $evidence = array_values(array_filter(array_map(
                fn (mixed $area): string => is_string($area) ? $this->normalize($area) : '',
                $areas
            )));

            $overlap = [];
            foreach ($requiredTopics as $topic) {
                foreach ($evidence as $area) {
                    if ($this->containsTopic($area, $topic)) {
                        $overlap[] = $topic;
                        break;
                    }
                }
            }

            if ($overlap === []) {
                continue;
            }

            $person['verification_note'] = trim(
                (string) ($person['verification_note'] ?? '')
                .' Proposal topic overlap detected; independently review the official biography.'
            );
            $accepted[] = $person;
        }

        Log::info('ScholarMatch proposal relevance filtering summary', [
            'candidates' => count($professors),
            'accepted' => count($accepted),
            'rejected_no_specific_overlap' => count($professors) - count($accepted),
        ]);

        return $accepted;
    }

    private function containsTopic(string $area, string $topic): bool
    {
        // Whole-token phrase match, avoiding false positives like "ai" in "email".
        return (bool) preg_match('/(?<![\pL\pN])'.preg_quote($topic, '/').'(?![\pL\pN])/u', $area);
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return match ($value) {
            'nlp' => 'natural language processing',
            'ml' => 'machine learning',
            'ai' => 'ai',
            default => $value,
        };
    }
}
