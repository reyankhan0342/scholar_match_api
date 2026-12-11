<?php

namespace Tests\Unit;

use App\Services\ScholarMatch\StudentMatchingProfile;
use PHPUnit\Framework\TestCase;

class StudentMatchingProfileTest extends TestCase
{
    public function test_selects_subjects_from_research_proposal_and_academic_history(): void
    {
        $topics = (new StudentMatchingProfile())->subjects([
            'research_proposals' => [
                ['title' => 'Robust Vision Systems', 'research_field' => 'Artificial Intelligence',
                    'keywords' => ['Computer Vision', 'Machine Learning']],
            ],
            'research_profile' => ['research_interests' => ['AI Safety']],
            'educations' => [['field_of_study' => 'Computer Science']],
        ]);
        $this->assertSame([
            'Artificial Intelligence', 'Robust Vision Systems',
            'Computer Vision', 'Machine Learning',
        ], $topics);
    }

    public function test_no_subjects_when_student_profile_is_empty(): void
    {
        $this->assertSame([], (new StudentMatchingProfile())->subjects([]));
    }
}
