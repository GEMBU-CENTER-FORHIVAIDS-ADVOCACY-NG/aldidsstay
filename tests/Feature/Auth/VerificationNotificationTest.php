<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerificationNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_verification_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('home'));

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_does_not_send_verification_notification_if_email_is_verified(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect('/dashboard');

        Notification::assertNothingSent();
    }

    public function test_notification_emails_use_the_application_theme(): void
    {
        $html = app(Markdown::class)->render('notifications::email', [
            'greeting' => 'Hello there,',
            'introLines' => ['Your booking is confirmed.'],
            'outroLines' => [],
            'level' => 'default',
            'actionText' => 'View booking',
            'actionUrl' => 'https://aldidsstay.test/booking',
            'displayableActionUrl' => 'https://aldidsstay.test/booking',
        ]);

        $this->assertStringContainsString('#a8872a', $html);
        $this->assertStringContainsString('#faf9f6', $html);
        $this->assertStringContainsString('width="42"', $html);
        $this->assertStringContainsString('background-color: #a8872a', $html);
        $this->assertStringContainsString('Your booking is confirmed.', $html);
        $this->assertStringContainsString(config('app.name'), $html);
    }
}
