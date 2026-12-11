<?php

namespace App\Services;

use App\Ai\Exceptions\AiExecutionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

class AiService
{
    public function run(Agent $agent, string $prompt): AgentResponse
    {
        $provider = (string) config('ai.default', 'openai');
        $model = config("ai.providers.{$provider}.models.text.default");
        $timeout = min(300, max(5, (int) config('scholarmatch_ai.timeout', 100)));

        try {
            return $agent->prompt(
                $prompt,
                provider: $provider,
                model: is_string($model) && $model !== '' ? $model : null,
                timeout: $timeout,
            );
        } catch (Throwable $exception) {
            $context = [
                'provider' => $provider,
                'exception_type' => $exception::class,
            ];

            if ($exception instanceof RequestException) {
                $context['http_status'] = $exception->response->status();

                $error = $exception->response->json('error');
                if (is_array($error)) {
                    foreach (['type', 'code', 'param'] as $field) {
                        $value = $error[$field] ?? null;
                        if (is_string($value) && preg_match('/^[a-zA-Z0-9_.\[\]-]{1,120}$/D', $value)) {
                            $context['provider_error_'.$field] = $value;
                        }
                    }

                    $message = strtolower((string) ($error['message'] ?? ''));
                    $context['tool_error_hints'] = [
                    'unsupported' => str_contains($message, 'unsupported')
                        || str_contains($message, 'not supported'),
                    'web_search' => str_contains($message, 'web_search'),
                    'function_tool' => str_contains($message, 'function'),
                    'model' => str_contains($message, 'model'),
                    'filters' => str_contains($message, 'filter'),
                    'tool_type' => str_contains($message, 'tool type'),
                    'invalid_value' => str_contains($message, 'invalid value'),
                ];

                $context['provider_error_category'] = match (true) {
                        str_contains($message, 'schema'),
                        str_contains($message, 'response_format') => 'structured_output',
                        str_contains($message, 'web_search') => 'web_search',
                        str_contains($message, 'tool') => 'tool_configuration',
                        str_contains($message, 'model') => 'model_configuration',
                        default => 'unclassified',
                    };
                }
            }

            Log::warning('AI agent execution failed.', $context);

            throw new AiExecutionException($exception);
        }
        
    }
}
