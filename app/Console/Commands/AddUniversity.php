<?php

namespace App\Console\Commands;

use App\Models\University;
use Illuminate\Console\Command;

class AddUniversity extends Command
{
    protected $signature = 'university:add {name? : Full official name}';
    protected $description = 'Manually add a university to ScholarMatch';

    public function handle(): int
    {
        $name = trim((string) ($this->argument('name') ?: $this->ask('University name')));
        if ($name === '' || mb_strlen($name) > 255) {
            $this->error('University name is required and must be 255 characters or less.');
            return self::FAILURE;
        }

        if (University::where('name', $name)->exists()) {
            $this->warn('This university already exists.');
            return self::SUCCESS;
        }

        $country = trim((string) ($this->ask('Country', 'China')));
        $city = trim((string) ($this->ask('City (optional)', '') ?? ''));
        $shortName = trim((string) ($this->ask('Short name (optional)', '') ?? ''));
        $website = trim((string) ($this->ask('Official website URL (optional)', '') ?? ''));

        if ($country === '' || mb_strlen($country) > 100 || mb_strlen($city) > 100 || mb_strlen($shortName) > 30 || mb_strlen($website) > 500) {
            $this->error('A field exceeds its allowed length.');
            return self::FAILURE;
        }

        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['https', 'http'], true))) {
            $this->error('Website must be a valid http(s) URL.');
            return self::FAILURE;
        }

        $university = University::create([
            'name' => $name,
            'country' => $country,
            'city' => $city ?: null,
            'short_name' => $shortName ?: null,
            'website_url' => $website ?: null,
            'is_active' => true,
        ]);

        $this->info("Added university #{$university->id}: {$university->name}");
        return self::SUCCESS;
    }
}
