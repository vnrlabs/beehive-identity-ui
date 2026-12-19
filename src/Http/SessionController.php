<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\IdentityUi\Http;

use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LogicException;
use VnrLabs\Beehive\Identity\Exceptions\AuthenticationRejected;
use VnrLabs\Beehive\Identity\SessionAuthenticationService;
use VnrLabs\Beehive\PlatformFoundation\Http\Controllers\Controller;

final class SessionController extends Controller
{
    public function __construct(
        private readonly SessionAuthenticationService $sessions,
        private readonly LocalRedirect $redirects,
        private readonly Container $container,
    ) {}

    public function create(): View
    {
        return view('identity-ui::login', [
            'loginField' => LoginRequest::field(),
            'loginLabel' => __(config('identity-ui.login_label')),
            'rememberEnabled' => config('identity-ui.remember_me') === true,
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $field = LoginRequest::field();
        try {
            $this->sessions->login(
                config('identity-ui.guard'),
                $request->safe()->only([$field, 'password']),
                config('identity-ui.remember_me') === true && $request->boolean('remember'),
                $this->hostPolicy(),
            );
        } catch (AuthenticationRejected $failure) {
            if ($request->user(config('identity-ui.guard')) !== null) {
                throw $failure;
            }

            return redirect()->route('login')
                ->withErrors([$field => __($failure->failureInformation()->titleKey)])
                ->withInput($request->safeOldInput());
        }

        return $this->redirects->afterLogin($request);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->sessions->logout(config('identity-ui.guard'));
        $request->session()->flash('identity-ui.status', 'identity-ui::auth.signed_out');

        return $this->redirects->afterLogout($request);
    }

    /** @return (Closure(Authenticatable, SessionGuard): Response)|null */
    private function hostPolicy(): ?Closure
    {
        $class = config('identity-ui.login_policy');
        if ($class === null) {
            return null;
        }

        $policy = $this->container->make($class);
        if (! is_callable($policy)) {
            throw new LogicException('identity-ui::auth.invalid_login_policy');
        }

        return Closure::fromCallable($policy);
    }
}
