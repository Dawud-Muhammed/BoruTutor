<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Media\ChangeTutorEvidence;
use App\Actions\Media\ReadTutorEvidence;
use App\Actions\Media\ReadTutorPortrait;
use App\Http\Requests\Profiles\EvidenceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ProfileMediaController
{
    public function store(EvidenceRequest $request, int $qualification, ChangeTutorEvidence $change): RedirectResponse
    {
        $change->execute($request->user(), $qualification, $request->integer('version'), $request->validated('evidence'));

        return to_route('profile.tutor')->with('workspace_notice', 'vSaved');
    }

    public function destroy(EvidenceRequest $request, int $qualification, ChangeTutorEvidence $change): RedirectResponse
    {
        $change->execute($request->user(), $qualification, $request->integer('version'), null);

        return to_route('profile.tutor')->with('workspace_notice', 'vSaved');
    }

    public function show(Request $request, string $uuid, ReadTutorEvidence $read): Response
    {
        return $this->image($read->execute($request->user(), $uuid));
    }

    public function review(Request $request, int $submission, string $uuid, ReadTutorEvidence $read): Response
    {
        return $this->image($read->execute($request->user(), $uuid, $submission));
    }

    public function portrait(Request $request, string $publicId, int $revision, ReadTutorPortrait $read): Response
    {
        return $this->image($read->execute($request->user(), $publicId, $revision));
    }

    private function image(string $bytes): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="image.jpg"',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, noarchive, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
