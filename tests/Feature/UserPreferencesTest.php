<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_update_preferences(): void
    {
        $response = $this->putJson('/api/user/preferences', [
            'language' => 'en',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_authenticated_user_info_includes_preferences(): void
    {
        $user = User::factory()->create();
        UserPreference::factory()->for($user)->create([
            'settings' => [
                'language' => 'pt-BR',
                'theme' => 'dark',
            ],
        ]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/user/me');

        $response->assertOk()
            ->assertJsonPath('settings.language', 'pt-BR')
            ->assertJsonPath('settings.theme', 'dark');
    }

    public function test_authenticated_user_info_returns_empty_preferences_when_not_set(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/user/me');

        $response->assertOk()
            ->assertJsonPath('settings', []);
    }

    public function test_authenticated_user_can_create_preferences(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/user/preferences', [
            'language' => 'en',
            'theme' => 'dark',
            'notification' => true,
            'push_notification' => false,
            'share_location_with_messages' => true,
            'geolocation' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('settings.language', 'en')
            ->assertJsonPath('settings.theme', 'dark')
            ->assertJsonPath('settings.notification', true)
            ->assertJsonPath('settings.push_notification', false)
            ->assertJsonPath('settings.share_location_with_messages', true)
            ->assertJsonPath('settings.geolocation', false);

        $this->assertDatabaseCount('user_preferences', 1);
        $this->assertSame([
            'language' => 'en',
            'theme' => 'dark',
            'notification' => true,
            'push_notification' => false,
            'share_location_with_messages' => true,
            'geolocation' => false,
        ], $user->preference()->firstOrFail()->settings);
    }

    public function test_authenticated_user_can_partially_update_preferences(): void
    {
        $user = User::factory()->create();
        UserPreference::factory()->for($user)->create([
            'settings' => [
                'language' => 'en',
                'theme' => 'light',
                'notification' => true,
            ],
        ]);
        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/user/preferences', [
            'theme' => 'auto',
        ]);

        $response->assertOk();
        $this->assertDatabaseCount('user_preferences', 1);
        $this->assertSame([
            'language' => 'en',
            'theme' => 'auto',
            'notification' => true,
        ], $user->preference()->firstOrFail()->settings);
    }

    public function test_update_rejects_invalid_values_and_unknown_preferences(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->putJson('/api/user/preferences', [
            'theme' => 'system',
            'notification' => 1,
            'unsupported_preference' => true,
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'theme',
                'notification',
                'unsupported_preference',
            ]);
        $this->assertDatabaseCount('user_preferences', 0);
    }
}
