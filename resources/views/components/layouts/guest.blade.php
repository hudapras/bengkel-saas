<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Autentikasi' }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ios-mesh-bg min-h-full font-sans text-slate-900 antialiased">
    <div class="flex min-h-screen flex-col justify-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-[18px] bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-[0_12px_28px_-6px_rgba(37,99,235,0.45),inset_0_1px_0_rgba(255,255,255,0.45)]">
                <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 11-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 004.486-6.336l-3.276 3.277a3.004 3.004 0 01-2.25-2.25l3.276-3.276a4.5 4.5 0 00-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085" />
                </svg>
            </div>
            <h1 class="mt-4 text-center text-xl font-bold tracking-tight text-slate-900">
                Bengkel Management System
            </h1>
            <p class="mt-1 text-center text-xs font-medium text-slate-500">
                Platform Operasional Bengkel Multi-Tenant & Multi-Cabang
            </p>
        </div>

        <div class="mt-7 sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bms-card px-6 py-8 sm:px-8">
                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-200/90 bg-emerald-50/80 px-4 py-3 text-xs font-medium text-emerald-800 backdrop-blur-md">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-200/90 bg-rose-50/80 px-4 py-3 text-xs text-rose-800 backdrop-blur-md">
                        <div class="font-semibold">Periksa kembali isian Anda:</div>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
