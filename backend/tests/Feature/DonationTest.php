<?php

namespace Tests\Feature;

use App\Mail\DonationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DonationTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(): array
    {
        return [
            'games' => ['Catan', 'Carcassonne'],
            'confirmed_complete' => true,
            'form_loaded_at' => (int) (microtime(true) * 1000) - 5000,
        ];
    }

    private function guestPayload(): array
    {
        return [
            ...$this->validPayload(),
            'name' => 'Gerda Gast',
            'email' => 'gerda@example.at',
            'privacy_accepted' => true,
        ];
    }

    public function test_guest_can_donate_and_admins_get_their_contact_details(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $this->postJson('/api/donations', $this->guestPayload())->assertCreated();

        Mail::assertQueued(DonationMail::class, fn (DonationMail $mail) => $mail->hasTo($admin->email)
            && $mail->hasReplyTo('gerda@example.at')
            && $mail->donorName === 'Gerda Gast'
            && $mail->isMember === false);
    }

    public function test_guest_must_give_name_email_and_privacy_consent(): void
    {
        $this->postJson('/api/donations', $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'privacy_accepted']);

        $this->postJson('/api/donations', [...$this->guestPayload(), 'email' => 'keine-adresse'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_member_details_come_from_the_account_not_the_form(): void
    {
        Mail::fake();
        User::factory()->admin()->create();
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->postJson('/api/donations', [...$this->validPayload(), 'name' => 'Jemand anderes', 'email' => 'fake@example.at'])
            ->assertCreated();

        Mail::assertQueued(DonationMail::class, fn (DonationMail $mail) => $mail->donorName === $user->name
            && $mail->donorEmail === $user->email
            && $mail->isMember === true);
    }

    public function test_member_is_recognised_by_bearer_token_on_the_public_route(): void
    {
        Mail::fake();
        User::factory()->admin()->create();
        $user = User::factory()->member()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/donations', $this->validPayload())
            ->assertCreated();

        Mail::assertQueued(DonationMail::class, fn (DonationMail $mail) => $mail->donorEmail === $user->email);
    }

    public function test_account_that_is_not_active_yet_can_donate(): void
    {
        Mail::fake();
        User::factory()->admin()->create();
        $user = User::factory()->pending()->create();

        $this->actingAs($user)->postJson('/api/donations', $this->validPayload())->assertCreated();

        Mail::assertQueued(DonationMail::class, fn (DonationMail $mail) => $mail->donorEmail === $user->email);
    }

    public function test_guest_honeypot_and_timing_checks_still_apply(): void
    {
        $this->postJson('/api/donations', [...$this->guestPayload(), 'website' => 'http://spam.example'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['website']);

        $this->postJson('/api/donations', [...$this->guestPayload(), 'form_loaded_at' => (int) (microtime(true) * 1000)])
            ->assertUnprocessable();
    }

    public function test_donations_are_limited_to_three_per_hour(): void
    {
        Mail::fake();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/donations', $this->guestPayload())->assertCreated();
        }

        $this->postJson('/api/donations', $this->guestPayload())->assertTooManyRequests();
    }

    public function test_store_requires_games_and_confirmation(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->postJson('/api/donations', [
                'form_loaded_at' => (int) (microtime(true) * 1000) - 5000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['games', 'confirmed_complete']);
    }

    public function test_store_rejects_honeypot_filled(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->postJson('/api/donations', [...$this->validPayload(), 'website' => 'http://spam.example'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['website']);
    }

    public function test_store_rejects_too_fast_submission(): void
    {
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->postJson('/api/donations', [
                ...$this->validPayload(),
                'form_loaded_at' => (int) (microtime(true) * 1000),
            ])
            ->assertUnprocessable();
    }

    public function test_store_emails_admins(): void
    {
        Mail::fake();

        $user = User::factory()->member()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($user)
            ->postJson('/api/donations', $this->validPayload())
            ->assertCreated();

        Mail::assertQueued(DonationMail::class, function (DonationMail $mail) use ($admin, $user) {
            return $mail->hasTo($admin->email)
                && $mail->donorName === $user->name
                && $mail->games === ['Catan', 'Carcassonne'];
        });
    }

    public function test_store_downscales_and_recompresses_oversized_images(): void
    {
        Mail::fake();

        User::factory()->admin()->create();
        $user = User::factory()->member()->create();

        $oversized = UploadedFile::fake()->image('game.png', 3000, 2000);

        $this->actingAs($user)
            ->post('/api/donations', [
                ...$this->validPayload(),
                'images' => [$oversized],
            ])
            ->assertCreated();

        Mail::assertQueued(DonationMail::class, function (DonationMail $mail) {
            $image = $mail->images[0];

            $this->assertSame('image/jpeg', $image['mime']);
            $this->assertStringEndsWith('.jpg', $image['filename']);

            $decoded = base64_decode($image['contents']);
            [$width, $height] = getimagesizefromstring($decoded);
            $this->assertLessThanOrEqual(1600, max($width, $height));

            return true;
        });
    }

    /**
     * Deliberately forces the database queue driver instead of faking the
     * mailer/queue: Mail::fake() and the test suite's default "sync" queue
     * both skip job-payload serialization, so neither would catch raw binary
     * image bytes breaking DatabaseQueue's json_encode (see DonationController).
     */
    public function test_store_with_image_survives_real_queue_serialization(): void
    {
        config(['queue.default' => 'database']);

        User::factory()->admin()->create();
        $user = User::factory()->member()->create();

        $this->actingAs($user)
            ->post('/api/donations', [
                ...$this->validPayload(),
                'images' => [UploadedFile::fake()->image('game.jpg', 200, 200)],
            ])
            ->assertCreated();

        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_the_mail_lists_the_games_and_attaches_the_photos(): void
    {
        $mail = new DonationMail(
            donorName: 'Mia Muster',
            donorEmail: 'mia@example.at',
            games: ['Catan', 'Azul'],
            images: [['filename' => 'box.jpg', 'mime' => 'image/jpeg', 'contents' => base64_encode('jpeg-bytes')]],
        );

        $mail->assertSeeInHtml('Catan');
        $mail->assertSeeInHtml('Mia Muster');
        $mail->assertDontSeeInHtml('Ohne Konto gesendet');
        $mail->assertHasAttachment(Attachment::fromData(fn () => 'jpeg-bytes', 'box.jpg')->withMime('image/jpeg'));
    }

    public function test_the_mail_flags_a_guest_donation(): void
    {
        $mail = new DonationMail('Gerda Gast', 'gerda@example.at', ['Azul'], isMember: false);

        $mail->assertSeeInHtml('Ohne Konto gesendet');
    }
}
