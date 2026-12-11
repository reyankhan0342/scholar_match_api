<?php

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Stringable;

class ConfigurableAgent implements Agent, HasTools
{
    use Promptable;

    /**
     * @param  list<Agent|Tool|ProviderTool>  $tools
     */
    public function __construct(
        private readonly string $agentInstructions,
        private readonly array $agentTools = [],
        private readonly ?int $maxOutputTokens = null,
    ) {}

    public function instructions(): Stringable|string
    {
        return $this->agentInstructions;
    }

    /**
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return $this->agentTools;
    }

    public function maxTokens(): ?int
    {
        return $this->maxOutputTokens === null
            ? null
            : min(10000, max(1, $this->maxOutputTokens));
    }
}
