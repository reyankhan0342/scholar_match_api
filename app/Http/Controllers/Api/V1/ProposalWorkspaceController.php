<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StudentResearchProposal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Manage only the authenticated student's own research proposals. */
class ProposalWorkspaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $proposals = StudentResearchProposal::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->get()
            ->each(fn (StudentResearchProposal $proposal) => $proposal->makeHidden('ai_prompt'));
        return response()->json([
            'success' => true,
            'message' => 'Saved research proposals retrieved.',
            'data' => ['proposals' => $proposals],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $attributes = $request->validate($this->rules(true));
        $proposal = new StudentResearchProposal();
        $proposal->forceFill($attributes + [
            'user_id' => $request->user()->id,
            'status' => $attributes['status'] ?? 'draft',
        ])->save();
        return response()->json([
            'success' => true,
            'message' => 'Research proposal saved.',
            'data' => ['proposal' => $proposal->fresh()->makeHidden('ai_prompt')],
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $proposal = $this->owned($request, $id);
        $attributes = $request->validate($this->rules(false));
        $proposal->forceFill($attributes)->save();
        return response()->json([
            'success' => true,
            'message' => 'Research proposal updated.',
            'data' => ['proposal' => $proposal->fresh()->makeHidden('ai_prompt')],
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $proposal = $this->owned($request, $id);
        $filePath = $proposal->document_file_path;
        $proposal->delete();
        if (is_string($filePath) && $filePath !== '') {
            Storage::disk('local')->delete($filePath);
        }
        return response()->json([
            'success' => true,
            'message' => 'Research proposal deleted.',
            'data' => ['deleted' => true],
        ]);
    }

    private function owned(Request $request, int $id): StudentResearchProposal
    {
        return StudentResearchProposal::query()
            ->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function rules(bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'abstract' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'research_field' => ['sometimes', 'nullable', 'string', 'max:255'],
            'keywords' => ['sometimes', 'nullable', 'array', 'max:25'],
            'keywords.*' => ['string', 'min:2', 'max:100'],
            'research_objectives' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'research_methodology' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'expected_outcomes' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'target_degree' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::in(['draft', 'ready', 'archived'])],
            // Ignore legacy Flutter ai_prompt input; the system prompt is server-controlled.
            'ai_prompt' => ['exclude'],
            // All ownership/document fields are backend-managed.
            'user_id' => ['prohibited'],
            'document_file_path' => ['prohibited'],
        ];
    }
}
