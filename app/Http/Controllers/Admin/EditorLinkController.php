<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Backoffice\EditorLinks\EditorLinkIndex;
use Illuminate\Http\JsonResponse;

/** Our pages for the admin WYSIWYG editor's link dialog (public/assets/admin/js/rich-editor.js). */
class EditorLinkController extends Controller
{
    public function index(EditorLinkIndex $links): JsonResponse
    {
        return response()
            ->json(['items' => $links->links(app()->getLocale())])
            // Every editor on a page and the next pages reuse it for a few minutes.
            ->header('Cache-Control', 'private, max-age=300');
    }
}
