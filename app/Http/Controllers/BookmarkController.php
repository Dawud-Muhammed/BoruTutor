<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Bookmarks\RemoveTutorBookmark;
use App\Actions\Bookmarks\SaveTutorBookmark;
use App\Queries\SavedTutors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BookmarkController
{
    public function index(Request $request, SavedTutors $saved): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('discovery/saved', $saved->for($request->user(), $request->integer('page', 1)));
    }

    public function store(Request $request, string $publicId, SaveTutorBookmark $save): JsonResponse
    {
        $save->execute($request->user(), $publicId);

        return response()->json(['saved' => true]);
    }

    public function destroy(Request $request, string $publicId, RemoveTutorBookmark $remove): JsonResponse
    {
        $remove->execute($request->user(), $publicId);

        return response()->json(['saved' => false]);
    }
}
