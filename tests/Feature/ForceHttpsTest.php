<?php

use App\Http\Middleware\ForceHttps;
use App\Support\ProductionHttps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

test('local requests stay on their current scheme', function () {
    $response = (new ForceHttps)->handle(
        Request::create('http://gateway.test/login', 'GET'),
        fn () => response('ok'),
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('ok');
});

test('production http requests redirect to https and the health check stays put', function () {
    $previous = app()['env'];
    app()->instance('env', 'production');

    try {
        ProductionHttps::enforce();

        $login = (new ForceHttps)->handle(
            Request::create('http://gateway.test/login?next=/dashboard', 'GET'),
            fn () => response('ok'),
        );
        $health = (new ForceHttps)->handle(
            Request::create('http://gateway.test/up', 'GET'),
            fn () => response('healthy'),
        );

        expect($login->getStatusCode())->toBe(308)
            ->and($login->headers->get('Location'))->toBe('https://gateway.test/login?next=%2Fdashboard')
            ->and($health->getStatusCode())->toBe(200)
            ->and(url('/login'))->toStartWith('https://');
    } finally {
        app()->instance('env', $previous);
        URL::forceScheme('http');
    }
});
