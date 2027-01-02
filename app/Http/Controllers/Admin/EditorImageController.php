<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EditorImageUploadRequest;
use App\Services\Media\EditorImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Image upload for the admin WYSIWYG editor (public/assets/admin/js/rich-editor.js). */
class EditorImageController extends Controller
{
    public function store(EditorImageUploadRequest $request, EditorImageUploadService $uploads): JsonResponse
    {
        $files = [];

        try {
            foreach ($request->file('files', []) as $file) {
                $files[] = $uploads->store($file);
            }
        } catch (Throwable $e) {
            Log::warning('Editor image upload failed', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'data' => ['messages' => [__('admin.rich_editor.upload_failed')]],
            ], 500);
        }

        return response()->json(['success' => true, 'data' => ['files' => $files, 'messages' => []]]);
    }
}
