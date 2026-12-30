<?php

it('usa PostgreSQL y arranca aunque la base no responda', function () {
    expect(config('database.default'))->toBe('pgsql');
    config(['database.connections.pgsql.port' => 1]);

    $this->get('/up')->assertOk();
});
