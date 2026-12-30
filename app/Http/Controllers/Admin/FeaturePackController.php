<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InstalledPack;
use App\Services\FeaturePackLoaderService;
use App\Services\PackBridgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Throwable;

/**
 * Manages the Command Centre Feature Packs & Package Installer hub (/admin/feature-packs):
 * Ed25519-verified ZIP installation, enable/disable toggles with reverse dependency
 * checks, non-destructive uninstallation, and password-confirmed Purge Data.
 */
class FeaturePackController extends Controller
{
    public function __construct(
        protected FeaturePackLoaderService $loader,
        protected PackBridgeService $packBridge
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $this->authoriseAccess(
            ['manage_feature_packs', 'access_admin'],
            'msg_FeaturePacks_Unauthorised',
            'Unauthorised access to Feature Packs.'
        );

        $packs = InstalledPack::orderBy('pack_slug')->get();
        $bootFailures = $this->packBridge->bootFailures();
        $isSafeMode = filter_var(config('app.safe_mode', false), FILTER_VALIDATE_BOOLEAN);

        if ($request->wantsJson()) {
            return $this->jsonSuccess(
                lexicon('msg_FeaturePacks_Loaded', 'Installed Feature Packs retrieved.'),
                [
                    'packs' => $packs,
                    'boot_failures' => $bootFailures,
                    'safe_mode' => $isSafeMode,
                ]
            );
        }

        $systemBook = $this->loadSystemBook('/admin/feature-packs');

        return view('admin.feature_packs', compact('systemBook', 'packs', 'bootFailures', 'isSafeMode'));
    }

    public function install(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_feature_packs', 'access_admin'],
            'msg_FeaturePacks_Unauthorised',
            'Unauthorised access to Feature Packs.'
        );

        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:65536'],
        ]);

        $uploaded = $request->file('package');
        $realPath = $uploaded?->getRealPath();

        if (! is_string($realPath) || ! is_file($realPath)) {
            return $this->jsonError(lexicon('msg_FeaturePacks_InvalidArchive', 'Uploaded ZIP archive could not be read.'), 422);
        }

        try {
            $result = $this->loader->installFromZip($realPath, $request->user());

            return $this->jsonSuccess(
                lexicon('msg_FeaturePacks_Installed', "Feature Pack '{$result['pack']->pack_title}' installed successfully."),
                $result,
                null,
                201
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function toggle(Request $request, string $packSlug): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_feature_packs', 'access_admin'],
            'msg_FeaturePacks_Unauthorised',
            'Unauthorised access to Feature Packs.'
        );

        $enable = $request->boolean('is_enabled');
        $cascade = $request->boolean('cascade_dependents', false);

        try {
            $result = $this->loader->toggle($packSlug, $enable, $cascade, $request->user());

            return $this->jsonSuccess(
                $enable
                    ? lexicon('msg_FeaturePacks_Enabled', 'Feature Pack enabled.')
                    : lexicon('msg_FeaturePacks_Disabled', 'Feature Pack disabled.'),
                $result
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function uninstall(Request $request, string $packSlug): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_feature_packs', 'access_admin'],
            'msg_FeaturePacks_Unauthorised',
            'Unauthorised access to Feature Packs.'
        );

        $cascade = $request->boolean('cascade_dependents', false);

        try {
            $result = $this->loader->uninstall($packSlug, $cascade, $request->user());

            return $this->jsonSuccess(
                lexicon('msg_FeaturePacks_Uninstalled', 'Feature Pack uninstalled non-destructively (data preserved).'),
                $result
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }

    public function purgeData(Request $request, string $packSlug): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_feature_packs', 'access_admin'],
            'msg_FeaturePacks_Unauthorised',
            'Unauthorised access to Feature Packs.'
        );

        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();
        if (! $user || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
            return $this->jsonError(
                lexicon('msg_FeaturePacks_PasswordInvalid', 'Incorrect password. Permanent data purge was cancelled.'),
                422
            );
        }

        try {
            $result = $this->loader->purgeData($packSlug, $user);

            return $this->jsonSuccess(
                lexicon('msg_FeaturePacks_Purged', 'Feature Pack data and permissions permanently purged.'),
                $result
            );
        } catch (Throwable $e) {
            return $this->jsonError($e->getMessage(), 422);
        }
    }
}
