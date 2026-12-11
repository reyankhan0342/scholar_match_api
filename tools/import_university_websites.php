<?php

declare(strict_types=1);

// Run from ScholarMatch Laravel project root:
// php tools/import_university_websites.php universities-websites-reviewed.csv
// php tools/import_university_websites.php universities-websites-reviewed.csv --apply
// php tools/import_university_websites.php universities-websites-reviewed.csv --apply --include-unverified

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$csvPath = $argv[1] ?? '';
$apply = in_array('--apply', $argv, true);
$includeUnverified = in_array('--include-unverified', $argv, true);

if ($csvPath === '' || ! is_file($csvPath)) {
    fwrite(STDERR, "Usage: php tools/import_university_websites.php universities-websites-reviewed.csv [--apply] [--include-unverified]\n");
    exit(1);
}

$handle = fopen($csvPath, 'rb');
if ($handle === false) {
    throw new RuntimeException('Cannot open input CSV.');
}

$header = fgetcsv($handle, 0, ',', '"', '');
if (! is_array($header)) {
    throw new RuntimeException('CSV has no header.');
}
$header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
$required = ['id', 'name', 'country', 'website_url', 'verification_status'];
if (array_diff($required, $header)) {
    throw new RuntimeException('CSV is missing required columns: '.implode(', ', array_diff($required, $header)));
}
$indices = array_flip($header);
$seen = [];
$counts = ['rows' => 0, 'would_update' => 0, 'updated' => 0, 'skipped_existing' => 0, 'skipped_unverified' => 0, 'skipped_mismatch' => 0, 'invalid_url' => 0];

DB::beginTransaction();
try {
    while (($fields = fgetcsv($handle, 0, ',', '"', '')) !== false) {
        if ($fields === [null]) continue;
        $counts['rows']++;
        $read = fn (string $key): string => trim((string) ($fields[$indices[$key]] ?? ''));
        $id = filter_var($read('id'), FILTER_VALIDATE_INT);
        $name = $read('name');
        $country = $read('country');
        $url = $read('website_url');
        $status = $read('verification_status');

        if ($id === false || $id < 1 || isset($seen[$id])) {
            throw new RuntimeException("Invalid or duplicate university ID on row {$counts['rows']}.");
        }
        $seen[$id] = true;

        $uni = DB::table('universities')->where('id', $id)->first();
        if (! $uni || $uni->name !== $name || $uni->country !== $country) {
            $counts['skipped_mismatch']++;
            echo "SKIP mismatch ID {$id}: {$name}\n";
            continue;
        }
        if (trim((string) ($uni->website_url ?? '')) !== '') {
            $counts['skipped_existing']++;
            continue;
        }
        if ($status !== 'reference_supported' && ! $includeUnverified) {
            $counts['skipped_unverified']++;
            continue;
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === ''
            || (! str_ends_with($host, '.edu.cn') && ! str_ends_with($host, '.ac.cn'))
            || isset($parts['user']) || isset($parts['pass'])) {
            $counts['invalid_url']++;
            echo "SKIP invalid URL ID {$id}: {$url}\n";
            continue;
        }
        $counts['would_update']++;
        echo ($apply ? 'UPDATE ' : 'PREVIEW ')."{$id}: {$name} => {$url} ({$status})\n";
        if ($apply) {
            DB::table('universities')->where('id', $id)->update(['website_url' => $url, 'updated_at' => now()]);
            $counts['updated']++;
        }
    }
    if ($apply) DB::commit(); else DB::rollBack();
} catch (Throwable $e) {
    DB::rollBack();
    throw $e;
} finally {
    fclose($handle);
}

echo "\nMode: ".($apply ? 'APPLY' : 'DRY RUN').PHP_EOL;
echo json_encode($counts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
if (! $includeUnverified) echo "Unverified candidates intentionally skipped. Use --include-unverified only after reviewing the CSV.\n";
