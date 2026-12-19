<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\IdentityUi\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** @internal */
final class LocalRedirect
{
    public function afterLogin(Request $request): RedirectResponse
    {
        return new RedirectResponse(
            $this->localPath($request, $request->session()->pull('url.intended'))
                ?? $this->localPath($request, config('identity-ui.redirect_after_login'))
                ?? '/admin',
        );
    }

    public function afterLogout(Request $request): RedirectResponse
    {
        return new RedirectResponse($this->localPath($request, config('identity-ui.redirect_after_logout')) ?? '/login');
    }

    private function localPath(Request $request, mixed $target): ?string
    {
        if (! is_string($target) || $target === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $target)) {
            return null;
        }

        $parts = parse_url($target);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        if (isset($parts['scheme']) || isset($parts['host'])) {
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            if ($scheme !== $request->getScheme() || $host !== strtolower($request->getHost()) || $port !== (int) $request->getPort()) {
                return null;
            }
        }

        $path = $parts['path'] ?? (isset($parts['host']) ? '/' : '');
        $decoded = rawurldecode($path);
        if (! str_starts_with($path, '/') || str_starts_with($decoded, '//') || preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded)) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }
}
