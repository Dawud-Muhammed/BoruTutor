<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\User;
use App\Queries\DraftSuggestions;
use App\Services\Access\Authority;
use App\Support\Content\FieldReviews;
use App\Support\Content\SiteFields;
use App\Support\Localization\FieldMessages;

final readonly class ReviewContentTranslation
{
    public function __construct(private Authority $authority, private ManagePublicContent $content, private DraftSuggestions $suggestions) {}

    public function execute(User $actor, string $locale, int $sourceVersion, int $version, string $field, string $action, ?string $text, ?string $suggestion): void
    {
        $this->authority->admin($actor, function (User $owner) use ($locale, $sourceVersion, $version, $field, $action, $text, $suggestion): void {
            if ($locale === 'en' || ! isset(SiteFields::translatable()[$field])) {
                abort(422);
            }
            $english = $this->content->latest('en', $sourceVersion);
            $target = $this->content->latest($locale, $version);
            if (! $english || ! $target) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $fields = $target->fields;
            $source = $english->fields[$field];
            $fields[$field] = match ($action) {
                'apply' => $this->suggestions->value($owner, (string) $suggestion, $locale, $field),
                'edit' => (string) $text,
                'keep' => $fields[$field],
                default => abort(422),
            };
            if (mb_trim($fields[$field]) === '' && ($source !== '' || ! in_array($field, SiteFields::OPTIONAL, true))) {
                throw FieldMessages::failure('form', 'publishing.contentIncomplete');
            }
            $mode = match ($action) {
                'apply' => 'machine','keep' => 'reviewed',default => 'manual'
            };
            $review = FieldReviews::stamp($source, $sourceVersion, $mode, $owner->id);
            $this->content->saveDraft($owner, $locale, $target, $fields, $target->popular, [$field => $review]);
        });
    }
}
