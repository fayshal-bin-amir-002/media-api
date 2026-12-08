<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMediaRequest;
use App\Http\Resources\Api\V1\MediaResource;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    /**
     * List all uploaded files, newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return MediaResource::collection(
            Media::query()->latest()->orderByDesc('id')->paginate($perPage)
        );
    }

    /**
     * Show the details of a single uploaded file.
     */
    public function show(Media $media): MediaResource
    {
        return new MediaResource($media);
    }

    /**
     * Upload a file to the private bucket and return its stable public URL.
     */
    public function store(StoreMediaRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $disk = config('filesystems.default');

        $extension = $file->guessExtension() ?? $file->getClientOriginalExtension();
        $path = sprintf('media/%s/%s.%s', now()->format('Y/m'), Str::uuid(), $extension);

        $stored = $file->storeAs(dirname($path), basename($path), ['disk' => $disk]);

        abort_if($stored === false, JsonResponse::HTTP_INTERNAL_SERVER_ERROR, 'The file could not be stored.');

        $media = Media::create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);

        return (new MediaResource($media))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
