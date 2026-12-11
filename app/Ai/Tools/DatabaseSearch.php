<?php

namespace App\Ai\Tools;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DatabaseSearch implements Tool
{
    private const array SUPPORTED_ENTITIES = ['universities'];

    public function __construct(
        private readonly int $userId,
        private readonly int $universityId,
    ) {}

    public function description(): Stringable|string
    {
        return 'Search the active university record selected for this authenticated request. '
            .'Only the selected record and public university fields are available.';
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Request $request): Stringable|string
    {
        $arguments = $request->validate([
            'entity' => ['required', 'string', 'in:'.implode(',', self::SUPPORTED_ENTITIES)],
            'query' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:5'],
        ]);

        if ($this->userId < 1 || ! User::query()->whereKey($this->userId)->exists()) {
            throw new AuthorizationException('An authenticated user is required for database search.');
        }

        return json_encode([
            'results' => $this->searchUniversities(
                $arguments['query'],
                min(
                    (int) ($arguments['limit'] ?? 3),
                    min(5, max(1, (int) config('scholarmatch_ai.database_search.max_results', 5))),
                ),
            ),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'entity' => $schema->string()
                ->description('The allowlisted application entity to search.')
                ->enum(self::SUPPORTED_ENTITIES)
                ->required(),
            'query' => $schema->string()
                ->description('A short name or country term for the selected university.')
                ->min(2)
                ->max(100)
                ->required(),
            'limit' => $schema->integer()
                ->description('Maximum number of records to return; capped at five.')
                ->min(1)
                ->max(5),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchUniversities(string $searchTerm, int $limit): array
    {
        if ($this->universityId < 1) {
            return [];
        }

        if (Schema::hasTable('manual_universities')) {
            $table = 'manual_universities';
            $websiteColumn = 'official_website';
        } elseif (Schema::hasTable('universities')) {
            $table = 'universities';
            $websiteColumn = 'website_url';
        } else {
            return [];
        }

        $websiteColumnExists = Schema::hasColumn($table, $websiteColumn);
        $columns = ['id', 'name', 'country'];

        if ($websiteColumnExists) {
            $columns[] = $websiteColumn;
        }

        $records = DB::table($table)
            ->select($columns)
            ->where('id', $this->universityId)
            ->where('is_active', true)
            ->where(function ($query) use ($searchTerm): void {
                $query->where('name', 'like', '%'.$searchTerm.'%')
                    ->orWhere('country', 'like', '%'.$searchTerm.'%');
            })
            ->limit($limit)
            ->get();

        return $records->map(function (object $record) use ($websiteColumn, $websiteColumnExists): array {
            $university = [
                'id' => $record->id,
                'name' => $record->name,
                'country' => $record->country,
            ];

            if ($websiteColumnExists) {
                $university['website_url'] = $record->{$websiteColumn};
            }

            return $university;
        })->all();
    }
}
