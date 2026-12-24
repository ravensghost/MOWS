<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DistinctionCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DistinctionCatalogueController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $validated = $request->validate([
            'catalogue_title' => 'required|string|max:255',
        ]);

        $catalogue = DistinctionCatalogue::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_distinction_catalogue_created', 'Distinction catalogue created successfully!'),
            $catalogue
        );
    }

    public function update(Request $request, DistinctionCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $validated = $request->validate([
            'catalogue_title' => 'required|string|max:255',
        ]);

        $catalogue->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_distinction_catalogue_updated', 'Distinction catalogue updated successfully!'),
            $catalogue
        );
    }

    public function destroy(DistinctionCatalogue $catalogue): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_distinctions', 'issue_distinctions', 'manage_awards', 'issue_awards', 'access_admin'],
            'msg_Awards_Unauthorised',
            'Unauthorised access to Distinction Management.'
        );

        $model = $catalogue;
        $catalogue->delete();

        return $this->jsonSuccess(
            lexicon('msg_distinction_catalogue_deleted', 'Distinction catalogue deleted successfully!'),
            $model
        );
    }
}
