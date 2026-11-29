<x-layouts.guest title="Kata Sandi Baru">
    <h2 class="text-base font-semibold text-slate-900">Buat Kata Sandi Baru</h2>
    <p class="mt-1 mb-6 text-xs text-slate-500">Gunakan minimal 8 karakter yang kuat.</p>

    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="bms-label">Alamat Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required class="bms-input">
        </div>

        <div>
            <label for="password" class="bms-label">Kata Sandi Baru</label>
            <input id="password" type="password" name="password" required class="bms-input">
        </div>

        <div>
            <label for="password_confirmation" class="bms-label">Konfirmasi Kata Sandi Baru</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required class="bms-input">
        </div>

        <button type="submit" class="bms-btn-primary w-full">Simpan Kata Sandi</button>
    </form>
</x-layouts.guest>
