<?php

namespace App\Http\Controllers;

use App\Mail\MailSend;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class UserVerificationController extends Controller
{
    public static function verificationLinkFor(User $user): string
    {
        return URL::temporarySignedRoute(
            'account-verification.link.show',
            now()->addMinutes(30),
            [
                'user' => $user->id,
                'hash' => sha1($user->email),
            ],
        );
    }

    public function show(): View|RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()
                ->route('login')
                ->with('errors', 'Silakan login terlebih dahulu');
        }

        $user = Auth::user();

        return view('auth.verify-account', [
            'user' => $user,
            'verifyAction' => route('account-verification.store'),
            'resendAction' => route('account-verification.resend'),
            'canResetEmail' => true,
        ]);
    }

    public function showFromLink(User $user, string $hash): View|RedirectResponse
    {
        if (! hash_equals(sha1($user->email), $hash)) {
            abort(403);
        }

        if ($user->is_verified) {
            if (Auth::id() === $user->id) {
                return redirect()->route('dashboard');
            }

            return redirect()
                ->route('login')
                ->with('status', 'Akun Anda sudah terverifikasi. Silakan login.');
        }

        return view('auth.verify-account', [
            'user' => $user,
            'verifyAction' => URL::temporarySignedRoute(
                'account-verification.link.store',
                now()->addMinutes(30),
                ['user' => $user->id, 'hash' => $hash],
            ),
            'resendAction' => URL::temporarySignedRoute(
                'account-verification.link.resend',
                now()->addMinutes(30),
                ['user' => $user->id, 'hash' => $hash],
            ),
            'canResetEmail' => Auth::id() === $user->id,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        return $this->verifyOtpForUser($request, $request->user(), loginAfterVerify: false);
    }

    public function verifyFromLink(Request $request, User $user, string $hash): RedirectResponse
    {
        if (! hash_equals(sha1($user->email), $hash)) {
            abort(403);
        }

        if ($user->is_verified) {
            return redirect()
                ->route('login')
                ->with('status', 'Akun Anda sudah terverifikasi. Silakan login.');
        }

        return $this->verifyOtpForUser($request, $user, loginAfterVerify: true);
    }

    public function resetEmailView(): View
    {
        return view('auth.reset-email');
    }

    public function resetEmail(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email|unique:users,email,'.$request->user()->id,
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email ini sudah terdaftar. Silakan gunakan email lain.',
        ]);

        $user = $request->user();
        $newEmail = $request->input('email');
        $user->email = $newEmail;
        $user->save();

        return $this->generateAndSendOtp($user);
    }

    public function regenerateOtp(Request $request): RedirectResponse
    {
        return $this->generateAndSendOtp($request->user());
    }

    public function resendFromLink(User $user, string $hash): RedirectResponse
    {
        if (! hash_equals(sha1($user->email), $hash)) {
            abort(403);
        }

        if ($user->is_verified) {
            return redirect()
                ->route('login')
                ->with('status', 'Akun Anda sudah terverifikasi. Silakan login.');
        }

        $this->issueAndSendOtp($user);

        return redirect()
            ->to(self::verificationLinkFor($user))
            ->with('status', 'Kode OTP baru telah berhasil dikirim ke email Anda.');
    }

    public function generateAndSendOtp(User $user): RedirectResponse
    {
        $this->issueAndSendOtp($user);

        return redirect()
            ->route('account-verification.show')
            ->with('status', 'Kode OTP baru telah berhasil dikirim ke email Anda.');
    }

    protected function issueAndSendOtp(User $user): void
    {
        $plainOtp = (string) random_int(100000, 999999);
        $expiresAt = Carbon::now('Asia/Makassar')->addMinutes(30);
        $user->otp = hash('sha256', $plainOtp);
        $user->otp_expires_at = $expiresAt;
        $user->save();

        Mail::to($user->email)->send(
            new MailSend(
                $plainOtp,
                $user->name,
                $user->email,
                self::verificationLinkFor($user),
            ),
        );
    }

    protected function verifyOtpForUser(Request $request, User $user, bool $loginAfterVerify): RedirectResponse
    {
        $otp = $request->input('otp');
        $otpKey = is_array($otp) ? implode('', $otp) : (string) $otp;

        if ($user->otp && hash_equals($user->otp, hash('sha256', $otpKey))) {
            if ($user->otp_expires_at && Carbon::now('Asia/Makassar')->gt($user->otp_expires_at)) {
                return back()->withErrors(['otp' => 'Kode OTP telah kedaluwarsa. Silakan klik "Kirim Ulang OTP".']);
            }

            $user->is_verified = true;
            $user->otp = null;
            $user->otp_expires_at = null;
            $user->email_verified_at = now();
            $user->save();

            if ($loginAfterVerify && Auth::id() !== $user->id) {
                Auth::login($user);
                $request->session()->regenerate();
            }

            return redirect()
                ->route('dashboard.getStarted')
                ->with('success', 'Akun Anda berhasil diverifikasi!');
        }

        return back()->withErrors(['otp' => 'Kode OTP yang Anda masukkan salah atau telah kedaluwarsa. Silakan periksa kembali email Anda.']);
    }
}
