<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ProfessorAiDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfessorMatchingController extends Controller
{
    public function discover(
        Request $request,
        int $university,
        ProfessorAiDiscoveryService $service
    ): JsonResponse {
        // Mandatory: NEVER run a match without an explicit saved proposal.
        $validated = $request->validate([
            'proposal_id' => ['required', 'integer', 'min:1'],
        ]);

        // The current Flutter Home uses manual_universities. Older project
        // installations used universities. Never match an unrelated ID.
        if (Schema::hasTable('manual_universities')) {
            $row = DB::table('manual_universities')
                ->where('id', $university)->where('is_active', true)
                ->first(['id', 'name', 'country', 'official_website']);
            $universityInfo = $row ? [
                'id' => $row->id,
                'name' => $row->name,
                'country' => $row->country,
                'website_url' => $row->official_website,
            ] : null;
        } else {
            $row = DB::table('universities')->where('id', $university)
                ->where('is_active', true)
                ->first(['id', 'name', 'country', 'website_url']);
            $universityInfo = $row ? (array) $row : null;
        }
        if (!$universityInfo) {
            return response()->json(['success' => false, 'message' => 'University not found.'], 404);
        }

        try {
            $result = $service->discover(
                (int) $request->user()->id,
                $universityInfo,
                (int) $validated['proposal_id']
            );
            return response()->json([
                'success' => true,
                'message' => 'Proposal-based professor search completed. Results are not stored in the database.',
                'data' => $result,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            // Never log full proposal text or secret API request data.
            $message = $e->getMessage();
            $status = match (true) {
                str_contains($message, 'does not exist') => 404,
                str_contains($message, 'Research proposal') => 422,
                str_contains($message, 'rate limit'),
                str_contains($message, 'credits exhausted') => 429,
                default => 503,
            };
            return response()->json(['success' => false, 'message' => $message], $status);
        } catch (Throwable $e) {
            report(new RuntimeException('ScholarMatch professor matching failed: '.$e::class));
            return response()->json([
                'success' => false,
                'message' => 'Research matching could not be completed. Check Laravel logs and retry.',
            ], 503);
        }
    }
}
