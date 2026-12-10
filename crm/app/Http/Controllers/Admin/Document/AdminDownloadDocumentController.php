<?php

namespace App\Http\Controllers\Admin\Document;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDownloadDocumentController extends Controller
{
    /**
     * Download document file.
     */
    public function __invoke(string $id): StreamedResponse|JsonResponse
    {
        /** @var Document $doc */
        $doc = Document::findOrFail($id);
        Gate::authorize('download', $doc);

        if (! Storage::exists($doc->file_path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'File not found on server.',
            ], 404);
        }

        return Storage::download($doc->file_path, $doc->original_filename);
    }
}
