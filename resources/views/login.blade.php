@extends('ui-shell::layouts.public', ['pageTitle' => __('identity-ui::auth.sign_in')])

@section('content')
    <section class="mx-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8" aria-labelledby="login-heading">
        <x-identity-ui::login-heading />

        @if (session()->has('identity-ui.status'))
            <p role="status" class="mt-4 rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-950">{{ __(session('identity-ui.status')) }}</p>
        @endif

        <x-ui-shell::ui-slot name="identity-ui.login.before" />

        <form method="post" action="{{ route('identity-ui.login.store') }}" class="mt-6 space-y-5">
            @csrf
            <div>
                <label class="block text-sm font-semibold" for="login-identifier">{{ $loginLabel }}</label>
                <input id="login-identifier" name="{{ $loginField }}" type="{{ match ($loginField) { 'email' => 'email', 'mobile' => 'tel', default => 'text' } }}" value="{{ old($loginField) }}"
                    required autocomplete="username" @error($loginField) aria-invalid="true" aria-describedby="login-identifier-error" @enderror
                    class="mt-2 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 focus:border-teal-700 focus:outline-2 focus:outline-teal-700">
                @error($loginField)
                    <p role="alert" id="login-identifier-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-semibold" for="login-password">{{ __('identity-ui::auth.password') }}</label>
                <input id="login-password" name="password" type="password" required autocomplete="current-password"
                    @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror
                    class="mt-2 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 focus:border-teal-700 focus:outline-2 focus:outline-teal-700">
                @error('password')
                    <p role="alert" id="login-password-error" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
            @if ($rememberEnabled)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="remember" value="1" @error('remember') aria-invalid="true" aria-describedby="login-remember-error" @enderror class="size-4 accent-teal-700">
                    {{ __('identity-ui::auth.remember_me') }}
                </label>
                @error('remember')
                    <p role="alert" id="login-remember-error" class="text-sm text-red-700">{{ $message }}</p>
                @enderror
            @endif
            <button type="submit" class="w-full rounded-md bg-teal-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-800">
                {{ __('identity-ui::auth.sign_in') }}
            </button>
            <x-ui-shell::ui-slot name="identity-ui.login.actions" />
        </form>

        <x-ui-shell::ui-slot name="identity-ui.login.after" />
    </section>
@endsection
