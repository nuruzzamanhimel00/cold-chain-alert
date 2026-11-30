<?php

use App\Exceptions\UnsafeWebhookUrl;
use App\Services\WebhookUrlGuard;

function checkUrl(string $url): array
{
    return app(WebhookUrlGuard::class)->check($url);
}

it('refuses local, private and special addresses', function (string $url) {
    fakeDns(['127.0.0.1']);

    expect(fn () => checkUrl($url))->toThrow(UnsafeWebhookUrl::class);
})->with([
    'a name resolving to loopback' => 'http://localhost/hook',
    'IPv4 loopback' => 'http://127.0.0.1/hook',
    'other loopback address' => 'http://127.8.8.8:8080/hook',
    'this network' => 'http://0.0.0.0/hook',
    'private 10/8' => 'http://10.1.2.3/hook',
    'private 172.16/12' => 'http://172.31.255.1/hook',
    'private 192.168/16' => 'https://192.168.1.10/hook',
    'cloud metadata' => 'http://169.254.169.254/latest/meta-data',
    'carrier grade NAT' => 'http://100.64.0.1/hook',
    'multicast' => 'http://224.0.0.1/hook',
    'broadcast' => 'http://255.255.255.255/hook',
    'IPv6 loopback' => 'http://[::1]/hook',
    'IPv6 unspecified' => 'http://[::]/hook',
    'IPv6 unique local' => 'http://[fc00::1]/hook',
    'IPv6 link local' => 'http://[fe80::1]/hook',
    'IPv6 multicast' => 'http://[ff02::1]/hook',
    'IPv4 mapped loopback' => 'http://[::ffff:127.0.0.1]/hook',
    'NAT64 loopback' => 'http://[64:ff9b::7f00:1]/hook',
    '6to4 private' => 'http://[2002:a00:1::1]/hook',
]);

it('refuses URLs that could be read in more than one way', function (string $url) {
    // The answer would be public, so only the URL itself can be the reason.
    fakeDns(['93.184.215.14']);

    expect(fn () => checkUrl($url))->toThrow(UnsafeWebhookUrl::class);
})->with([
    'decimal IP address' => 'http://2130706433/hook',
    'hexadecimal IP address' => 'http://0x7f000001/hook',
    'hexadecimal parts' => 'http://0x7f.0x0.0x0.0x1/hook',
    'octal IP address' => 'http://0177.0.0.1/hook',
    'short IP address' => 'http://127.1/hook',
    'IP address with a trailing dot' => 'http://127.0.0.1./hook',
    'name with a trailing dot' => 'http://example.com./hook',
    'user name' => 'http://admin@example.com/hook',
    'password' => 'http://admin:secret@example.com/hook',
    'backslash' => 'http://example.com\\@127.0.0.1/hook',
    'space' => 'http://example.com /hook',
    'encoded host' => 'http://%31%32%37.0.0.1/hook',
    'file scheme' => 'file:///etc/passwd',
    'ftp scheme' => 'ftp://example.com/hook',
    'no scheme' => 'example.com/hook',
    'no host' => 'http:///hook',
]);

it('refuses a host when any of its addresses is private', function () {
    fakeDns(['93.184.215.14', '10.0.0.5']);

    expect(fn () => checkUrl('https://example.com/hook'))->toThrow(UnsafeWebhookUrl::class);
});

it('refuses a host that does not resolve', function () {
    fakeDns([]);

    expect(fn () => checkUrl('https://nowhere.example/hook'))
        ->toThrow(UnsafeWebhookUrl::class, 'The URL host could not be resolved.');
});

it('pins a public host to the addresses it checked', function () {
    fakeDns(['93.184.215.14', '2606:2800:21f:cb07:6820:80da:af6b:8b2c']);

    expect(checkUrl('https://Example.com/hook'))
        ->toBe(['example.com:443:93.184.215.14,[2606:2800:21f:cb07:6820:80da:af6b:8b2c]']);
});

it('pins the port of the URL', function () {
    fakeDns();

    expect(checkUrl('http://example.com:8080/hook'))->toBe(['example.com:8080:93.184.215.14']);
});

it('accepts a public IP address without a lookup', function (string $url) {
    expect(checkUrl($url))->toBe([]);
})->with(['https://93.184.215.14/hook', 'http://[2606:4700:4700::1111]/hook']);

describe('the local environment setting', function () {
    beforeEach(fn () => config()->set('coldchain.webhooks.allow_private_urls', true));

    it('allows private URLs in the local environment', function () {
        app()->detectEnvironment(fn () => 'local');

        expect(checkUrl('http://127.0.0.1:9000/hook'))->toBe([]);
    });

    it('has no effect in other environments', function (string $environment) {
        app()->detectEnvironment(fn () => $environment);

        expect(fn () => checkUrl('http://127.0.0.1:9000/hook'))->toThrow(UnsafeWebhookUrl::class);
    })->with(['production', 'staging', 'testing']);

    it('still refuses other schemes and credentials locally', function (string $url) {
        app()->detectEnvironment(fn () => 'local');

        expect(fn () => checkUrl($url))->toThrow(UnsafeWebhookUrl::class);
    })->with(['file:///etc/passwd', 'http://user:pass@127.0.0.1/hook']);

    it('stays off in the local environment without the setting', function () {
        config()->set('coldchain.webhooks.allow_private_urls', false);
        app()->detectEnvironment(fn () => 'local');

        expect(fn () => checkUrl('http://127.0.0.1/hook'))->toThrow(UnsafeWebhookUrl::class);
    });
});
