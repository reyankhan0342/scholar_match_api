<?php

return [
    'timeout' => (int) env('AI_TIMEOUT', 100),
    'max_steps' => (int) env('AI_MAX_STEPS', 6),

    'chat' => [
        'max_output_tokens' => (int) env('AI_CHAT_MAX_TOKENS', 1000),
    ],

    'professor_matching' => [
        'max_output_tokens' => (int) env('AI_PROFESSOR_MAX_TOKENS', 3600),
        'verify_live_profiles' => (bool) env('AI_VERIFY_LIVE_PROFESSOR_PAGES', false),
        'enforce_relevance' => (bool) env('AI_ENFORCE_PROPOSAL_RELEVANCE', false),
    ],

    'web_search' => [
        'max_searches' => (int) env('AI_WEB_SEARCH_MAX', 3),
        'allowed_domains' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_WEB_SEARCH_DOMAINS', '')),
        ))),
    ],

    'database_search' => [
        'max_results' => (int) env('AI_DATABASE_SEARCH_MAX_RESULTS', 5),
    ],
];
