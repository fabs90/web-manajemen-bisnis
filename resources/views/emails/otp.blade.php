<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Kode Verifikasi Akun</title>
</head>

<body style="font-family: Arial, sans-serif; background-color: #f9fafb; padding: 20px;">
    <div
        style="max-width: 500px; margin: auto; background: #ffffff; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <h2 style="color: #111827;">Halo, {{ $name }} - {{ $email }}👋</h2>

        <p>Terima kasih telah mendaftar di website TRANSDIGITAL. Berikut adalah kode verifikasi (OTP) untuk akun Anda:</p>

        <div style="text-align: center; margin: 30px 0;">
            <span style="font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #2563eb;">
                {{ $otp }}
            </span>
        </div>

        @if (! empty($verificationUrl))
            <div style="text-align: center; margin: 24px 0;">
                <a href="{{ $verificationUrl }}"
                    style="display: inline-block; background-color: #2563eb; color: #ffffff; text-decoration: none; font-weight: 600; padding: 12px 24px; border-radius: 8px;">
                    Buka Halaman Verifikasi OTP
                </a>
            </div>

            <p style="font-size: 13px; color: #4b5563; word-break: break-all;">
                Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
                <a href="{{ $verificationUrl }}" style="color: #2563eb;">{{ $verificationUrl }}</a>
            </p>
        @endif

        <p>Kode dan tautan ini akan kadaluarsa dalam <strong>30 menit</strong>.</p>

        <p>Jika Anda tidak meminta kode ini, abaikan saja email ini.</p>

        <br>
        <p>Salam,</p>
        <p><strong>Web Manajemen Bisnis (TRANSDIGITAL)💖</strong></p>
    </div>
</body>

</html>
