<?php

namespace Tests\Feature\Http\Controllers\Api\V1;

use App\Ai\Agents\ConfigurableAgent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Prompts\AgentPrompt;
use Tests\TestCase;

class OpenAiChatControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_existing_chat_response_contract_via_the_ai_sdk(): void
    {
        $this->app['config']->set('ai.default', 'openai');
        $this->app['config']->set('ai.providers.openai.key', 'test-key');
        $this->app['config']->set('ai.providers.openai.models.text.default', 'test-model');
        $user = User::factory()->create();

        ConfigurableAgent::fake(['Here is a research proposal outline.']);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/ai/chat', [
            'messages' => [
                ['role' => 'user', 'content' => 'Help outline my proposal.'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.reply', 'Here is a research proposal outline.');

        ConfigurableAgent::assertPrompted(function (AgentPrompt $prompt): bool {
            return $prompt->prompt === 'Respond to the latest user message in the conversation.'
                && count($prompt->messages) === 1;
        });
    }

    public function test_returns_503_when_the_openai_provider_is_not_configured(): void
    {
        $this->app['config']->set('ai.default', 'openai');
        $this->app['config']->set('ai.providers.openai.key', null);
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/ai/chat', [
            'messages' => [
                ['role' => 'user', 'content' => 'Help outline my proposal.'],
            ],
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'OpenAI is not configured.');

        ConfigurableAgent::assertNeverPrompted();
    }
}
