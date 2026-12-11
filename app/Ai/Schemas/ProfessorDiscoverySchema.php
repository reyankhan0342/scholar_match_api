<?php

namespace App\Ai\Schemas;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

class ProfessorDiscoverySchema
{
    /**
     * @return array<string, Type>
     */
    public static function definition(JsonSchema $schema): array
    {
        return [
            'professors' => $schema->array()
                ->items($schema->object([
                    'name' => $schema->string()->required(),
                    'title' => $schema->string()->required(),
                    'department' => $schema->string()->required(),
                    'research_areas' => $schema->array()
                        ->items($schema->string())
                        ->max(10)
                        ->required(),
                    'match_score' => $schema->integer()->min(0)->max(100)->required(),
                    'match_reason' => $schema->string()->required(),
                    'official_profile_url' => $schema->string()->required(),
                    'email' => $schema->string()->nullable()->required(),
                    'verification_note' => $schema->string()->required(),
                    'sources' => $schema->array()
                        ->items($schema->string())
                        ->max(5)
                        ->required(),
                ])->withoutAdditionalProperties())
                ->max(8)
                ->required(),
            'coverage_note' => $schema->string()->required(),
        ];
    }
}
