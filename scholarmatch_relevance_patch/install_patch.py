from pathlib import Path
import shutil

root = Path.cwd()
files = [
    ('app/Services/ProposalResearchRelevanceFilter.php', 'app/Services/ProposalResearchRelevanceFilter.php'),
    ('tests/Unit/ProposalResearchRelevanceFilterTest.php', 'tests/Unit/ProposalResearchRelevanceFilterTest.php'),
]
for source, dest in files:
    src = Path(__file__).resolve().parent / source
    target = root / dest
    target.parent.mkdir(parents=True, exist_ok=True)
    if target.exists():
        raise SystemExit(f'STOP: {target} already exists. No overwrite performed.')
    shutil.copy2(src, target)
    print(f'Created: {dest}')

service = root / 'app/Services/ProfessorAiDiscoveryService.php'
config = root / 'config/scholarmatch_ai.php'
controller_test = root / 'tests/Feature/Http/Controllers/Api/V1/ProfessorMatchingControllerTest.php'
if not service.is_file() or not config.is_file() or not controller_test.is_file():
    raise SystemExit('STOP: Run from Laravel project root.')

s = service.read_text(encoding='utf-8')
marker = "        return [\n            'university' => ["
assert s.count(marker) == 1, 'Service insertion point was not found exactly once'
s2 = s.replace(marker, """        // Proposal-only topical relevance is independent from official-page verification.
        if ((bool) config('scholarmatch_ai.professor_matching.enforce_relevance', false)) {
            $professors = app(ProposalResearchRelevanceFilter::class)->filter($professors, $proposalData);
        }

""" + marker, 1)

c = config.read_text(encoding='utf-8')
marker2 = "        'verify_live_profiles' => (bool) env('AI_VERIFY_LIVE_PROFESSOR_PAGES', false),"
assert c.count(marker2) == 1, 'Config insertion point was not found exactly once'
c2 = c.replace(marker2, marker2 + "\n        'enforce_relevance' => (bool) env('AI_ENFORCE_PROPOSAL_RELEVANCE', false),", 1)

t = controller_test.read_text(encoding='utf-8')
existing_test_setting = '        config()->set("scholarmatch_ai.professor_matching.verify_live_profiles", false);'
assert t.count(existing_test_setting) == 1, 'Expected fake-response controller test setup not found'
t2 = t.replace(existing_test_setting, existing_test_setting + '\n        config()->set("scholarmatch_ai.professor_matching.enforce_relevance", false);', 1)

shutil.copy2(service, str(service) + '.before-relevance-patch')
shutil.copy2(config, str(config) + '.before-relevance-patch')
service.write_text(s2, encoding='utf-8')
config.write_text(c2, encoding='utf-8')
shutil.copy2(controller_test, str(controller_test) + '.before-relevance-patch')
controller_test.write_text(t2, encoding='utf-8')
print('SUCCESS: Proposal relevance filter installed (disabled until explicitly enabled in .env).')
