<?php

use App\Models\OutageReport;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('anonymous agent credentials allow only short-lived batch reads', function () {
    $this->freezeTime();
    OutageReport::create(['type' => 'water', 'lat' => 41, 'lng' => -8, 'locality' => 'Porto', 'note' => 'private-note']);
    $this->postJson('/api/agent/register', ['type' => 'anonymous', 'scope' => 'write'])->assertUnprocessable();
    $token = $this->postJson('/api/agent/register', ['type' => 'anonymous'])
        ->assertOk()->assertJsonPath('expires_in', 900)->assertJsonPath('scope', 'summaries:read')
        ->json('access_token');

    $uri = '/api/agent/summaries';
    $body = ['localities' => ['Lisboa', 'Porto']];
    $this->postJson($uri, $body)->assertUnauthorized();
    $this->withToken('bad')->postJson($uri, $body)->assertUnauthorized();
    $this->withToken($token)->postJson($uri, $body)->assertOk()
        ->assertJsonPath('results.0.summary.water', 0)->assertJsonPath('results.1.summary.water', 1)
        ->assertDontSee('private-note')->assertJsonMissingPath('results.1.summary.lat');
    $this->withToken($token)->postJson($uri, ['localities' => range('a', 'f')])->assertUnprocessable();
    $this->travel(15)->minutes();
    $this->withToken($token)->postJson($uri, $body)->assertUnauthorized();
    $this->getJson('/api/summary')->assertOk();
});

test('agent registration instructions are discoverable without a token', function () {
    $this->get('/auth.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSee('# Faltou auth.md')->assertSee('/api/agent/register')->assertSee('/api/agent/summaries');
});
