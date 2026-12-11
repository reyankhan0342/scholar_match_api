<?php

namespace Tests\Feature;

use App\Services\ScholarMatch\OpenAlexCandidates;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAlexCandidatesTest extends TestCase
{
    public function test_only_evidence_backed_chinese_universities_and_authors_are_returned(): void
    {
        Http::fake(['api.openalex.org/works*' => Http::response([
            'results' => [[
                'title' => 'Machine Learning for Medical Images',
                'publication_year' => 2026,
                'authorships' => [
                    ['author' => ['id' => 'https://openalex.org/A123', 'display_name' => 'A Researcher'],
                     'institutions' => [
                        ['id' => 'https://openalex.org/I123', 'display_name' => 'Test China University',
                            'country_code' => 'CN', 'type' => 'education'],
                        ['id' => 'https://openalex.org/I456', 'display_name' => 'Other University',
                            'country_code' => 'US', 'type' => 'education'],
                     ]],
                ],
            ]],
        ], 200)]);
        $universities = (new OpenAlexCandidates())->find(['machine learning']);
        $this->assertCount(1, $universities);
        $this->assertSame('I123', $universities[0]['id']);
        $this->assertSame('A123', $universities[0]['researchers'][0]['id']);
        $this->assertArrayNotHasKey('email', $universities[0]['researchers'][0]);
    }
}
