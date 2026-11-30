<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * Start a session for the web application.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ValidationException
     */
    public function login(array $credentials): void
    {
        if (! Auth::guard('web')->attempt($credentials)) {
            throw $this->invalidCredentials();
        }

        Session::regenerate();
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();
        Session::invalidate();
        Session::regenerateToken();
    }

    /**
     * Issue a personal access token for an API client.
     *
     * @param  array<string, mixed>  $credentials
     * @return array{user: User, token: string}
     *
     * @throws ValidationException
     */
    public function issueToken(array $credentials): array
    {
        if (! Auth::guard('web')->validate($credentials)) {
            throw $this->invalidCredentials();
        }

        $user = User::where('email', $credentials['email'])->firstOrFail();

        return ['user' => $user, 'token' => $user->createToken('api')->plainTextToken];
    }

    /**
     * Revoke the token used for the current request, if the request used one.
     */
    public function revokeToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private function invalidCredentials(): ValidationException
    {
        return ValidationException::withMessages(['email' => __('auth.failed')]);
    }
}
