<?php

namespace App\Services;

use App\Models\EmailVerificationOtp;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

/**
 * One-time passcodes for email verification.
 *
 * Codes are 6 digits, stored only as HMAC-SHA256 hashes, expire after
 * 10 minutes, lock after 5 wrong attempts, and cannot be re-sent within
 * a 60-second cooldown. Only the latest code per user is ever usable.
 */
class EmailOtpService
{
    /**
     * Generate a fresh code for the user, invalidating any previous ones.
     *
     * @throws DomainException when called inside the resend cooldown window
     */
    public function generate(User $user): string
    {
        $latest = EmailVerificationOtp::where('user_id', $user->id)->latest()->first();
        if ($latest && $latest->created_at->gt(now()->subSeconds(EmailVerificationOtp::RESEND_COOLDOWN_SECONDS))) {
            throw new DomainException('Please wait '.EmailVerificationOtp::RESEND_COOLDOWN_SECONDS.' seconds before requesting another code.');
        }

        return DB::transaction(function () use ($user) {
            EmailVerificationOtp::where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            EmailVerificationOtp::create([
                'user_id' => $user->id,
                'code_hash' => $this->hash($user, $code),
                'expires_at' => now()->addMinutes(EmailVerificationOtp::EXPIRY_MINUTES),
                'attempts' => 0,
            ]);

            return $code;
        });
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function verify(User $user, string $code): array
    {
        $otp = EmailVerificationOtp::active()->where('user_id', $user->id)->first();

        if (! $otp) {
            return ['success' => false, 'message' => 'No valid verification code found. Please request a new code.'];
        }

        if (hash_equals($otp->code_hash, $this->hash($user, trim($code)))) {
            $otp->forceFill(['consumed_at' => now()])->save();
            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now()])->save();
                event(new Verified($user));
            }

            return ['success' => true, 'message' => 'Email verified.'];
        }

        $otp->increment('attempts');
        if ($otp->attempts >= EmailVerificationOtp::MAX_ATTEMPTS) {
            $otp->forceFill(['consumed_at' => now()])->save();

            return ['success' => false, 'message' => 'Too many incorrect attempts. Please request a new code.'];
        }

        $remaining = EmailVerificationOtp::MAX_ATTEMPTS - $otp->attempts;

        return ['success' => false, 'message' => "Incorrect code. {$remaining} attempt(s) remaining."];
    }

    private function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.':'.$user->email.':'.trim($code), (string) config('app.key'));
    }
}
