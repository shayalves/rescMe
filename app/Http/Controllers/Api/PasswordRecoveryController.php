<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\ValidateRecoveryCodeRequest;
use App\Mail\AccountRecoveryCodeMail;
use App\Models\AccountRecoveryCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PasswordRecoveryController extends Controller
{
    private const CODE_LIFETIME_MINUTES = 15;

    private const MAX_ATTEMPTS = 5;

    public function sendCode(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $user = User::where('email', $email)->first();

        if ($user) {
            $code = (string) random_int(100000, 999999);

            AccountRecoveryCode::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'code_hash' => Hash::make($code),
                    'attempts' => 0,
                    'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                    'verified_at' => null,
                    'reset_token_hash' => null,
                ],
            );

            Mail::to($user)->locale($this->preferredLocale($request))->send(
                new AccountRecoveryCodeMail($code, self::CODE_LIFETIME_MINUTES),
            );
        }

        return response()->json([
            'message' => 'If the email is registered, a recovery code has been sent.',
        ], 202);
    }

    private function preferredLocale(ForgotPasswordRequest $request): string
    {
        $locale = $request->getPreferredLanguage(['pt-BR', 'pt', 'es', 'en']) ?? 'en';

        return str_starts_with($locale, 'pt') ? 'pt_BR' : $locale;
    }

    public function validateCode(ValidateRecoveryCodeRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $code = $request->validated('code');

        $resetToken = DB::transaction(function () use ($email, $code): ?string {
            $user = User::where('email', $email)->first();

            if (! $user) {
                return null;
            }

            $recovery = AccountRecoveryCode::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $this->isCodeUsable($recovery)) {
                return null;
            }

            if (! Hash::check($code, $recovery->code_hash)) {
                $recovery->increment('attempts');

                return null;
            }

            $token = Str::random(64);
            $recovery->forceFill([
                'verified_at' => now(),
                'reset_token_hash' => Hash::make($token),
            ])->save();

            return $token;
        });

        if (! $resetToken) {
            return response()->json([
                'message' => 'The recovery code is invalid or has expired.',
            ], 422);
        }

        return response()->json([
            'message' => 'Recovery code validated successfully.',
            'token' => $resetToken,
            'expires_in' => self::CODE_LIFETIME_MINUTES * 60,
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $resetWasCompleted = DB::transaction(function () use ($request): bool {
            $user = User::where('email', $request->validated('email'))->first();

            if (! $user) {
                return false;
            }

            $recovery = AccountRecoveryCode::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $recovery
                || ! $recovery->verified_at
                || $recovery->expires_at->isPast()
                || ! $recovery->reset_token_hash
                || ! Hash::check($request->validated('token'), $recovery->reset_token_hash)) {
                return false;
            }

            $user->forceFill(['password' => $request->validated('password')])->save();
            $user->tokens()->delete();
            $recovery->delete();

            return true;
        });

        if (! $resetWasCompleted) {
            return response()->json([
                'message' => 'The recovery token is invalid or has expired.',
            ], 422);
        }

        return response()->json([
            'message' => 'Password updated successfully.',
        ]);
    }

    private function isCodeUsable(?AccountRecoveryCode $recovery): bool
    {
        return $recovery !== null
            && $recovery->verified_at === null
            && $recovery->expires_at->isFuture()
            && $recovery->attempts < self::MAX_ATTEMPTS;
    }
}
