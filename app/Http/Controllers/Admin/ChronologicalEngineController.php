<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Manages CRUD operations for in-universe Chronological Engines
 * and invalidates the active_time_system cache on mutation.
 */
class ChronologicalEngineController extends Controller
{
    /**
     * Create a new chronological engine and bust the active time system cache.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Settings_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $validated = $this->validateEngine($request);
        $chronologicalEngine = ChronologicalEngine::create($validated);

        $this->forgetCaches('active_time_system');

        return $this->jsonSuccess(
            lexicon('msg_TimeSystem_Created', 'Chronological engine created successfully.'),
            $chronologicalEngine
        );
    }

    /**
     * Update an existing chronological engine and bust the active time system cache.
     */
    public function update(Request $request, ChronologicalEngine $chronologicalEngine): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Settings_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $validated = $this->validateEngine($request);
        $chronologicalEngine->update($validated);

        $this->forgetCaches('active_time_system');

        return $this->jsonSuccess(
            lexicon('msg_TimeSystem_Updated', 'Chronological engine updated successfully.'),
            $chronologicalEngine
        );
    }

    /**
     * Delete a chronological engine and bust the active time system cache.
     */
    public function destroy(ChronologicalEngine $chronologicalEngine): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_configurations', 'manage_settings', 'access_admin', 'access-admin'],
            'msg_Settings_Unauthorised',
            'Unauthorised access to Global Configurations.'
        );

        $model = $chronologicalEngine;
        $chronologicalEngine->delete();

        $this->forgetCaches('active_time_system');

        return $this->jsonSuccess(
            lexicon('msg_TimeSystem_Deleted', 'Chronological engine deleted successfully.'),
            $model
        );
    }

    /**
     * Validate a Chronological Engine creation or update payload.
     *
     * @return array<string, mixed>
     */
    private function validateEngine(Request $request): array
    {
        return $request->validate([
            'engine_title' => 'required|string|max:255',
            'calculation_algorithm' => 'required|in:real_world,fractional,offset',
            'date_prefix' => 'nullable|string|max:255',
            'date_suffix' => 'nullable|string|max:255',
            'base_earth_year' => 'nullable|integer',
            'base_earth_modifier' => 'nullable|integer',
            'base_system_value' => 'nullable|integer',
            'temporal_multiplier' => 'nullable|numeric',
        ]);
    }
}
