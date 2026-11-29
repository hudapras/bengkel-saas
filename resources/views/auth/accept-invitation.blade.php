<x-layouts.guest title="Terima Undangan Pengguna">
    <h2 class="text-base font-semibold text-slate-900">Undangan Bergabung</h2>
    <p class="mt-1 mb-5 text-xs text-slate-500">
        Anda diundang ke <strong>{{ $invitation->tenant?->name }}</strong> sebagai <strong>{{ $invitation->role?->name }}</strong> ({{ $invitation->email }}).
    </p>

    @if ($invitation->isAccepted())
        <div class="rounded-lg bg-slate-100 p-4 text-xs text-slate-700">
            Undangan ini sudah pernah diaktifkan. Silakan <a href="{{ route('login') }}" class="font-semibold text-indigo-600 underline">masuk di sini</a>.
        </div>
    @elseif ($invitation->isExpired())
        <div class="rounded-lg bg-rose-50 p-4 text-xs text-rose-700">
            Masa berlaku tautan undangan ini telah berakhir. Hubungi pemilik/admin bengkel untuk mengirim undangan baru.
        </div>
    @else
        <form method="POST" action="{{ route('invitations.accept', $token) }}" class="space-y-4">
            @csrf
            <div>
                <label class="bms-label">Nama Lengkap</label>
                <input type="text" value="{{ $invitation->name }}" disabled class="bms-input bg-slate-100">
            </div>

            <div>
                <label for="password" class="bms-label">Atur Kata Sandi Akun</label>
                <input id="password" type="password" name="password" required class="bms-input" placeholder="Minimal 8 karakter">
            </div>

            <div>
                <label for="password_confirmation" class="bms-label">Konfirmasi Kata Sandi</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required class="bms-input">
            </div>

            <button type="submit" class="bms-btn-primary w-full">Aktifkan Akun & Masuk</button>
        </form>
    @endif
</x-layouts.guest>
