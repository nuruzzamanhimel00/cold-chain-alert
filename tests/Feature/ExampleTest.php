<?php

test('the home page requires authentication', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});
