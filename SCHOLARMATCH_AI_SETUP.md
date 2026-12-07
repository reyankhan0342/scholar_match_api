# ScholarMatch AI Matching Test Setup (Laravel 13 + Flutter)

## Implemented in this update

- Login / existing email OTP and Sanctum preserved.
- Four-step simple student onboarding: personal background, education, PDF CV, and research proposal.
- Backend profile-readiness gate and optional AI consent stored per user.
- Full academic background, profile, research proposal fields and real CV PDF used as Gemini analysis inputs (if consented).
- OpenAlex publications -> evidence-backed Chinese university and associated researcher shortlist.
- Gemini evaluates candidate fit with student profile. Scores are research-fit estimates, **not** admission probabilities.
- Home automatic recommendations after consent; Explore manual university search remains available.
- Researcher card opens editable AI email composer, with student From address and AI-filled subject + body. **To must be a verified email supplied by the user**, OpenAlex authors are not a verified professor email directory.
- Save draft to Laravel Outreach, optionally attach CV later. Existing Gmail OAuth sending remains separate and requires explicit user action and working OAuth.
- Removed unrelated certificates/publications/experience cards from the new dashboard. Legacy APIs/tables are intentionally preserved, no data loss.

## Important privacy point

AI matches are disabled until the user enables consent. When enabled, the Laravel server sends their personal/academic profile, CV PDF, and PDF research proposal (if uploaded) to Google Gemini. Data processing on free-tier Gemini may differ from paid terms. Do not enable for sensitive materials without understanding provider terms. The student can revoke AI analysis in Profile tab.

Only public *research keywords* are used in OpenAlex search, not private CV text. APIs require Sanctum authentication and have throttle limits. The Gemini API key is held in Laravel `.env` only, never in Flutter.

## Backend, step by step

1. **Back up your existing MySQL database and `.env`**.
2. Extract `ScholarMatch_AI_Laravel_Source.zip` to a new folder, or copy files over your existing `scholar_match_api` after backing up. It intentionally excludes `.env`, private tokens, `.git` and `vendor`.
3. Keep your existing `.env` (do not copy any `.env` from ZIP), and add:

   ```env
   SCHOLARMATCH_AI_PROVIDER=gemini
   GEMINI_API_KEY=YOUR_GOOGLE_AI_STUDIO_API_KEY
   GEMINI_MODEL=gemini-2.5-flash
   OPENALEX_API_KEY=YOUR_OPTIONAL_FREE_OPENALEX_API_KEY
   ```

   Create a Gemini Developer API key from https://aistudio.google.com/apikey. Model/free-tier eligibility and quotas may vary. Get an OpenAlex key via https://openalex.org/settings/api; without a key, its anonymous quota is shared by IP. Replace the model string in `.env` if your key cannot access the default model.
4. On your Windows Git Bash, in `~/Documents/scholar_match_api`:

   ```bash
   /c/php84/php.exe artisan config:clear
   /c/php84/php.exe artisan migrate
   /c/php84/php.exe artisan route:list --path=api/v1/ai
   /c/php84/php.exe artisan serve
   ```

   If using a fresh folder, run `composer install` first using PHP 8.4. `migrate` adds consent and allows drafts without verified professor emails; it does not wipe existing data. Do not run `migrate:fresh`.
5. Useful routes:

   - `GET /api/v1/ai/readiness` (user profile steps, consent and AI configured)
   - `POST /api/v1/ai/consent` JSON `{ "consent": true }` (authenticated)
   - `POST /api/v1/ai/matches` (authenticated, profile complete, consent required)
   - `POST /api/v1/ai/email-draft` JSON `{ "professor_name": "...", "researcher_id": "A...", "university_name": "...", "university_id": "I...", "consent": true }` (authenticated)

## Flutter on TECNO KJ5

1. Extract `ScholarMatch_AI_Flutter_Source.zip` to `~/Documents/scholar_match_app` (back up first). The ZIP excludes `build/`, `.dart_tool/`, Android SDK caches and private signing keys.
2. In Git Bash:

   ```bash
   cd ~/Documents/scholar_match_app
   flutter pub get
   flutter analyze
   "/c/Users/DELL/AppData/Local/Android/Sdk/platform-tools/adb.exe" -s 111503745P003339 reverse tcp:8000 tcp:8000
   flutter run -d 111503745P003339 --dart-define=SCHOLARMATCH_API_BASE_URL=http://127.0.0.1:8000
   ```

3. Login and enter OTP. Setup wizard will request personal details -> academic background -> CV PDF -> research proposal. All sections are saved to the existing Laravel APIs.
4. In the final setup screen, explicitly enable Gemini AI matching if you agree. Dashboard will load matching results from real OpenAlex academic evidence.
5. Use Matches to review fit reasons and authors; tap AI email draft to generate an editable professional email. Save it to Outreach. Professor email address is intentionally blank until verified. Actual Gmail sending is not auto-triggered.

## Technical limits

- This is a testing MVP, not proof of admission or professor supervision. Ranking relevance is AI-generated, and should be independently checked.
- OpenAlex affiliation histories are not employment verification, nor a source of professor email addresses.
- Gemini free quotas vary. The app returns a clear error for missing key, unsupported model or exhausted quota, not fake 'AI matches'.
- Candidate retrieval uses two research keyword searches (from your proposal, optional research profile, and academic field). Search quality depends on indexed publications.
- CV is analyzed as PDF inline content. Text fields from proposals are always sent, attached PDF proposals may also be sent. Word-format proposal attachments are not parsed into full text in this MVP.
- This update does not invent personal emails, send email automatically or guarantee inbox placement. You can manually verify a recipient address, edit the draft, connect Gmail OAuth, and use the preexisting Outreach send action if you choose.
- Source syntax and Laravel route registration were checked. Full Flutter compilation/device and live Gemini integration require your local SDK, API key and test account. In this build environment PHP unit test execution was blocked by missing PHP DOM/mbstring/XMLWriter extensions.
- If the ZIP ever contained real `.env` secrets, rotate exposed keys. Private `.env`, uploaded CVs, Gmail tokens, user database and signing files are intentionally omitted from the distributed source ZIPs.
