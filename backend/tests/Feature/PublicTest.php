<?php

namespace Tests\Feature;

use App\Models\CookieVersion;
use App\Models\Copy;
use App\Models\Event;
use App\Models\Game;
use App\Models\Language;
use App\Models\LoanSetting;
use App\Models\Mechanic;
use App\Models\Package;
use App\Models\PrivacyVersion;
use App\Models\TermsVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_games_index_returns_paginated_list(): void
    {
        Game::factory()->count(3)->create();

        $this->getJson('/api/games')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }

    public function test_games_index_excludes_inactive(): void
    {
        Game::factory()->inactive()->create(['title' => 'Hidden Game']);
        Game::factory()->create(['title' => 'Visible Game']);

        $response = $this->getJson('/api/games')->assertOk();
        $titles = collect($response->json('data'))->pluck('title');
        $this->assertContains('Visible Game', $titles->all());
        $this->assertNotContains('Hidden Game', $titles->all());
    }

    public function test_game_show_returns_game_by_slug(): void
    {
        $game = Game::factory()->create(['slug' => 'my-game']);

        $this->getJson('/api/games/my-game')
            ->assertOk()
            ->assertJsonPath('data.slug', 'my-game');
    }

    public function test_game_show_does_not_expose_copy_owner(): void
    {
        $game = Game::factory()->create(['slug' => 'owned-game']);
        Copy::factory()->create(['game_id' => $game->id, 'owner' => 'Familie Huber']);

        $response = $this->getJson('/api/games/owned-game')->assertOk();

        $response->assertJsonPath('data.copies.0.condition', 'NEW');
        $response->assertJsonMissingPath('data.copies.0.owner');
    }

    public function test_game_show_returns_404_for_inactive(): void
    {
        Game::factory()->inactive()->create(['slug' => 'inactive-game']);

        $this->getJson('/api/games/inactive-game')->assertNotFound();
    }

    public function test_mechanics_index_returns_list(): void
    {
        Mechanic::factory()->count(3)->create();

        $this->getJson('/api/mechanics')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_packages_index_returns_list(): void
    {
        Package::factory()->count(2)->create();

        $this->getJson('/api/packages')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_package_show_by_slug(): void
    {
        Package::factory()->create(['slug' => 'starter-pack']);

        $this->getJson('/api/packages/starter-pack')
            ->assertOk()
            ->assertJsonPath('data.slug', 'starter-pack');
    }

    public function test_loan_settings_returns_settings(): void
    {
        LoanSetting::factory()->create();

        $this->getJson('/api/loan-settings')->assertOk();
    }

    public function test_languages_index_returns_list(): void
    {
        Language::factory()->count(2)->create();

        $this->getJson('/api/languages')
            ->assertOk()
            ->assertJsonStructure(['*' => ['id', 'name']]);
    }

    public function test_terms_returns_latest_version(): void
    {
        TermsVersion::firstOrCreate(
            ['version' => '1.0'],
            ['content' => 'Terms content', 'published_at' => now()]
        );

        $this->getJson('/api/terms')
            ->assertOk()
            ->assertJsonStructure(['version', 'content']);
    }

    public function test_privacy_returns_latest_version(): void
    {
        PrivacyVersion::firstOrCreate(
            ['version' => '1.0'],
            ['content' => 'Privacy content', 'published_at' => now()]
        );

        $this->getJson('/api/privacy')
            ->assertOk()
            ->assertJsonStructure(['version', 'content']);
    }

    public function test_latest_terms_describe_the_pricing_model(): void
    {
        $content = $this->getJson('/api/terms')->assertOk()->json('content');

        $this->assertStringContainsString('kleines Spiel: 3 Token', $content);
        $this->assertStringContainsString('großes Spiel: 10 Token', $content);
        $this->assertStringContainsString('erste Verlängerung ist kostenlos', $content);
        $this->assertStringNotContainsString('Zusätzlich zu den Token nach §5', $content);
    }

    public function test_latest_terms_cover_membership_tokens_cancellation_and_withdrawal(): void
    {
        $content = $this->getJson('/api/terms')->assertOk()->assertJsonPath('version', '1.4')->json('content');

        $this->assertStringContainsString('24,00 €', $content);
        $this->assertStringContainsString('ab 18 Jahren', $content);
        $this->assertStringContainsString('zwölf Monate nach ihrer Gutschrift', $content);
        $this->assertStringContainsString('Bearbeitungsgebühr von derzeit 2,00 €', $content);
        $this->assertStringContainsString('mindestens 30 Tage zurückliegt', $content);
        $this->assertStringContainsString('3 Token pro angefangener Woche', $content);
        $this->assertStringContainsString('7 Tage für dieses Mitglied zurückgehalten', $content);
        $this->assertStringContainsString('innerhalb von 14 Tagen ab dem Kauf', $content);
        $this->assertStringContainsString('Vereinsstatuten', $content);
    }

    public function test_latest_privacy_policy_covers_mollie_and_bank_details(): void
    {
        $content = $this->getJson('/api/privacy')->assertOk()->assertJsonPath('version', '1.4')->json('content');

        $this->assertStringContainsString('Mollie B.V.', $content);
        $this->assertStringNotContainsString('Stripe', $content);
        $this->assertStringContainsString('IBAN', $content);
        $this->assertStringContainsString('Bonus-Token', $content);
        $this->assertStringContainsString('Stand: Dezember 2026', $content);
        $this->assertStringContainsString('alle.unsere.abenteuer@gmail.com', $content);
        $this->assertStringContainsString('https://alle-unsere-abenteuer.at', $content);
        $this->assertStringContainsString('Resend', $content);
        $this->assertStringNotContainsString('beispiel.at', $content);
        $this->assertStringContainsString('AUA-Alle.Unsere.Abenteuer', $content);
        $this->assertStringContainsString('St. Pölten', $content);
        // 1.3 amendments carried over into 1.4
        $this->assertStringContainsString('Zum Bezahlen werden Sie auf eine Seite von Mollie weitergeleitet', $content);
    }

    public function test_latest_privacy_policy_covers_guest_donations(): void
    {
        $content = $this->getJson('/api/privacy')->assertOk()->json('content');

        $this->assertStringContainsString('k) Sachspenden', $content);
        $this->assertStringContainsString('auch ohne Benutzerkonto', $content);
        $this->assertStringContainsString('– Spendenanfragen:', $content);
    }

    public function test_cookies_returns_latest_version(): void
    {
        CookieVersion::firstOrCreate(
            ['version' => '1.0'],
            ['content' => 'Cookie content', 'published_at' => now()]
        );

        $this->getJson('/api/cookies')
            ->assertOk()
            ->assertJsonStructure(['version', 'content']);
    }

    public function test_cookie_policy_matches_what_the_site_stores(): void
    {
        $content = $this->getJson('/api/cookies')->assertOk()->assertJsonPath('version', '1.0')->json('content');

        // Every key the frontend writes to localStorage/sessionStorage is listed
        foreach (['auth_token', 'auth_user', 'theme', 'last_pickup_location', 'payment_return_to'] as $key) {
            $this->assertStringContainsString("Name: {$key}", $content);
        }
        // Gone: cookies the site never set, and leftover placeholders
        foreach (['XSRF-TOKEN', 'nuxt-color-mode', 'i18n', '[Vereinsname]', 'beispiel.at'] as $stale) {
            $this->assertStringNotContainsString($stale, $content);
        }
        $this->assertStringContainsString('Mollie B.V.', $content);
        $this->assertStringContainsString('alle.unsere.abenteuer@gmail.com', $content);
        $this->assertStringContainsString('AUA-Alle.Unsere.Abenteuer', $content);
    }

    public function test_events_requires_auth(): void
    {
        $this->getJson('/api/events')->assertUnauthorized();
    }

    public function test_events_returns_list_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Event::factory()->count(2)->create();

        $this->actingAs($user)
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }
}
