<?php

namespace Tests\Unit;

use App\Services\ProposalResearchRelevanceFilter;
use Tests\TestCase;

class ProposalResearchRelevanceFilterTest extends TestCase
{
    public function test_rejects_nlp_professor_for_cybersecurity_proposal(): void
    {
        $result = (new ProposalResearchRelevanceFilter)->filter([
            ['name' => 'Bing Qin', 'research_areas' => ['social computing', 'interactive robotics', 'natural language processing']],
        ], ['keywords' => ['Cybersecurity', 'Intrusion Detection', 'Cloud Security', 'Machine Learning', 'Threat Detection']]);

        $this->assertCount(0, $result);
    }

    public function test_accepts_explicit_intrusion_detection_overlap(): void
    {
        $result = (new ProposalResearchRelevanceFilter)->filter([
            ['name' => 'Example', 'research_areas' => ['network intrusion detection', 'security analytics']],
        ], ['keywords' => ['Machine Learning', 'Intrusion Detection', 'Cloud Security']]);

        $this->assertCount(1, $result);
    }

    public function test_generic_machine_learning_alone_does_not_qualify_when_specific_topics_exist(): void
    {
        $result = (new ProposalResearchRelevanceFilter)->filter([
            ['name' => 'Example', 'research_areas' => ['machine learning']],
        ], ['keywords' => ['Machine Learning', 'Cybersecurity']]);

        $this->assertCount(0, $result);
    }

    public function test_does_not_match_short_ai_inside_another_word(): void
    {
        $result = (new ProposalResearchRelevanceFilter)->filter([
            ['name' => 'Example', 'research_areas' => ['email systems']],
        ], ['keywords' => ['AI']]);

        $this->assertCount(0, $result);
    }

    public function test_uses_generic_keyword_when_there_are_no_specific_topics(): void
    {
        $result = (new ProposalResearchRelevanceFilter)->filter([
            ['name' => 'Example', 'research_areas' => ['machine learning']],
        ], ['keywords' => ['Machine Learning']]);

        $this->assertCount(1, $result);
    }
}
