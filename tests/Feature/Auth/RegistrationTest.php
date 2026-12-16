<?php

test('public registration is closed', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'New Person', 'email' => 'new@example.com'])->assertNotFound();
    $this->get('/register/complete/not-a-real-token')->assertNotFound();
    $this->post('/register/complete/not-a-real-token', [
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
    ])->assertNotFound();
});
