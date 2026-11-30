<?php

use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * The web app calls the API with its session cookie, which only works when
 * Sanctum recognises the host as first party.
 */
it('accepts cookie authentication from the host that serves the app', function (string $host) {
    $request = Request::create("http://{$host}/api/me", server: ['HTTP_REFERER' => "http://{$host}/sensors"]);

    expect(EnsureFrontendRequestsAreStateful::fromFrontend($request))->toBeTrue();
})->with([
    'a local virtual host' => 'cold-chain-alert.test',
    'a production domain' => 'alerts.example.com',
]);

it('refuses cookie authentication from another site', function () {
    $request = Request::create('http://cold-chain-alert.test/api/me', server: ['HTTP_REFERER' => 'http://evil.example/']);

    expect(EnsureFrontendRequestsAreStateful::fromFrontend($request))->toBeFalse();
});
