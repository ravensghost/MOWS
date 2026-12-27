<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateThematicBindingCssRequest;
use App\Http\Requests\Admin\UploadThematicBindingRequest;
use App\Models\ThematicBinding;
use App\Services\ThematicBindingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Manages Thematic Bindings (Skins), delegating CSS token compilation and
 * skin package operations to ThematicBindingService.
 */
class ThematicBindingController extends Controller
{
    public function __construct(
        private readonly ThematicBindingService $thematicBindingService
    ) {}

    /**
     * Display the Thematic Bindings & Skin Engine manager.
     */
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $systemBook = $this->loadSystemBook('/admin/thematic-bindings');
        $skins = ThematicBinding::orderBy('binding_title')->get();
        $defaultSkin = $this->thematicBindingService->getDefaultSkin();
        $editorPayload = $this->thematicBindingService->buildEditorPayload($defaultSkin);

        return view('admin.thematic_bindings', array_merge(
            compact('skins', 'defaultSkin', 'systemBook'),
            $editorPayload
        ));
    }

    /**
     * Compile and save active skin CSS variables and custom head injection
     * with optimistic concurrency protection.
     */
    public function updateCss(UpdateThematicBindingCssRequest $request): JsonResponse|RedirectResponse
    {
        $defaultSkin = ThematicBinding::where('is_global_default', 1)->first();

        if (! $defaultSkin) {
            return $this->jsonError(
                lexicon('msg_ThematicBindings_NoDefaultSkin', 'No active global default skin found.'),
                422
            );
        }

        if ($conflict = $this->checkOptimisticConcurrency($request, $defaultSkin)) {
            return $conflict;
        }

        $validated = $request->validated();

        $updatedSkin = $this->thematicBindingService->saveActiveSkinCss(
            $defaultSkin,
            (array) ($validated['theme_vars'] ?? []),
            $validated['custom_head_injection'] ?? null
        );

        $message = lexicon('msg_ThematicBindings_CssUpdated', 'Visual theme settings updated successfully.');

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonSuccess($message, $updatedSkin);
        }

        return redirect('/admin/thematic-bindings')->with('status', $message);
    }

    /**
     * Upload, sanitise, and register a Skin ZIP package.
     */
    public function upload(UploadThematicBindingRequest $request): JsonResponse|RedirectResponse
    {
        try {
            $model = $this->thematicBindingService->uploadSkinPackage($request->file('skin_package'));
        } catch (ValidationException $e) {
            $errorMessage = $e->validator->errors()->first()
                ?: lexicon('msg_Security_InvalidSvg', 'The uploaded skin package contains a malformed or unsafe SVG file and was rejected.');

            if ($request->ajax() || $request->wantsJson()) {
                return $this->jsonError($errorMessage, 422);
            }

            return back()->with('error', $errorMessage);
        } catch (RuntimeException $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return $this->jsonError($e->getMessage(), 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $message = lexicon('msg_ThematicBindings_SkinUploaded', 'Skin package uploaded and installed successfully.');

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonSuccess($message, $model);
        }

        return redirect('/admin/thematic-bindings')->with('status', $message);
    }

    /**
     * Set the selected skin as the site-wide global default.
     */
    public function activate(Request $request, ThematicBinding $thematicBinding): JsonResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $activated = $this->thematicBindingService->activateSkin($thematicBinding);
        $message = lexicon('msg_ThematicBindings_SkinActivated', 'Skin is now the global default.')." ({$activated->binding_title})";

        if ($request->ajax() || $request->wantsJson()) {
            return $this->jsonSuccess($message, $activated);
        }

        return redirect('/admin/thematic-bindings')->with('status', $message);
    }

    /**
     * Export a skin directory as a downloadable ZIP archive.
     */
    public function export(ThematicBinding $thematicBinding): BinaryFileResponse|RedirectResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_themes'],
            'msg_ThematicBindings_Unauthorised',
            'Unauthorised access to the Theme & Skin Engine.'
        );

        $zipFilePath = $this->thematicBindingService->exportSkinPackage($thematicBinding);

        if ($zipFilePath === null) {
            return back()->with('error', lexicon('msg_ThematicBindings_DirNotFound', 'Skin directory not found on the server.'));
        }

        return response()->download($zipFilePath)->deleteFileAfterSend(true);
    }
}
