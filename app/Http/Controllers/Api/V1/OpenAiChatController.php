<?php

namespace App\Http\Controllers\Api\V1;

use App\Ai\Agents\ConfigurableAgent;
use App\Ai\Exceptions\AiExecutionException;
use App\Ai\Prompts\ChatPrompt;
use App\Http\Controllers\Controller;
use App\Services\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpenAiChatController extends Controller
{
    public function __invoke(Request $request, AiService $ai): JsonResponse
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:20'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:6000'],
        ]);

        if (config('ai.default') === 'openai' && blank(config('ai.providers.openai.key'))) {
            return response()->json(['success' => false, 'message' => 'OpenAI is not configured.'], 503);
        }

        $prompt = new ChatPrompt;
        $agent = new ConfigurableAgent(
            agentInstructions: $prompt->instructions(),
            maxOutputTokens: (int) config('scholarmatch_ai.chat.max_output_tokens', 1000),
        );
        $agent->withMessages($validated['messages']);

        try {
            $response = $ai->run($agent, $prompt->userPrompt());
        } catch (AiExecutionException) {
            return response()->json(['success' => false, 'message' => 'AI connection failed. Please retry.'], 502);
        }

        if (trim($response->text) === '') {
            return response()->json(['success' => false, 'message' => 'OpenAI returned an empty reply.'], 502);
        }

        return response()->json(['success' => true, 'data' => ['reply' => trim($response->text)]]);
    }
}
