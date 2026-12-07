<?php

namespace App\Console\Commands;

use App\Models\University;
use Illuminate\Console\Command;

class ListUniversities extends Command
{
    protected $signature = 'university:list {--all : Include inactive universities}';
    protected $description = 'List manually managed universities';

    public function handle(): int
    {
        $query = University::query();
        if (!$this->option('all')) {
            $query->where('is_active', true);
        }

        $this->table(
            ['ID', 'University', 'Country', 'City', 'Active'],
            $query->orderBy('name')->get()->map(fn (University $u) => [
                $u->id, $u->name, $u->country, $u->city ?? '-', $u->is_active ? 'Yes' : 'No',
            ])->all()
        );

        return self::SUCCESS;
    }
}
