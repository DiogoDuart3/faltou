<?php

use App\Models\OutageReport;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function outageRpc(string $text = 'Lisboa'): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 'request-1',
        'method' => 'SendMessage',
        'params' => ['message' => [
            'messageId' => 'question-1',
            'role' => 'ROLE_USER',
            'parts' => [['text' => $text]],
        ]],
    ];
}

test('the published A2A interface returns direct read-only answers for Portugal and a locality', function () {
    $this->freezeTime();
    $card = $this->getJson('/.well-known/agent-card.json')->assertOk()->json();
    $interface = $card['supportedInterfaces'][0];
    expect($interface)->toBe(['url' => url('/api/a2a'), 'protocolBinding' => 'JSONRPC', 'protocolVersion' => '1.0']);
    expect($card['capabilities']['streaming'])->toBeFalse();
    expect($card['skills'][0]['id'])->toBe('consultar-avisos');

    foreach ([['Lisboa', 'power', 1], ['Porto', 'water', 1], ['Lisboa', 'water', 25]] as [$locality, $type, $hours]) {
        OutageReport::create([
            'locality' => $locality, 'type' => $type, 'lat' => 38.72123, 'lng' => -9.14123,
            'note' => 'private-note', 'created_at' => now()->subHours($hours),
        ]);
    }
    $headers = ['A2A-Version' => $interface['protocolVersion']];
    $reply = $this->postJson($interface['url'], outageRpc('Portugal'), $headers)
        ->assertOk()->assertJsonPath('id', 'request-1')->assertJsonPath('result.message.role', 'ROLE_AGENT')
        ->assertJsonPath('result.message.metadata.summary.power', 1)
        ->assertJsonPath('result.message.metadata.summary.water', 1)
        ->assertJsonMissingPath('result.task');
    expect($reply->getContent())->not->toContain('private-note', '38.72123', '-9.14123');
    expect($reply->json('result.message.parts.0.text'))->toContain('Portugal', '24 horas', 'não verificados');

    $request = outageRpc();
    $request['params']['message']['contextId'] = $reply->json('result.message.contextId');
    $local = $this->postJson($interface['url'], $request, $headers)
        ->assertOk()->assertJsonPath('result.message.contextId', $request['params']['message']['contextId'])
        ->assertJsonPath('result.message.metadata.summary.water', 0);
    expect($local->json('result.message.metadata.summary'))->toBe($this->getJson('/api/summary?locality=Lisboa')->json());
    expect($local->json('result.message.messageId'))->not->toBe($reply->json('result.message.messageId'));
    $this->assertDatabaseCount('outage_reports', 3);
});

test('A2A returns protocol errors for unsupported operations and invalid payloads', function () {
    $this->postJson('/api/a2a', outageRpc())->assertJsonPath('error.code', -32009);
    $this->withHeader('A2A-Version', '1.0');
    $this->call('POST', '/api/a2a', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')
        ->assertJsonPath('error.code', -32700);
    $this->postJson('/api/a2a', [])->assertJsonPath('error.code', -32600);
    $this->postJson('/api/a2a', outageRpc(' '))->assertJsonPath('error.code', -32602);
    $this->postJson('/api/a2a', outageRpc(str_repeat('A', 121)))->assertJsonPath('error.code', -32602);
    $request = outageRpc();
    $request['params']['message']['parts'] = [['data' => ['note' => 'ignored']]];
    $this->postJson('/api/a2a', $request)->assertJsonPath('error.code', -32005);
    foreach (['SendStreamingMessage' => -32004, 'GetTask' => -32001, 'CreateTaskPushNotificationConfig' => -32003, 'PublishReport' => -32601] as $method => $code) {
        $request['method'] = $method;
        $this->postJson('/api/a2a', $request)->assertJsonPath('error.code', $code)->assertJsonPath('id', 'request-1');
    }
    $this->assertDatabaseCount('outage_reports', 0);
});

test('A2A does not create tasks or accept callbacks', function () {
    $request = outageRpc();
    $request['params']['configuration']['taskPushNotificationConfig'] = ['url' => 'https://example.invalid'];
    $this->postJson('/api/a2a?A2A-Version=1.0', $request)->assertJsonPath('error.code', -32003);
    $this->postJson('/api/a2a', [
        'jsonrpc' => '2.0', 'id' => 0, 'method' => 'ListTasks', 'params' => ['pageSize' => 5],
    ], ['A2A-Version' => '1.0.1'])->assertJsonPath('result.tasks', [])->assertJsonPath('result.pageSize', 5)
        ->assertJsonPath('result.nextPageToken', '')->assertJsonPath('id', 0);
});
