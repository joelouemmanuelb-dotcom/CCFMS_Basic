<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff Login - {{ config('app.name') }}</title>
    <script>try { if (localStorage.getItem('ccfms-theme') === 'dark') document.documentElement.classList.add('dark'); } catch (_) {}</script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
    <main class="mx-auto flex min-h-screen max-w-md items-center px-6">
        <section class="w-full rounded-xl bg-white p-8 shadow-sm">
            <div class="mb-6 flex items-center justify-between gap-4"><h1 class="text-2xl font-semibold">Staff Login</h1><button type="button" data-theme-toggle aria-pressed="false" aria-label="Switch to dark theme" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50"><span data-theme-label>Light mode</span></button></div>

            <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="identifier" class="mb-1 block text-sm font-medium">Username, Email, or Employee ID</label>
                    <input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" required autofocus autocomplete="username" class="w-full rounded-md border border-gray-300 px-3 py-2">
                    @error('identifier')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password" class="w-full rounded-md border border-gray-300 px-3 py-2">
                    @error('password')
                        <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="w-full rounded-md bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800">Sign in</button>
            </form>
        </section>
    </main>
</body>
</html>
