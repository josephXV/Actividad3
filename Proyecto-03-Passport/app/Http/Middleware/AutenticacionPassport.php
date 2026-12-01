<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\ScopeAuthorizable;
use Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner;
use Illuminate\Auth\AuthenticationException;

class AutenticacionPassport extends EnsureClientIsResourceOwner
{
    protected function validateToken(Request $request): ScopeAuthorizable
    {
        $token = parent::validateToken($request);

        if (! ($token instanceof AccessToken)) {
            throw new AuthenticationException;
        }

        $request->attributes->set('passport_token', $token);

        return $token;
    }
}