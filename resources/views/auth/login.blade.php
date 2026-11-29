<x-layouts.guest title="Masuk ke Akun">
    <h2 class="text-base font-semibold text-slate-900">Masuk ke Ruang Kerja</h2>
    <p class="mt-1 mb-6 text-xs text-slate-500">Masukkan email dan kata sandi resmi Anda untuk melanjutkan.</p>

    <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="bms-label">Alamat Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="bms-input" placeholder="nama@bengkel.id">
        </div>

        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="bms-label">Kata Sandi</label>
                <a href="{{ route('password.request') }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-500">Lupa kata sandi?</a>
            </div>
            <input id="password" type="password" name="password" required class="bms-input" placeholder="••••••••">
        </div>

        <div class="flex items-center gap-2">
            <input id="remember" type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
            <label for="remember" class="text-xs text-slate-600">Ingat sesi perangkat ini</label>
        </div>

        <button type="submit" class="bms-btn-primary w-full">Masuk Sekarang</button>
    </form>

    @if (!app()->isProduction())
        <div class="mt-6 rounded-2xl border border-white/85 bg-white/55 p-3.5 text-[11px] text-slate-600 backdrop-blur-md">
            <div class="font-semibold text-slate-800 mb-1">Akun Demo Pengembangan (Local/Dev Seed):</div>
            <div>Super Admin: <code class="text-indigo-700">superadmin@bms-demo.test</code></div>
            <div>Owner Bengkel A: <code class="text-indigo-700">owner@majujaya.demo.test</code></div>
            <div>Owner Bengkel B: <code class="text-indigo-700">owner@sentosamotor.demo.test</code></div>
            <div>Password Demo: <code class="text-indigo-700">Password123!</code></div>
        </div>
    @endif
</x-layouts.guest>
