<?php

namespace Tests\Feature;

use App\Mail\AccountRecoveryCodeMail;
use App\Models\AccountRecoveryCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_a_recovery_code_without_revealing_it_in_the_response(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $response = $this->withHeader('Accept-Language', 'pt-BR')->postJson('/api/user/password/recovery', [
            'email' => $user->email,
        ]);

        $response->assertAccepted()
            ->assertJsonMissingPath('code');

        Mail::assertSent(AccountRecoveryCodeMail::class, function (AccountRecoveryCodeMail $mail) use ($user): bool {
            $recovery = AccountRecoveryCode::where('user_id', $user->id)->firstOrFail();

            return $mail->hasTo($user->email)
                && $mail->locale === 'pt_BR'
                && preg_match('/^\d{6}$/', $mail->code) === 1
                && Hash::check($mail->code, $recovery->code_hash)
                && $recovery->attempts === 0;
        });
    }

    public function test_recovery_email_has_a_shared_layout_and_explains_the_request_origin(): void
    {
        $mail = (new AccountRecoveryCodeMail('123456', 15))->locale('pt_BR');

        $mail->assertSeeInHtml('RescMe');
        $mail->assertSeeInHtml('Esta mensagem foi enviada a pedido do próprio usuário.');
        $mail->assertSeeInHtml('Acesse o site da RescMe');
    }

    public function test_it_returns_the_same_response_when_the_email_is_not_registered(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/user/password/recovery', [
            'email' => 'missing@example.com',
        ]);

        $response->assertAccepted();
        $this->assertDatabaseCount('account_recovery_codes', 0);
        Mail::assertNothingSent();
    }

    public function test_it_validates_a_recovery_code_and_issues_a_single_use_reset_token(): void
    {
        $user = User::factory()->create();
        $recovery = $this->createRecovery($user, '123456');

        $response = $this->postJson('/api/user/password/recovery/validate', [
            'email' => $user->email,
            'code' => '123456',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'token', 'expires_in']);

        $token = $response->json('token');
        $recovery->refresh();
        $this->assertNotNull($recovery->verified_at);
        $this->assertTrue(Hash::check($token, $recovery->reset_token_hash));
    }

    public function test_it_counts_an_incorrect_recovery_code_attempt(): void
    {
        $user = User::factory()->create();
        $recovery = $this->createRecovery($user, '123456');

        $this->postJson('/api/user/password/recovery/validate', [
            'email' => $user->email,
            'code' => '654321',
        ])->assertUnprocessable()
            ->assertJson(['message' => 'The recovery code is invalid or has expired.']);

        $this->assertSame(1, $recovery->refresh()->attempts);
        $this->assertNull($recovery->verified_at);
    }

    public function test_it_rejects_an_expired_recovery_code(): void
    {
        $user = User::factory()->create();
        $this->createRecovery($user, '123456', expiresAt: now()->subMinute());

        $this->postJson('/api/user/password/recovery/validate', [
            'email' => $user->email,
            'code' => '123456',
        ])->assertUnprocessable();
    }

    public function test_it_rejects_a_code_after_the_attempt_limit_is_reached(): void
    {
        $user = User::factory()->create();
        $recovery = $this->createRecovery($user, '123456');
        $recovery->forceFill(['attempts' => 5])->save();

        $this->postJson('/api/user/password/recovery/validate', [
            'email' => $user->email,
            'code' => '123456',
        ])->assertUnprocessable();

        $this->assertNull($recovery->refresh()->verified_at);
    }

    public function test_it_updates_the_password_and_revokes_sessions_with_a_valid_reset_token(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword1!')]);
        $user->createToken('android-app');
        $token = 'a'.str_repeat('1', 63);
        $this->createRecovery($user, '123456', resetToken: $token, verified: true);

        $response = $this->postJson('/api/user/password/recovery/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewPassword1!',
            'password_confirmation' => 'NewPassword1!',
        ]);

        $response->assertOk();
        $this->assertTrue(Hash::check('NewPassword1!', $user->refresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('account_recovery_codes', ['user_id' => $user->id]);
    }

    public function test_it_does_not_update_the_password_with_an_invalid_reset_token(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword1!')]);
        $this->createRecovery($user, '123456', resetToken: 'b'.str_repeat('2', 63), verified: true);

        $this->postJson('/api/user/password/recovery/reset', [
            'email' => $user->email,
            'token' => 'c'.str_repeat('3', 63),
            'password' => 'NewPassword1!',
            'password_confirmation' => 'NewPassword1!',
        ])->assertUnprocessable();

        $this->assertTrue(Hash::check('OldPassword1!', $user->refresh()->password));
        $this->assertDatabaseHas('account_recovery_codes', ['user_id' => $user->id]);
    }

    private function createRecovery(
        User $user,
        string $code,
        mixed $expiresAt = null,
        ?string $resetToken = null,
        bool $verified = false,
    ): AccountRecoveryCode {
        return AccountRecoveryCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt ?? now()->addMinutes(15),
            'verified_at' => $verified ? now() : null,
            'reset_token_hash' => $resetToken ? Hash::make($resetToken) : null,
        ]);
    }
}
