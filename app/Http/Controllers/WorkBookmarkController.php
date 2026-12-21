<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Bookmarks\SetRequestBookmark;
use App\Queries\Work\SavedWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class WorkBookmarkController
{
    public function __construct(private SetRequestBookmark $bookmark) {}

    public function index(Request $request, SavedWork $saved): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('work/saved', $saved->for($request->user(), $request->integer('page', 1)));
    }

    public function store(Request $request, string $publicId): JsonResponse
    {
        $this->bookmark->execute($request->user(), $publicId, true);

        return response()->json(['saved' => true]);
    }

    public function destroy(Request $request, string $publicId): JsonResponse
    {
        $this->bookmark->execute($request->user(), $publicId, false);

        return response()->json(['saved' => false]);
    }
}
