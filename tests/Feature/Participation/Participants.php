<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Profiles\UpdateMemberProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ProfileFixtures;

trait Participants
{
    use ProfileFixtures;

    private bool $participationSeeded = false;

    protected function participant(string $name = 'Member', string $approval = 'none'): User
    {
        if (! $this->participationSeeded) {
            $this->seed(DatabaseSeeder::class);
            $disk = Storage::fake('private-media');
            $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
            $this->participationSeeded = true;
        }
        $user = User::factory()->create(['name' => $name]);
        if ($approval === 'tutor') {
            $this->publishedTutor($user);
        } elseif ($approval !== 'none') {
            app(UpdateMemberProfile::class)->execute($user, 0, $name, 'I enjoy learning.');
            $submission = $this->submitProfile($user, 'basic');
            if ($approval === 'basic') {
                $this->decideProfile($this->staffReviewer('basic'), $submission, 'approved');
            }
        }

        return $user->refresh();
    }

    protected function asParticipant(User $actor): static
    {
        $this->actingAs($actor)->withSession(['auth.password_confirmed_at' => time(), 'member_version' => $actor->session_version]);

        return $this;
    }
}
