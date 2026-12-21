<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\PublishTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Http\Requests\TutoringRequestInput;
use App\Models\TutoringRequest;
use App\Queries\Requests\RequestEditor;
use App\Queries\Requests\RequestWorkspace;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TutoringRequestController
{
    public function index(TutoringRequestInput $request, RequestWorkspace $work): Response
    {
        return $this->page('index', $work->read($request->user(), $request->validated('invite')));
    }

    public function create(TutoringRequestInput $request, RequestEditor $editor): Response
    {
        return $this->page('editor', $editor->create($request->user(), $request->validated('tutor')));
    }

    public function show(TutoringRequestInput $request, RequestEditor $editor, string $publicId): Response
    {
        return $this->page('editor', $editor->read($request->user(), $publicId));
    }

    public function store(TutoringRequestInput $request, SaveTutoringRequest $action): JsonResponse
    {
        return $this->result($request, $action->execute($request->user(), $request->validated('terms')));
    }

    public function update(TutoringRequestInput $request, SaveTutoringRequest $action, string $publicId): JsonResponse
    {

        return $this->result($request, $action->execute($request->user(), $request->validated('terms'), $publicId, $request->validated('version')));
    }

    public function transition(TutoringRequestInput $request, PublishTutoringRequest $publish, CloseTutoringRequest $close, string $publicId): JsonResponse
    {
        $version = $request->validated('version');
        $status = $request->validated('status');
        $record = $status === 'open' ? $publish->execute($request->user(), $publicId, $version) : $close->execute($request->user(), $publicId, $version, $status);

        return $this->result($request, $record);
    }

    /** @param array<string,mixed> $data */
    private function page(string $page, array $data): Response
    {
        Inertia::encryptHistory();
        Inertia::clearHistory();

        return Inertia::render('requests/'.$page, $data);
    }

    private function result(TutoringRequestInput $input, TutoringRequest $request): JsonResponse
    {
        return response()->json(['id' => $request->public_id, 'version' => $request->version, 'status' => $request->status,
            'manage' => ! $request->published_at || $request->customer_id === $input->user()->id]);
    }
}
