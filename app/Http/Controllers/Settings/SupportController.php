<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Preferences\UpdateAccommodations;
use App\Http\Requests\Preferences\SupportRequest;
use App\Queries\ReferenceData;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SupportController
{
    public function edit(Request $request, ReferenceData $data): Response
    {
        $user = $request->user();
        abort_unless($user->can('manage', $user), 403);
        $choices = $user->accommodations ?? [];

        return Inertia::render('settings/support', [
            'choices' => $choices,
            'options' => $data->search('accommodation', retained: $choices),
        ]);
    }

    public function update(SupportRequest $request, UpdateAccommodations $change): RedirectResponse
    {
        $change->execute($request->user(), $request->validated('accommodations'));
        Inertia::flash('toast', ['type' => 'success', 'message' => FieldMessages::variants('support.supportSaved')]);

        return to_route('support.edit');
    }
}
