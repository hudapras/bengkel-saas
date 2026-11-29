<x-layouts.guest title="Lupa Kata Sandi">
    <h2 class="text-base font-semibold text-slate-900">Atur Ulang Kata Sandi</h2>
    <p class="mt-1 mb-6 text-xs text-slate-500">Masukkan email terdaftar Anda untuk menerima tautan pemulihan kata sandi.</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="bms-label">Alamat Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="bms-input">
        </div>

        <button type="submit" class="bms-btn-primary w-full">Kirim Tautan Pemulihan</button>
    </form>

    <div class="mt-5 text-center">
        <a href="{{ route('login') }}" class="text-xs font-medium text-slate-600 hover:text-indigo-600">Kembali ke halaman masuk</a>
    </div>
</x-layouts.guest>
