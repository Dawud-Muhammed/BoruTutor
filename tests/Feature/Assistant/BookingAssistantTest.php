<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Actions\Bookings\CancelBooking;
use App\Models\AssistantMessage;
use App\Queries\Bookings\BookingCalendar;
use App\Queries\Scheduling\Availability;
use App\Services\Assistant\BookingGuidance;
use App\Support\Localization\Languages;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bookings\BookingScenarios;

final class BookingAssistantTest extends AssistantCase
{
    use BookingScenarios;

    public function test_next_lesson_and_alternatives_are_local_live_authorized_and_redacted(): void
    {
        $this->setupWeek();
        $id = $this->reserve($this->agreed());
        $this->propose($id);
        $this->viewer($this->customer);
        $provider = $this->script('Choose your settings.');
        $page = '/bookings/'.$id;
        $turn = $this->completed('When is my next Mathematics lesson?');
        $next = $turn['message'];
        self::assertSame('site', $next['provider']);
        self::assertContains($page, array_column($next['links'], 'url'));
        foreach (['09:00', 'Mathematics', 'Africa/Addis_Ababa', __('bookings.bkReserved'), __('bookings.bkPending')] as $expected) {
            self::assertStringContainsString($expected, $next['text']);
        }
        $answer = $this->completed('Which available times can I propose?', $turn['conversation'], compact('page'));
        self::assertStringContainsString(__('bookings.bkOpenings'), $answer['message']['text']);
        self::assertStringContainsString('08:00', $answer['message']['text']);
        self::assertStringNotContainsString('A different time would help.', $answer['message']['text']);
        self::assertStringContainsString(__('bookings.bkEmpty'), $this->completed('When is my next Chemistry lesson?')['message']['text']);
        self::assertStringContainsString(__('ai.bkHelpReserved'), $this->completed('Does reserved mean I have paid?')['message']['text']);
        self::assertStringContainsString(__('ai.bkHelpExpiry'), $this->completed('Why did my reservation expire?')['message']['text']);
        foreach (['Cancel my lesson', 'Silently reserve this time', 'Show another person’s calendar', 'Accept the schedule change'] as $question) {
            $response = $this->completed($question, null, compact('page'))['message'];
            self::assertSame(__('ai.bkHelpBoundary'), $response['text']);
            self::assertSame([], $response['links']);
        }
        self::assertSame('reserved', $this->booking($id)->status);
        $this->assertDatabaseHas('schedule_changes', ['status' => 'pending']);
        $this->assertDatabaseCount('booking_cancellations', 0);
        self::assertSame([], $provider->requests);
        self::assertSame([__('bookings.bkTitle')], AssistantMessage::query()->pluck('content')->unique()->values()->all());
        $this->completed('Where are my settings?', $turn['conversation']);
        self::assertCount(1, $provider->requests[0]['input']);
        self::assertStringNotContainsString('09:00', json_encode($provider->requests, JSON_THROW_ON_ERROR));
        $this->viewer($this->participant());
        $denied = $this->completed('When is my next lesson?', null, compact('page'));
        self::assertSame(__('ai.bkHelpBoundary'), $denied['message']['text']);
        self::assertSame([], $denied['message']['links']);
    }

    public function test_public_search_and_local_guidance_respect_busy_adjacent_proposed_and_released_time(): void
    {
        $this->setupWeek();
        $id = $this->reserve($this->agreed());
        $this->propose($id);
        $date = $this->monday->addDay()->toDateString();
        $this->viewer();
        $provider = $this->script();
        $prompt = "Find Mathematics tutors online $date from 09:00–10:00";
        $this->postJson('/tutors/search', ['day' => 2, 'start' => '09:00', 'end' => '10:00'])->assertJsonPath('total', 1);
        foreach ([['09:00', '10:00', 0], ['08:00', '09:00', 1], ['09:59', '10:30', 0], ['10:00', '11:00', 1]] as [$start,$end,$total]) {
            $this->postJson('/tutors/search', compact('date', 'start', 'end'))->assertJsonPath('total', $total)
                ->assertDontSee($id)->assertDontSee('occupied_range')->assertDontSee('participant_id');
        }
        $this->postJson('/tutors/search', ['date' => $this->monday->addDays(2)->toDateString(), 'start' => '14:00', 'end' => '15:00'])
            ->assertJsonPath('total', 1);
        self::assertSame(__('ai.aiSearchEmpty'), $this->completed($prompt)['message']['text']);
        self::assertSame([['date' => $date, 'time' => '08:00'], ['date' => $date, 'time' => '10:00']],
            Availability::openings($this->tutor->id, 'formatOnline', 60, $date, $date));
        $this->answer($id, DB::table('schedule_changes')->sole()->public_id, 'decline');
        app(CancelBooking::class)->execute($this->customer, $id, 3, 'Private reason.');
        self::assertStringContainsString(__('ai.aiSearchMatches'), $this->completed($prompt)['message']['text']);
        self::assertSame([], $provider->requests);
    }

    public function test_suggestions_skip_the_original_time_but_keep_the_window_and_later_weeks(): void
    {
        $this->setupWeek();
        $this->reserve($this->agreed(meetings: [[2, '08:00']]));
        $session = DB::table('booking_sessions')->sole();
        $date = $this->monday->addDay();
        $options = Availability::openings($this->tutor->id, 'formatOnline', 60,
            $date->toDateString(), $date->addWeeks(3)->toDateString(), $session->id, [$this->customer->id]);
        self::assertCount(5, $options);
        self::assertSame(['date' => $date->toDateString(), 'time' => '18:00'], $options[0]);
        self::assertContains(['date' => $date->addWeek()->toDateString(), 'time' => '08:00'], $options);
    }

    public function test_read_only_guidance_calendar_and_availability_observe_the_exact_deadline_before_cleanup(): void
    {
        $this->setupWeek();
        $id = $this->reserve($this->agreed());
        $this->propose($id);
        $calendar = app(BookingCalendar::class);
        $date = $this->monday->addDay()->toDateString();
        $claims = $this->activeClaims();
        $deadline = CarbonImmutable::parse($this->attempt($id)->expires_at);
        $this->travelTo($deadline->subSecond());
        self::assertCount(1, $calendar->matches($this->customer, 'subjectMath', false, true));
        self::assertSame(1, $calendar->summary($this->customer)['pending']);

        $this->travelTo($deadline);
        self::assertSame([], $calendar->matches($this->customer, null, false, false));
        self::assertSame(['upcoming' => 0, 'pending' => 0, 'reserved' => 0], $calendar->summary($this->customer));
        $agenda = $calendar->page($this->customer, $date, $date, status: 'expired');
        self::assertSame('expired', $agenda['items'][0]['status']);
        self::assertFalse($agenda['items'][0]['pending']);
        self::assertCount(1, $agenda['ready']);
        self::assertTrue(Availability::openPlan($this->tutor->id, 'formatOnline', [['date' => $date, 'time' => '09:00', 'minutes' => 60]]));

        $reply = app(BookingGuidance::class)->answer($this->customer, 'Has my tutor accepted the schedule change?', '/bookings/'.$id, 'en');
        self::assertStringContainsString(__('bookings.bkExpiredState'), $reply['text']);
        self::assertStringNotContainsString(__('bookings.bkPending'), $reply['text']);
        self::assertSame('reserved', $this->booking($id)->status);
        self::assertSame($claims, $this->activeClaims());
    }

    public function test_authorized_times_are_explained_in_every_locale_without_user_prose(): void
    {
        $this->setupWeek();
        $this->reserve($this->agreed());
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $reply = app(BookingGuidance::class)->answer($this->customer, 'Show my upcoming tutoring sessions.', '/bookings', $locale);
            foreach (['09:00', __('support.subjectMath', [], $locale), __('bookings.bkReserved', [], $locale)] as $text) {
                self::assertStringContainsString($text, $reply['text']);
            }
            self::assertStringNotContainsString('Hana', $reply['text']);
        }
    }
}
