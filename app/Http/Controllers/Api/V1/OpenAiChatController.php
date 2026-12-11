<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiChatController extends Controller
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:20'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:6000'],
        ]);

        $key = (string) config('scholarmatch_openai.key', '');
        $model = (string) config('scholarmatch_openai.model', 'gpt-4.1-mini');
        if ($key === '') {
            return response()->json(['success' => false, 'message' => 'OpenAI is not configured.'], 503);
        }

        try {
            $result = Http::withToken($key)->acceptJson()
                ->connectTimeout(15)->timeout(100)
                ->post('https://api.openai.com/v1/responses', [
                    'model' => $model,
                    'instructions' => 'You are ScholarMatch AI. Help students with academic research, proposals, university selection and academic writing. Clearly state uncertainty; never invent professor identities, emails or admissions guarantees. Do not claim current web verification unless you actually searched.',
                    'input' => $validated['messages'],
                    'store' => false,
                    'max_output_tokens' => 1000,
                ]);
        } catch (\Throwable $e) {
            Log::warning('ScholarMatch chat OpenAI connection problem', ['exception_type' => get_class($e)]);
            return response()->json(['success' => false, 'message' => 'AI connection failed. Please retry.'], 502);
        }

        if (!$result->successful()) {
            $status = $result->status();
            Log::warning('ScholarMatch chat OpenAI failure', [
                'status' => $status,
                'error_code' => $result->json('error.code'),
            ]);
            $message = match ($status) {
                401 => 'OpenAI server key is invalid.',
                403 => 'OpenAI API access denied.',
                429 => 'OpenAI quota or billing limit reached.',
                default => 'OpenAI request failed (HTTP '.$status.').',
            };
            return response()->json(['success' => false, 'message' => $message], 502);
        }

        $text = '';
        foreach (($result->json('output') ?? []) as $item) {
            if (($item['type'] ?? '') !== 'message') continue;
            foreach (($item['content'] ?? []) as $block) {
                if (($block['type'] ?? '') === 'output_text') $text .= (string) ($block['text'] ?? '');
            }
        }
        if (trim($text) === '') {
            return response()->json(['success' => false, 'message' => 'OpenAI returned an empty reply.'], 502);
        }
        return response()->json(['success' => true, 'data' => ['reply' => trim($text)]]);
    }
}
