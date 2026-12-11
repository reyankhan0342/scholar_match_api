<?php

namespace App\Ai\Agents;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\HasStructuredOutput;

#[MaxSteps(6)]
class StructuredConfigurableAgent extends ConfigurableAgent implements HasStructuredOutput
{
    /**
     * @param  Closure(JsonSchema): array<string, Type>  $outputSchema
     */
    public function __construct(
        string $instructions,
        array $tools,
        private readonly Closure $outputSchema,
        ?int $maxOutputTokens = null,
    ) {
        parent::__construct($instructions, $tools, $maxOutputTokens);
    }

    public function schema(JsonSchema $schema): array
    {
        return ($this->outputSchema)($schema);
    }

    public function maxSteps(): int
    {
        return min(12, max(1, (int) config('scholarmatch_ai.max_steps', 6)));
    }
}
