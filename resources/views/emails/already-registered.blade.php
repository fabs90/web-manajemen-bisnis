<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Pemberitahuan Akun Sudah Terdaftar</title>
</head>

<body style="font-family: Arial, sans-serif; background-color: #f9fafb; padding: 20px;">
    <div
        style="max-width: 500px; margin: auto; background: #ffffff; border-radius: 10px; padding: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <h2 style="color: #111827;">Halo, {{ $name }}</h2>

        <p>Kami menerima permintaan pendaftaran akun di TRANSDIGITAL menggunakan alamat email <strong>{{ $email }}</strong>, namun email ini sudah terdaftar pada akun yang ada.</p>

        <p>Jika Anda lupa kata sandi untuk masuk ke akun Anda, silakan klik tombol di bawah ini untuk mengatur ulang kata sandi:</p>

        <div style="text-align: center; margin: 30px 0;">
            <a href="{{ $resetUrl }}"
                style="display: inline-block; background-color: #2563eb; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold;">
                Reset Kata Sandi
            </a>
        </div>

        <p style="font-size: 13px; color: #4b5563;">Jika tombol di atas tidak berfungsi, salin dan tempel tautan berikut di browser Anda:</p>
        <p style="font-size: 12px; word-break: break-all; color: #2563eb;">{{ $resetUrl }}</p>

        <p>Jika Anda tidak merasa melakukan pendaftaran ini, abaikan saja email ini. Akun Anda tetap aman.</p>

        <br>
        <p>Salam,</p>
        <p><strong>Web Manajemen Bisnis (TRANSDIGITAL)</strong></p>
    </div>
</body>

</html>
