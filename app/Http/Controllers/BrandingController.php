<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Content\ManageBranding;
use App\Http\Requests\Content\BrandingRequest;
use App\Services\Access\Authority;
use App\Services\Media\BrandStorage;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class BrandingController
{
    public function __construct(private ManageBranding $changes, private BrandStorage $storage) {}

    public function published(int $version, string $asset): Response
    {
        return $this->image(...$this->storage->read($version, $asset, null));
    }

    public function preview(Request $request, int $version, string $asset, Authority $authority): Response
    {
        return $this->image(...$this->storage->read($version, $asset, $authority->owner($request->user())));
    }

    public function draft(BrandingRequest $request): RedirectResponse
    {
        try {
            $this->changes->draft($request->user(), $request->integer('version'), $request->validated('slot'),
                $request->validated('asset'), $request->integer('zoom', 100), $request->integer('x'), $request->integer('y'));
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 503) {
                throw $error;
            }
            throw FieldMessages::failure('brand', 'branding.brandUnavailable');
        }

        return $this->back($request, 'eventBrandingDrafted');
    }

    public function publish(BrandingRequest $request): RedirectResponse
    {
        $this->changes->publish($request->user(), $request->integer('version'), $request->validated('reason'));

        return $this->back($request, 'eventBrandingPublished');
    }

    public function restore(BrandingRequest $request): RedirectResponse
    {
        $this->changes->restore($request->user(), $request->integer('version'), $request->integer('source'), $request->validated('reason'));

        return $this->back($request, 'eventBrandingRestored');
    }

    public function discard(BrandingRequest $request): RedirectResponse
    {
        $this->changes->discard($request->user(), $request->integer('version'), $request->validated('reason'));

        return $this->back($request, 'eventBrandingDiscarded');
    }

    private function back(BrandingRequest $request, string $feedback): RedirectResponse
    {
        return to_route('owner.content', ['locale' => $request->validated('locale', app()->getLocale())])->with('brand_notice', $feedback);
    }

    private function image(string $bytes, string $mime): Response
    {
        return response($bytes, 200, [
            'Content-Type' => $mime, 'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, noarchive',
        ]);
    }
}
