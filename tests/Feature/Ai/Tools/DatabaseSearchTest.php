<?php

namespace Tests\Feature\Ai\Tools;

use App\Ai\Tools\DatabaseSearch;
use App\Models\University;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class DatabaseSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_only_the_active_university_selected_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $selected = $this->createUniversity('Example University');
        $this->createUniversity('Another University');

        $tool = new DatabaseSearch($user->id, $selected->id);
        $result = json_decode((string) $tool->handle(new Request([
            'entity' => 'universities',
            'query' => 'University',
            'limit' => 5,
        ])), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([
            'results' => [[
                'id' => $selected->id,
                'name' => 'Example University',
                'country' => 'China',
                'website_url' => 'https://example.edu.cn',
            ]],
        ], $result);
    }

    public function test_rejects_database_search_without_a_valid_authenticated_user(): void
    {
        $this->expectException(AuthorizationException::class);

        (new DatabaseSearch(999999, 1))->handle(new Request([
            'entity' => 'universities',
            'query' => 'University',
        ]));
    }

    public function test_does_not_return_an_inactive_selected_university(): void
    {
        $user = User::factory()->create();
        $university = $this->createUniversity('Inactive University');
        $university->update(['is_active' => false]);

        $result = json_decode((string) (new DatabaseSearch($user->id, $university->id))->handle(
            new Request([
                'entity' => 'universities',
                'query' => 'Inactive',
            ]),
        ), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['results' => []], $result);
    }

    public function test_rejects_entities_that_are_not_allowlisted(): void
    {
        $user = User::factory()->create();

        $this->expectException(ValidationException::class);

        (new DatabaseSearch($user->id, 1))->handle(new Request([
            'entity' => 'users',
            'query' => 'Example',
        ]));
    }

    private function createUniversity(string $name): University
    {
        return University::query()->create([
            'name' => $name,
            'country' => 'China',
            'website_url' => 'https://example.edu.cn',
            'is_active' => true,
        ]);
    }
}
