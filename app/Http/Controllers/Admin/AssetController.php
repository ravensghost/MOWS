<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SvgSanitisationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Manages listing, MIME-validated uploading, SVG sanitisation, and deletion
 * of general site image assets in /public/images/general/.
 */
class AssetController extends Controller
{
    /**
     * List all images available in /public/images/general/.
     */
    public function index(): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_books', 'manage_themes', 'manage_pages', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        $path = public_path('images/general');
        if (! File::exists($path)) {
            File::makeDirectory($path, 0755, true);
        }

        $files = File::files($path);
        $images = [];

        foreach ($files as $file) {
            $images[] = [
                'filename' => $file->getFilename(),
                'url' => asset('images/general/'.$file->getFilename()),
                'size' => round($file->getSize() / 1024, 1).' KB',
            ];
        }

        return $this->jsonSuccess(
            lexicon('msg_GeneralImage_Loaded', 'Assets loaded successfully.'),
            $images
        );
    }

    /**
     * Upload a new general site asset into /public/images/general/.
     */
    public function store(Request $request, SvgSanitisationService $svgSanitiser): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_books', 'manage_themes', 'manage_pages', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,webp,svg', 'max:10240'], // Capped at 10 MB per hosting limit
        ]);

        $destinationPath = public_path('images/general');
        if (! File::exists($destinationPath)) {
            File::makeDirectory($destinationPath, 0755, true);
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'webp');
        $filename = 'gen_'.time().'_'.Str::lower(Str::random(5)).'.'.$extension;

        if ($svgSanitiser->isSvg($file)) {
            $cleanSvg = $svgSanitiser->sanitiseUploadedFile($file, 'file');
            File::put($destinationPath.DIRECTORY_SEPARATOR.$filename, $cleanSvg);
        } else {
            $file->move($destinationPath, $filename);
        }

        $model = [
            'filename' => $filename,
            'url' => asset('images/general/'.$filename),
        ];

        return $this->jsonSuccess(
            lexicon('msg_GeneralImage_UploadSuccess', 'General site asset uploaded successfully.'),
            $model
        );
    }

    /**
     * Delete a general site asset from /public/images/general/.
     */
    public function destroy(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_thematic_bindings', 'manage_books', 'manage_themes', 'manage_pages', 'access_admin', 'access-admin'],
            'msg_GeneralImage_Unauthorised',
            'Unauthorised access to Asset Management.'
        );

        $request->validate([
            'filename' => ['required', 'string'],
        ]);

        $filename = basename((string) $request->input('filename'));
        $filePath = public_path('images/general/'.$filename);

        if (File::exists($filePath)) {
            File::delete($filePath);

            return $this->jsonSuccess(
                lexicon('msg_GeneralImage_Deleted', 'Asset removed successfully.'),
                ['filename' => $filename]
            );
        }

        return $this->jsonError(
            lexicon('msg_GeneralImage_NotFound', 'Asset file not found.'),
            404
        );
    }
}
