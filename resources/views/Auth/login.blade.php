@extends('layouts.guest')

@section('title', 'Login - Curve x GHL Sync')

@section('content')
<div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-sm p-7 sm:p-8 space-y-6">
    {{-- Mobile Brand Header --}}
    <div class="lg:hidden flex items-center gap-3">
        <span class="w-9 h-9 rounded-lg bg-[#f26522] text-white font-bold text-sm flex items-center justify-center">
            C
        </span>
        <div>
            <p class="text-sm font-bold text-[#0b2239]">Curve x GHL Sync</p>
            <p class="text-xs text-slate-500">Admin Sign In</p>
        </div>
    </div>

    <div class="space-y-1.5">
        <h2 class="text-2xl font-bold tracking-tight text-[#0b2239]">Welcome back</h2>
        <p class="text-sm text-slate-500">Enter your admin credentials to access the dashboard.</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ Route::has('login') ? route('login') : '/login' }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-[#0b2239] mb-1.5">
                Email address
            </label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                autocomplete="username" placeholder="admin@curveghlsync.com"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#f26522] focus:outline-none focus:ring-2 focus:ring-[#f26522]/20 transition">
        </div>

        <div>
            <div class="flex items-center justify-between mb-1.5">
                <label for="password" class="block text-sm font-medium text-[#0b2239]">
                    Password
                </label>
                <button type="button"
                    onclick="const input = document.getElementById('password'); input.type = input.type === 'password' ? 'text' : 'password'; this.textContent = input.type === 'password' ? 'Show' : 'Hide';"
                    class="text-xs font-medium text-[#f26522] hover:text-[#d95516] cursor-pointer">
                    Show
                </button>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                placeholder="••••••••••••"
                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#f26522] focus:outline-none focus:ring-2 focus:ring-[#f26522]/20 transition">
        </div>

        <div class="flex items-center justify-between pt-1">
            <label class="inline-flex items-center gap-2 text-sm text-slate-600 cursor-pointer select-none">
                <input type="checkbox" name="remember" {{ old('remember') ? 'checked' : '' }}
                    class="rounded border-slate-300 text-[#f26522] focus:ring-[#f26522]">
                <span>Remember me</span>
            </label>
        </div>

        <button type="submit"
            class="w-full rounded-xl bg-[#f26522] hover:bg-[#d95516] active:bg-[#c44b10] text-white font-semibold text-sm py-2.5 px-4 shadow-sm transition cursor-pointer">
            Sign In
        </button>
    </form>
</div>
@endsection