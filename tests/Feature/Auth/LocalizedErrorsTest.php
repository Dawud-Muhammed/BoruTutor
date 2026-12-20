<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Support\Localization\FieldMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

final class LocalizedErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_errors_can_switch_languages_without_resubmitting_the_form(): void
    {
        $this->from(route('register'))->post(route('register.store'), [
            'name' => '',
            'mobile' => 'invalid',
            'password' => 'short',
            'password_confirmation' => 'short',
            'operation_id' => Str::uuid()->toString(),
        ])->assertSessionHasErrors(['name', 'mobile', 'password']);

        $this->withCookie(session()->getName(), session()->getId())->get(route('register'))->assertInertia(fn ($page) => $page
            ->where('errors.name', 'The name field is required.')
            ->where('errors.password', 'The password field must be at least 8 characters.')
            ->has('errorTranslations', 3)
            ->where('errorTranslations', static fn ($pairs) => collect($pairs)->pluck('am')->contains('እባክዎ ስም ያስገቡ።')
                && collect($pairs)->pluck('am')->contains('የይለፍ ቃል ቢያንስ 8 ቁምፊዎች ሊኖሩት ይገባል።')
                && collect($pairs)->pluck('am')->contains(__('auth.mobile', [], 'am')))
        );
    }

    public function test_amharic_submission_keeps_english_equivalents_for_a_reverse_toggle(): void
    {
        $this->withUnencryptedCookie('locale', 'am')->from(route('login'))->post(route('login.store'))
            ->assertSessionHasErrors(['password' => 'እባክዎ የይለፍ ቃል ያስገቡ።']);

        $this->withCookie(session()->getName(), session()->getId())->get(route('login'))->assertInertia(fn ($page) => $page
            ->where('locale', 'am')
            ->where('errors.password', 'እባክዎ የይለፍ ቃል ያስገቡ።')
            ->where('errorTranslations', static fn ($pairs) => collect($pairs)->pluck('en')->contains('The password field is required.')
                && collect($pairs)->pluck('en')->contains(__('auth.mobile', [], 'en')))
        );

        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('errorTranslations', []));
    }

    public function test_dynamic_wait_times_and_fortify_errors_keep_their_meaning_across_languages(): void
    {
        request()->setLaravelSession(app('session.store'));
        session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag([
            'mobile' => [FieldMessages::text('mobile', 'mobile.cooldown', ['seconds' => 37])],
            'code' => ['The provided two factor authentication code was invalid.'],
        ])));
        FieldMessages::flash(request());
        session()->save();
        $this->withCookie(session()->getName(), session()->getId())->get(route('login'))->assertInertia(fn ($page) => $page
            ->where('errorTranslations', static fn ($pairs) => collect($pairs)->pluck('am')->contains(__('mobile.cooldown', ['seconds' => 37], 'am'))
                && collect($pairs)->pluck('am')->contains('የማረጋገጫ ኮዱ ትክክል አይደለም።'))
        );
    }
}
