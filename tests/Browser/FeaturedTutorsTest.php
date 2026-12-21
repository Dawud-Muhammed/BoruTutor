<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Actions\Discovery\SearchTutors;
use App\Actions\Discovery\SetServiceArea;
use App\Actions\Media\ChangeProfilePhoto;
use App\Actions\Profiles\SetPublicPortrait;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

/** Runs after the empty public browser journey, on that same isolated database. */
final class FeaturedTutorsTest extends TestCase
{
    use ProfileFixtures;

    public function test_publish_fictional_tutors_for_the_public_browser_journey(): void
    {
        $this->assertSame('http://localhost:8014', getenv('APP_URL'));
        $this->assertMatchesRegularExpression('~^/tmp/borututor-test-[a-zA-Z0-9]{8}/media-public$~D', config('filesystems.disks.private-media.root'));
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('member_profiles', 0);

        foreach (['Hewan Tadesse', 'Yonas Bekele', 'Mahlet Abebe'] as $index => $name) {
            $member = User::factory()->create();
            $profile = $this->publishedTutor($member);
            $profile->forceFill(['display_name' => $name])->save();
            $file = sprintf('%02d.jpg', $index + 1);
            $portrait = new UploadedFile(__DIR__.'/fixtures/discovery/'.$file, $file, 'image/jpeg', null, true);
            app(ChangeProfilePhoto::class)->replace($member, $member->photo_revision, $portrait);
            app(SetPublicPortrait::class)->execute($member, $profile->refresh()->version, $member->refresh()->photo_revision);
            app(SetServiceArea::class)->execute($member, $profile->refresh()->version, 'areaBahirDar', 5);
        }

        $this->assertSame(3, app(SearchTutors::class)->execute()['total']);
    }
}
