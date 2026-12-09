<?php

namespace App\Http\Controllers;

use App\Services\EmailOtpService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationOtpController extends Controller
{
    public function __construct(private EmailOtpService $otp) {}

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended('/dashboard');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $result = $this->otp->verify($user, $data['code']);
        if (! $result['success']) {
            return back()->withErrors(['code' => $result['message']])->withInput();
        }

        return redirect()->intended('/dashboard')->with('success', 'Email verified — welcome to AldidsBuy.');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended('/dashboard');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (DomainException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return back()->with('status', 'verification-code-sent');
    }
}
