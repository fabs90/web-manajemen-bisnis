<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\UserVerificationController;
use App\Http\Requests\Auth\RegisterRequest;
use App\Mail\AlreadyRegisteredMail;
use App\Mail\MailSend;
use App\Models\User;
use Database\Seeders\DefaultAccountSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public const REGISTRATION_SUBMITTED_MESSAGE = 'Langkah berikutnya telah kami kirimkan ke email Anda. Silakan periksa kotak masuk atau folder spam Anda.';

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $existingUser = User::query()
            ->where('email', $validated['email'])
            ->first();

        if ($existingUser !== null) {
            $token = Password::broker()->createToken($existingUser);
            $resetUrl = route('password.reset', [
                'token' => $token,
                'email' => $existingUser->email,
            ]);

            Log::warning('Percobaan pendaftaran dengan email yang sudah terdaftar.', [
                'user_id' => $existingUser->id,
                'email' => $existingUser->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            Mail::to($existingUser->email)->send(
                new AlreadyRegisteredMail($existingUser->name, $existingUser->email, $resetUrl),
            );

            return $this->registrationSubmittedResponse();
        }

        $plainOtp = (string) random_int(100000, 999999);
        $hashedOtp = hash('sha256', $plainOtp);
        $expiresAt = Carbon::now('Asia/Makassar')->addMinutes(30);
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_verified' => false,
            'otp' => $hashedOtp,
            'otp_expires_at' => $expiresAt,
            'alamat' => null,
            'nomor_telepon' => null,
            'logo_perusahaan' => null,
        ]);

        $user->role = $validated['role'] ?? 'ukm';
        $user->is_verified = false;
        $user->remember_token = Str::random(60);
        $user->save();

        DefaultAccountSeeder::seedForUser($user->id);

        event(new Registered($user));

        Log::warning('Pendaftaran akun berhasil.', [
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Mail::to($user->email)->send(
            new MailSend(
                $plainOtp,
                $user->name,
                $user->email,
                UserVerificationController::verificationLinkFor($user),
            ),
        );

        return $this->registrationSubmittedResponse();
    }

    protected function registrationSubmittedResponse(): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->with('status', self::REGISTRATION_SUBMITTED_MESSAGE);
    }
}
