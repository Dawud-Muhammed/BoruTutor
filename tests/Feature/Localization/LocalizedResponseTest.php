<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class LocalizedResponseTest extends LocalizedTestCase
{
    #[DataProvider('languages')]
    public function test_localized_html_json_and_early_failures_preserve_status_and_hide_internal_details(string $locale): void
    {
        $this->withCredentials()->withUnencryptedCookie('locale', $locale);
        Route::middleware('web')->get('/_test/error/{status}', static function (int $status): never {
            if ($status === 500) {
                throw new RuntimeException('private diagnostic');
            }
            abort($status, 'private diagnostic', $status === 429 ? ['Retry-After' => '60'] : []);
        });
        foreach ([400 => 'bad', 401 => 'login', 403 => 'denied', 404 => 'missing', 409 => 'conflict', 419 => 'expired', 422 => 'invalid', 429 => 'limited', 500 => 'unexpected', 503 => 'unavailable'] as $status => $key) {
            $url = $status === 404 ? '/_test/absent' : '/_test/error/'.$status;
            $title = $this->line($locale, 'errors.'.$key);
            $hint = $this->line($locale, 'errors.'.$key.'Hint');
            $response = $this->get($url)->assertStatus($status)->assertHeader('Content-Language', $locale)
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('lang="'.$locale.'"', false)
                ->assertSee($title)->assertSee($hint)->assertSee(__('errors.home', [], $locale))
                ->assertDontSee('private diagnostic')->assertDontSee('stack trace');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            if ($status === 429) {
                $response->assertHeader('Retry-After', '60');
            }
            $this->getJson($url)->assertStatus($status)->assertHeader('Content-Language', $locale)
                ->assertJsonPath('message', $title)->assertJsonPath('hint', $hint)->assertDontSee('private diagnostic');
        }
        $this->getJson(route('dashboard'))->assertUnauthorized()->assertJsonPath('message', __('errors.login', [], $locale));
    }

    #[DataProvider('languages')]
    public function test_json_validation_summary_and_sensitive_operation_prompts(string $locale): void
    {
        $this->withCredentials()->withUnencryptedCookie('locale', $locale);
        $invalid = $this->postJson(route('register.store'))->assertUnprocessable()->assertJsonValidationErrors(['password', 'mobile', 'name']);
        $this->assertSame(array_values($invalid->json('errors'))[0][0], $invalid->json('message'));
        Route::middleware('web')->post('/_test/passkey', static fn () => throw InvalidPasskeyException::make('Unable to verify passkey. Please try again.'));
        $this->postJson('/_test/passkey')->assertUnprocessable()->assertJsonPath('errors.credential.0', __('Unable to verify passkey. Please try again.', [], $locale));
        $this->actingAs(User::factory()->create(['locale' => $locale]))->postJson(route('two-factor.enable'))
            ->assertStatus(423)->assertJsonPath('message', __('access.confirmHint', [], $locale));
    }

    public function test_stale_tab_cannot_update_a_different_account_and_logout_keeps_the_resolved_language(): void
    {
        $member = User::factory()->create(['locale' => 'so']);
        $this->actingAs($member)->withUnencryptedCookie('locale', 'am');
        foreach (['guest', 'previous'] as $scope) {
            $this->postJson(route('language.update'), ['locale' => 'om'], ['X-Language-Scope' => $scope])->assertConflict()
                ->assertJsonPath('message', __('errors.conflict', [], 'so'));
        }
        $this->assertSame('so', $member->refresh()->locale);
        $this->post(route('logout'))->assertPlainCookie('locale', 'so');
        $this->assertGuest();
    }
}
