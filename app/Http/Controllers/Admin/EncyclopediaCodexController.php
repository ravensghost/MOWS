<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EncyclopediaCodex;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Stevebauman\Purify\Facades\Purify;

class EncyclopediaCodexController extends Controller
{
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_encyclopedia_codex', 'manage_wiki', 'access_admin', 'access-admin'],
            'msg_EncyclopediaCodex_Unauthorised',
            'Unauthorised access to the Encyclopedia Codex.'
        );

        $systemBook =$this->loadSystemBook('/admin/encyclopedia-codex');

        $articles = EncyclopediaCodex::orderBy('article_category')
            ->orderBy('article_title')
            ->get();

        return view('admin.encyclopedia_codex', compact('systemBook', 'articles'));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_encyclopedia_codex', 'manage_wiki', 'access_admin', 'access-admin'],
            'msg_EncyclopediaCodex_Unauthorised',
            'Unauthorised access to the Encyclopedia Codex.'
        );

        $validated =$request->validate([
            'article_title' => 'required|string|max:255',
            'article_category' => 'required|string|max:255',
            'article_text' => 'required|string',
            'is_visible' => 'nullable|boolean',
        ]);

        $validated['article_text'] = function_exists('purify_html')
            ? purify_html($validated['article_text'])
            : Purify::clean($validated['article_text']);
        $validated['article_url'] = Str::slug($validated['article_title']);
        $validated['is_visible'] =$request->boolean('is_visible', true);
        $validated['created_by_user_id'] =$request->user()?->id ?? auth()->id();

        $article = EncyclopediaCodex::create($validated);

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_CreatedSuccess', 'Encyclopedia Codex article created successfully.'),
            $article
        );
    }

    public function update(Request $request, EncyclopediaCodex$encyclopediaCodex): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_encyclopedia_codex', 'manage_wiki', 'access_admin', 'access-admin'],
            'msg_EncyclopediaCodex_Unauthorised',
            'Unauthorised access to the Encyclopedia Codex.'
        );

        $validated =$request->validate([
            'article_title' => 'required|string|max:255',
            'article_category' => 'required|string|max:255',
            'article_text' => 'required|string',
            'is_visible' => 'nullable|boolean',
        ]);

        $validated['article_text'] = function_exists('purify_html')
            ? purify_html($validated['article_text'])
            : Purify::clean($validated['article_text']);
        $validated['article_url'] = Str::slug($validated['article_title']);
        $validated['is_visible'] =$request->has('is_visible')
            ? $request->boolean('is_visible')
            : (bool) $encyclopediaCodex->is_visible;

        $encyclopediaCodex->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_UpdatedSuccess', 'Encyclopedia Codex article updated successfully.'),
            $encyclopediaCodex
        );
    }

    public function destroy(EncyclopediaCodex $encyclopediaCodex): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_encyclopedia_codex', 'manage_wiki', 'access_admin', 'access-admin'],
            'msg_EncyclopediaCodex_Unauthorised',
            'Unauthorised access to the Encyclopedia Codex.'
        );

        $encyclopediaCodex->delete();

        return $this->jsonSuccess(
            lexicon('msg_EncyclopediaCodex_DeletedSuccess', 'Encyclopedia Codex article deleted successfully.')
        );
    }
}