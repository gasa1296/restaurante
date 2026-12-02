<?php

test('home route redirects to POS', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect('/pos');
});
