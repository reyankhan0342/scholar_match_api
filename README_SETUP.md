# ScholarMatch: 100 manual Chinese universities

All 100 names are copied from the user's provided list in its original order. Only name and China are populated initially. No fabricated city, URL, logo, scholarships or research information.

## 1. Copy files

Copy the files in this archive into the corresponding directories at the ROOT of your Laravel project (`.../scholar_match_api/scholar_match_api`). Keep existing app files; don't replace `routes/api.php` wholesale.

- `database/migrations/2026_12_02_150000_create_universities_table.php`
- `app/Models/University.php`
- `database/seeders/ChineseUniversitiesSeeder.php`
- `app/Http/Controllers/Api/V1/UniversityController.php`
- `app/Console/Commands/AddUniversity.php`
- `app/Console/Commands/ListUniversities.php`

## 2. Add routes manually

Append the contents of `routes/university_routes_snippet.php` to your EXISTING `routes/api.php`, outside any auth:sanctum group. Do not append duplicate route definitions if these URLs are already present.

## 3. Run commands in Laravel root (Git Bash; PHP >= 8.3)

```bash
php -v
php artisan migrate:status
php artisan migrate
php artisan db:seed --class=ChineseUniversitiesSeeder
php artisan tinker --execute='echo "Universities: ".DB::table("universities")->count().PHP_EOL;'
php artisan university:list
php artisan route:list --path=api/v1/universities
```

Expected new table count on empty table: 100. Seeder can be run again without adding duplicates.

## 4. Add another university manually

```bash
php artisan university:add "Example University"
```

Command will prompt for country, city, short name, and URL.

## 5. Test GET API

```bash
curl.exe -H 'Accept: application/json' 'http://127.0.0.1:8001/api/v1/universities?per_page=100'
curl.exe -H 'Accept: application/json' 'http://127.0.0.1:8001/api/v1/universities/1'
```

API returns `data` as a list for index and a single object for detail, with `pagination` on list. Flutter repository must map accordingly and paginate or request `per_page=100`.

## Safety

Do NOT run `migrate:fresh` or `db:wipe`; student and auth records must remain intact. The prior removed `scholar_universities` table stays deleted. Check if a `universities` table already exists before running migration. This ZIP is source code, not an action on your local database.
