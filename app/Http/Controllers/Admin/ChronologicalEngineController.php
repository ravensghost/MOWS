<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChronologicalEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ChronologicalEngineController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('manage_configurations'),
            403,
            lexicon('msg_Settings_Unauthorised', 'Unauthorised access to Global Settings.')
        );

        $validated = $request->validate([
            'engine_title'          => 'required|string|max:255',
            'calculation_algorithm' => 'required|in:real_world,fractional,offset',
            'date_prefix'           => 'nullable|string|max:255',
            'date_suffix'           => 'nullable|string|max:255',
            'base_earth_year'       => 'nullable|integer',
            'base_earth_modifier'   => 'nullable|integer',
            'base_system_value'     => 'nullable|integer',
            'temporal_multiplier'   => 'nullable|numeric',
        ]);

        $chronologicalEngine = ChronologicalEngine::create($validated);
        Cache::forget('active_time_system');

        return response()->json([
            'status'   => 'success',
            'message'  => lexicon('msg_TimeSystem_Created', 'Chronological engine created successfully.'),
            'data'     => $chronologicalEngine,
            'redirect' => null,
        ], 200);
    }

    public function update(Request $request, ChronologicalEngine $chronologicalEngine): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('manage_configurations'),
            403,
            lexicon('msg_Settings_Unauthorised', 'Unauthorised access to Global Settings.')
        );

        $validated = $request->validate([
            'engine_title'          => 'required|string|max:255',
            'calculation_algorithm' => 'required|in:real_world,fractional,offset',
            'date_prefix'           => 'nullable|string|max:255',
            'date_suffix'           => 'nullable|string|max:255',
            'base_earth_year'       => 'nullable|integer',
            'base_earth_modifier'   => 'nullable|integer',
            'base_system_value'     => 'nullable|integer',
            'temporal_multiplier'   => 'nullable|numeric',
        ]);

        $chronologicalEngine->update($validated);
        Cache::forget('active_time_system');

        return response()->json([
            'status'   => 'success',
            'message'  => lexicon('msg_TimeSystem_Updated', 'Chronological engine updated successfully.'),
            'data'     => $chronologicalEngine,
            'redirect' => null,
        ], 200);
    }

    public function destroy(ChronologicalEngine $chronologicalEngine): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('manage_configurations'),
            403,
            lexicon('msg_Settings_Unauthorised', 'Unauthorised access to Global Settings.')
        );

        $chronologicalEngine->delete();
        Cache::forget('active_time_system');

        return response()->json([
            'status'   => 'success',
            'message'  => lexicon('msg_TimeSystem_Deleted', 'Chronological engine deleted successfully.'),
            'data'     => $chronologicalEngine,
            'redirect' => null,
        ], 200);
    }
}