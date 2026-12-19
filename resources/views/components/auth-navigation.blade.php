@auth(config('identity-ui.guard'))
    <form method="post" action="{{ route('logout') }}" {{ $attributes }}>
        @csrf
        <button type="submit" class="rounded-md px-3 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
            {{ __('identity-ui::auth.sign_out') }}
        </button>
    </form>
@else
    <a href="{{ route('login') }}" {{ $attributes->class(['inline-block rounded-md px-3 py-2 text-sm font-semibold text-teal-800 hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700']) }}>
        {{ __('identity-ui::auth.sign_in') }}
    </a>
@endauth
