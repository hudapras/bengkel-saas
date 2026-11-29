<!DOCTYPE html>
<html lang="id">
<body style="font-family: Arial, sans-serif; color: #1e293b; line-height: 1.6;">
    <h2>Undangan Bergabung — {{ $tenant->name }}</h2>
    <p>Halo <strong>{{ $invitation->name }}</strong>,</p>
    <p>Anda telah diundang untuk bergabung ke sistem manajemen bengkel <strong>{{ $tenant->name }}</strong>.</p>
    <p>Silakan klik tautan di bawah ini untuk mengatur kata sandi dan mengaktifkan akun Anda:</p>
    <p>
        <a href="{{ $acceptUrl }}" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:6px;">
            Terima Undangan & Atur Kata Sandi
        </a>
    </p>
    <p style="font-size:12px;color:#64748b;">
        Tautan ini berlaku hingga {{ $invitation->expires_at->format('d M Y H:i') }}.
    </p>
</body>
</html>
