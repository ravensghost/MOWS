<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Configuration;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Serves public read-only Engine version and Satellite Directory telemetry endpoints.
 */
class EngineApiController extends Controller
{
    public function version(): JsonResponse
    {
        return $this->jsonSuccess('MOWS Engine version retrieved.', [
            'engine' => 'MOWS Engine',
            'version' => config('app.version', '1.0.0'),
            'release_notes' => url('/'),
            'documentation_at' => now()->toIso8601String(),
        ]);
    }

    public function telemetry(): JsonResponse
    {
        $configs = Configuration::whereIn('configuration_token', [
            'unit_designation',
            'unit_class',
            'era_setting',
            'continuity_timeline',
            'ai_policy_rating',
            'game_setting',
        ])->pluck('configuration_payload', 'configuration_token');

        // [FUTURE: Track 2 | rpg_simming] Delegate active persona telemetry count via PackBridgeService.
        $activePersonae = Schema::hasTable('personae')
            ? DB::table('personae')->where('persona_status', 'active')->count()
            : 0;

        return $this->jsonSuccess('Satellite telemetry retrieved.', [
            'unit_designation' => $configs['unit_designation'] ?? config('app.name', 'MOWS Unit'),
            'unit_class' => $configs['unit_class'] ?? 'Standard',
            'era_setting' => $configs['era_setting'] ?? ($configs['game_setting'] ?? 'Custom'),
            'continuity_timeline' => $configs['continuity_timeline'] ?? 'Prime',
            'ai_rating' => $configs['ai_policy_rating'] ?? (function_exists('rsv_rating') ? rsv_rating() : '0-0-0'),
            'active_personae' => $activePersonae,
        ]);
    }
}
