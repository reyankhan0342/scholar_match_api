<?php

namespace App\Http\Controllers\Api\V1;


use App\Http\Controllers\Controller;
use App\Models\StudentCv;
use App\Models\StudentEducation;
use App\Models\StudentProfile;
use App\Models\StudentResearchProfile;
use App\Models\StudentResearchProposal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyProfileController extends Controller
{
    /**
     * Get the authenticated student's complete profile.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userId = $user->id;

        // Personal information
        $personalProfile = StudentProfile::query()
            ->where('user_id', $userId)
            ->first();

        // Education history
        $educations = StudentEducation::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get();

        // Research interests and background
        $researchProfile = StudentResearchProfile::query()
            ->where('user_id', $userId)
            ->first();

        // Research proposals
        $researchProposals = StudentResearchProposal::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->get();

        // Uploaded CV
        $cv = StudentCv::query()
            ->where('user_id', $userId)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Complete student profile retrieved successfully.',

            'data' => [
                'account' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified' => $user->email_verified_at !== null,
                ],

                'personal_profile' => $this->safeRecord(
                    $personalProfile
                ),

                'educations' => $this->safeCollection(
                    $educations
                ),

                'research_profile' => $this->safeRecord(
                    $researchProfile
                ),

                'research_proposals' => $this->safeCollection(
                    $researchProposals
                ),

                'cv' => $this->safeRecord(
                    $cv
                ),

                'summary' => [
                    'has_personal_profile' => $personalProfile !== null,
                    'has_education' => $educations->isNotEmpty(),
                    'has_research_profile' => $researchProfile !== null,
                    'has_research_proposal' => $researchProposals->isNotEmpty(),
                    'has_cv' => $cv !== null,

                    'educations_count' => $educations->count(),

                    'research_proposals_count' => $researchProposals->count(),
                ],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Convert a model into a safe API response.
     */
    private function safeRecord(?Model $record): ?array
    {
        if ($record === null) {
            return null;
        }

        $data = $record->toArray();

        foreach (array_keys($data) as $key) {
            if (preg_match(
                '/(^|_)(password|token|secret|path)(_|$)/i',
                (string) $key
            )) {
                unset($data[$key]);
            }
        }

        return $data;
    }

    /**
     * Convert a model collection into a safe API response.
     */
    private function safeCollection(
        EloquentCollection $records
    ): array {
        return $records
            ->map(
                fn (Model $record) => $this->safeRecord($record)
            )
            ->values()
            ->all();
    }
}
