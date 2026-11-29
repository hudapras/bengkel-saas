<x-layouts.app title="Pengaturan Akun">
    <x-ui.breadcrumb :items="[['label' => 'Dashboard', 'url' => $user->isSuperAdmin() ? route('platform.dashboard') : route('dashboard')], ['label' => 'Pengaturan Akun']]" />

    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900">Pengaturan Profil & Keamanan Akun</h1>
        <p class="text-sm text-slate-500">Kelola identitas pribadi dan kata sandi akun Anda.</p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="bms-card p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Informasi Profil</h2>
            <form method="POST" action="{{ route('account.profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="bms-label">Nama Lengkap</label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Alamat Email (Identitas Login)</label>
                    <input type="email" value="{{ $user->email }}" disabled class="bms-input bg-slate-100 text-slate-500">
                </div>
                <div>
                    <label class="bms-label">Nomor Telepon</label>
                    <input type="text" name="phone" value="{{ old('phone', $user->phone) }}" class="bms-input">
                </div>
                <div class="pt-2">
                    <button type="submit" class="bms-btn-primary">Simpan Perubahan Profil</button>
                </div>
            </form>
        </div>

        <div class="bms-card p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Ubah Kata Sandi</h2>
            <form method="POST" action="{{ route('account.password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="bms-label">Kata Sandi Saat Ini</label>
                    <input type="password" name="current_password" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Kata Sandi Baru</label>
                    <input type="password" name="password" required class="bms-input">
                </div>
                <div>
                    <label class="bms-label">Konfirmasi Kata Sandi Baru</label>
                    <input type="password" name="password_confirmation" required class="bms-input">
                </div>
                <div class="pt-2">
                    <button type="submit" class="bms-btn-primary">Perbarui Kata Sandi</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
