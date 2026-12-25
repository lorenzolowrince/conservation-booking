<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_email_is_branded_and_its_link_works(): void
    {
        config(['app.name' => 'Some App Name']);
        $user = User::factory()->create(['email' => 'jane+test@example.com']);

        // Really sent, through the in-memory mailer.
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();

        $mail = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame('Reset your password', $mail->getSubject());
        $this->assertSame('Borneo Refugia Adventure', $mail->getFrom()[0]->getName());
        $this->assertSame($user->email, $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('images/brand/borneo-refugia-mark.png', $mail->getHtmlBody());
        $this->assertStringContainsString('background-color: #0e1c13', $mail->getHtmlBody());
        $this->assertStringContainsString('expire in 60 minutes', $mail->getHtmlBody());
        $this->assertStringNotContainsString('Some App Name', $mail->getHtmlBody().$mail->getTextBody());

        $this->assertSame(1, preg_match('/href="([^"]*reset-password[^"]*)"/', $mail->getHtmlBody(), $m));
        $url = html_entity_decode($m[1]);
        $this->assertStringContainsString($url, $mail->getTextBody());
        $this->get($url)->assertOk()->assertSee($user->email);

        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->post('/reset-password', [
            'token' => basename(parse_url($url, PHP_URL_PATH)), 'email' => $query['email'],
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }
}
