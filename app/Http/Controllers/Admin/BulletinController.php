<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bulletin;
use App\Services\MultiChannelNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Stevebauman\Purify\Facades\Purify;

class BulletinController extends Controller
{
    public function index(): View
    {
        $this->authoriseAccess(
            ['manage_bulletins', 'publish_bulletins', 'manage_news', 'access_admin'],
            'msg_Bulletins_Unauthorised',
            'Unauthorised access to Bulletin Management.'
        );

        $systemBook = $this->loadSystemBook('/admin/bulletins');$news = Bulletin::orderBy('created_at', 'desc')->get();

        return view('admin.bulletins', compact('systemBook', 'news'));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_bulletins', 'publish_bulletins', 'manage_news', 'access_admin'],
            'msg_Bulletins_Unauthorised',
            'Unauthorised access to Bulletin Management.'
        );

        $validated =$request->validate([
            'bulletin_title' => 'required|string|max:255',
            'bulletin_text' => 'required|string',
        ]);

        $cleanHtml = function_exists('purify_html')
            ? purify_html($validated['bulletin_text'])
            : Purify::clean($validated['bulletin_text']);

        $model = Bulletin::create([
            'bulletin_title' => $validated['bulletin_title'],
            'bulletin_text' => $cleanHtml,
            'user_id' => $request->user()?->id ?? auth()->id(),
            'published_at' => now(),
        ]);

        $heading = lexicon('msg_Bulletins_DiscordHeading', 'New Bulletin Published!');$footer = lexicon('msg_Bulletins_DiscordFooter', 'Read the latest announcement on the portal.');

        MultiChannelNotificationService::sendDiscord(
            'bulletins',
            "📰 **{$heading}**\n**{$model->bulletin_title}**\n{$footer}"
        );

        return $this->jsonSuccess(
            lexicon('msg_Bulletins_Created', 'Bulletin published successfully.'),
            $model
        );
    }

    public function update(Request $request, int\vert{}string$id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_bulletins', 'publish_bulletins', 'manage_news', 'access_admin'],
            'msg_Bulletins_Unauthorised',
            'Unauthorised access to Bulletin Management.'
        );

        $validated =$request->validate([
            'bulletin_title' => 'required|string|max:255',
            'bulletin_text' => 'required|string',
        ]);

        $validated['bulletin_text'] = function_exists('purify_html')
            ? purify_html($validated['bulletin_text'])
            : Purify::clean($validated['bulletin_text']);

        $model = Bulletin::findOrFail($id);
        $model->update($validated);

        return $this->jsonSuccess(
            lexicon('msg_Bulletins_Updated', 'Bulletin updated successfully.'),
            $model
        );
    }

    public function destroy(int|string $id): JsonResponse
    {
        $this->authoriseAccess(
            ['manage_bulletins', 'publish_bulletins', 'manage_news', 'access_admin'],
            'msg_Bulletins_Unauthorised',
            'Unauthorised access to Bulletin Management.'
        );

        $model = Bulletin::findOrFail($id);$model->delete();

        return $this->jsonSuccess(
            lexicon('msg_Bulletins_Deleted', 'Bulletin deleted successfully.'),
            $model
        );
    }
}