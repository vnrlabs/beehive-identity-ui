<?php

declare(strict_types=1);

return [
    'guard' => 'web',
    // Optional invokable class returning Illuminate\Auth\Access\Response.
    'login_policy' => null,
    'login_field' => 'email',
    'login_label' => 'identity-ui::auth.email',
    'remember_me' => true,
    'redirect_after_login' => '/admin',
    'redirect_after_logout' => '/login',
    'login_attempts_per_minute' => 5,
];
