<?php

namespace Tests\Unit;

use App\Services\ProfessorAiDiscoveryService;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class ProfessorDiscoveryNormalizationTest extends TestCase
{
    private function service(): ProfessorAiDiscoveryService
    {
        return (new ReflectionClass(ProfessorAiDiscoveryService::class))
            ->newInstanceWithoutConstructor();
    }

    private function invokePrivate(string $method, array $arguments): mixed
    {
        return (new ReflectionMethod(ProfessorAiDiscoveryService::class, $method))
            ->invokeArgs($this->service(), $arguments);
    }

    private function candidate(string $title, string $url, string $name = 'Li Ming'): array
    {
        return [
            'name' => $name,
            'title' => $title,
            'department' => 'School of Computer Science',
            'research_areas' => ['Cloud Security', 'Intrusion Detection'],
            'match_score' => 85,
            'match_reason' => 'Directly relevant to cloud security.',
            'official_profile_url' => $url,
            'email' => null,
            'verification_note' => 'Needs source confirmation.',
            'sources' => [$url],
        ];
    }

    public function test_rejects_recognizable_faculty_and_research_center_directories(): void
    {
        foreach ([
            'https://irip.buaa.edu.cn/People/Faculty.htm',
            'https://encs.hit.edu.cn/ResearchCenter/list.htm',
            'https://encs.hit.edu.cn/lwzlm/list.htm',
        ] as $url) {
            self::assertTrue($this->invokePrivate('isLikelyFacultyDirectory', [$url]), $url);
        }
    }

    public function test_does_not_reject_normal_individual_profile_paths(): void
    {
        foreach ([
            'https://homepage.hit.edu.cn/fengxiaocheng',
            'https://ir.hit.edu.cn/bqin/list.htm',
            'https://faculty.example.edu.cn/people/li-ming.html',
        ] as $url) {
            self::assertFalse($this->invokePrivate('isLikelyFacultyDirectory', [$url]), $url);
        }
    }

    public function test_chinese_professor_titles_are_normalized(): void
    {
        $people = [
            $this->candidate('教授', 'https://faculty.example.edu.cn/li-ming', 'Li Ming'),
            $this->candidate('副教授', 'https://faculty.example.edu.cn/wang-mei', 'Wang Mei'),
        ];

        $result = $this->invokePrivate('normalizeProfessors', [$people, 'example.edu.cn', []]);
        self::assertCount(2, $result);
        self::assertSame('Professor', $result[0]['title']);
        self::assertSame('Associate Professor', $result[1]['title']);
    }

    public function test_excludes_assistant_professors_and_generic_faculty_directories(): void
    {
        $people = [
            $this->candidate('Assistant Professor', 'https://faculty.example.edu.cn/assistant', 'A B'),
            $this->candidate('Professor', 'https://faculty.example.edu.cn/People/Faculty.htm', 'C D'),
        ];

        self::assertSame([], $this->invokePrivate('normalizeProfessors', [$people, 'example.edu.cn', []]));
    }

    public function test_does_not_accept_profiles_from_a_different_university_domain(): void
    {
        $people = [$this->candidate('Professor', 'https://other-university.edu.cn/faculty/li', 'Li Ming')];

        self::assertSame([], $this->invokePrivate('normalizeProfessors', [$people, 'example.edu.cn', []]));
    }
}
