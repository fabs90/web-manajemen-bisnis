<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\UserVerificationController;
use App\Http\Requests\Auth\LoginRequest;
use App\Mail\MailSend;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = Auth::user();

        switch ($user->role) {
            // Check is admin
            case 'superadmin':
                return redirect()->intended(
                    route('superadmin.index', absolute: false),
                );
            case 'ukm':
            case 'nelayan':
            case 'koperasi':
                if ($user->is_verified) {
                    return redirect()->intended(
                        route('dashboard', absolute: false),
                    );
                } else {
                    $hasActiveOtp = $user->otp !== null
                        && $user->otp_expires_at !== null
                        && Carbon::now('Asia/Makassar')->lt(Carbon::parse($user->otp_expires_at, 'Asia/Makassar'));

                    if (! $hasActiveOtp) {
                        $plainOtp = (string) random_int(100000, 999999);
                        $user->otp = hash('sha256', $plainOtp);
                        $user->otp_expires_at = Carbon::now('Asia/Makassar')->addMinutes(30);
                        $user->save();

                        Mail::to($user->email)->send(
                            new MailSend(
                                $plainOtp,
                                $user->name,
                                $user->email,
                                UserVerificationController::verificationLinkFor($user),
                            ),
                        );
                    }

                    return redirect()
                        ->route('account-verification.show')
                        ->with('verification_email', $user->email)
                        ->with(
                            'status',
                            'Silakan masukkan kode OTP yang telah kami kirim ke email Anda.',
                        );
                }
            default:
                return redirect()->intended(
                    route('dashboard', absolute: false),
                );
        }
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Anda berhasil logout!');
    }
}
