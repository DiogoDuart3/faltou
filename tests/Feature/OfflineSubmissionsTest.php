<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;

uses(RefreshDatabase::class);

dataset('offline submissions', [
    'report' => ['reports', ['type' => 'water', 'lat' => 38.71, 'lng' => -9.14]],
    'comment' => ['comments', ['type' => 'power', 'text' => 'Já voltou.']],
]);

it('publishes each queued item once and retains its original age', function ($route, $data) {
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->freezeSecond();
    $data['client_id'] = 'client-key-123456789';
    $data['created_ms'] = now()->subHours(23)->getTimestampMs();
    $id = $this->postJson("/api/$route", $data)->assertCreated()->assertJsonMissingPath('client_id')->json('id');
    $this->postJson("/api/$route", $data)->assertOk()->assertJsonPath('id', $id);
    $this->assertDatabaseCount("outage_$route", 1);

    $url = "/api/$route?type=".$data['type'];
    $this->getJson($url)->assertJsonCount(1)->assertJsonMissingPath('0.client_id');
    $this->travel(61)->minutes();
    $this->getJson($url)->assertJsonCount(0);
})->with('offline submissions');

it('rejects expired and future submissions and supports old clients', function ($route, $data) {
    $this->withoutMiddleware(ThrottleRequests::class);
    $this->freezeSecond();
    foreach ([now()->subDay(), now()->addHour()] as $when) {
        $this->postJson("/api/$route", $data + ['created_ms' => $when->getTimestampMs()])
            ->assertUnprocessable()->assertJsonValidationErrors('created_ms');
    }
    $this->postJson("/api/$route", $data)->assertCreated();
    $this->postJson("/api/$route", $data)->assertCreated();
    $this->assertDatabaseCount("outage_$route", 2);
})->with('offline submissions');
