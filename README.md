# Beehive Identity UI

Install `vnrlabs/identity-ui` in a Laravel 13 web host on PHP 8.5. Composer installs Identity, UI Shell and Foundation. Laravel discovers the provider and loads views and translations under `identity-ui::`. The host supplies its own native session guard, account provider, eligibility rules and web middleware.

Run `composer validate --strict --no-check-lock`, `composer --working-dir=tests/ci test` and `IDENTITY_UI_TEST_CORE_ONLY=1 composer --working-dir=tests/ci test` from the package directory. The two clean hosts verify the browser package and Identity core independently.

The package registers `GET /login`, `POST /login`, and `POST /logout`. Set `identity-ui.guard` to the host's native session guard. Use the same guard on protected pages and run Identity's `PublishPrincipal` after native auth and before authorization or the protected handler. Use Foundation's `ScopePrincipal` outside authentication to clear earlier scope even when a request is denied.

Configure `login_field`, `login_label`, and `remember_me` for the selected provider. The native per-IP login throttle defaults to five POST attempts per minute and is configurable through `login_attempts_per_minute`. An optional container-resolved invokable `login_policy` receives the verified native identity and session guard. Hosts own eligibility. The policy's `__invoke(Authenticatable $identity, SessionGuard $guard): Response` returns an `Illuminate\Auth\Access\Response`. Return `Response::allow()` to continue, `Response::deny()` for generic sign-in feedback, or `Response::deny(null, 'host.login.held')` to supply a public reason after credential verification.

Register public reasons with Foundation's `ProblemMappingRegistry::registerRestriction()` and provide translation keys. In the host's Laravel exception render callback, restrict handling to the `identity-ui.login.store` route and use `restrictionFor($exception)` to match the registered reason. Render the localized title or redirect to a fixed local named route accessible to guests. Return `null` for other cases so Laravel can handle them. Invalid credentials and unregistered reasons use the generic sign-in feedback.

After login, the adapter uses a safe Laravel intended destination before falling back to `redirect_after_login` (default `/admin`). Set a destination if your host has no admin page. Login slots are `identity-ui.login.before` above the form, `identity-ui.login.actions` after the submit button, and `identity-ui.login.after` below the form. Extend them with ordinary UI Shell section filters. The page passes no credentials or request data into these slots.

Add `<x-identity-ui::auth-navigation />` to your UI Shell header or other Blade navigation region. It displays a Login link for guests and a CSRF-protected POST form for authenticated users of the configured guard. Use `redirect_after_logout` for a different local destination. The login page displays a localized sign-out confirmation after successful termination.

For a standard Composer vendor directory, add `@source '../../vendor/vnrlabs/identity-ui/resources/views';` to a host Tailwind input under `resources/css`. Include the UI Shell stylesheet or source in the same build and configure `ui-shell.vite_entries` for the host's asset entry. The clean-host suite exercises real Laravel web middleware, encrypted cookies, CSRF, an in-memory host account fixture, and the neutral Identity and UI hooks. Build the example stylesheet from the repository root with `npm exec -- vite build --config packages/identity-ui/tests/vite.config.mjs --outDir /tmp/beehive-identity-ui-assets`.

## Standalone CI

Run `composer --working-dir=tests/ci test` with PHP 8.5, Git and Composer. The test fixture fetches the pinned standalone dependencies into a temporary directory. Development aliases exist only in the clean consumer fixture. See [migration provenance](MIGRATION_PROVENANCE.md) for the original source revision.
