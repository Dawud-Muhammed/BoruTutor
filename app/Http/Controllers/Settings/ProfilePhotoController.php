<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Media\ChangeProfilePhoto;
use App\Http\Requests\Settings\PhotoRequest;
use App\Models\Media;
use App\Services\Media\PhotoStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ProfilePhotoController
{
    public function show(Request $request, string $uuid, PhotoStorage $storage): Response
    {
        $actor = $request->user();
        $media = Media::where('public_id', $uuid)->where('owner_id', $actor->id)->firstOrFail();
        abort_unless($actor->can('view', $media), 404);

        return response($storage->read($media), 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(PhotoRequest $request, ChangeProfilePhoto $change): JsonResponse
    {
        $change->replace(
            $request->user(), $request->integer('revision'), $request->validated('photo'),
            $request->integer('zoom', 100), $request->integer('x'), $request->integer('y'), $request->integer('rotation'),
        );

        return response()->json(['saved' => true]);
    }

    public function destroy(PhotoRequest $request, ChangeProfilePhoto $change): JsonResponse
    {
        $change->remove($request->user(), $request->integer('revision'));

        return response()->json(['saved' => true]);
    }
}
