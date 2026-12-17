<?php

use App\Models\OutageReport;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->freezeTime();
    foreach ([
        ['power', 'Lisboa', 1],
        ['water', 'Porto', 2],
        ['power', 'Lisboa', 25],
    ] as [$type, $locality, $hours]) {
        OutageReport::create([
            'type' => $type, 'locality' => $locality,
            'lat' => 38.72123, 'lng' => -9.14123, 'note' => 'private-note',
            'created_at' => now()->subHours($hours),
        ]);
    }
});

test('public pages negotiate clean Markdown and keep HTML as default', function ($path) {
    $html = $this->get($path)->assertOk()->assertSee('<html', false);
    expect($html->headers->get('Vary'))->toContain('Accept');
    expect(implode(',', $html->headers->all('Link')))->toContain('rel="api-catalog"', 'rel="service-desc"');

    $markdown = $this->get($path, ['Accept' => 'text/markdown, text/html;q=0.5'])
        ->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertHeader('Vary', 'Accept')->getContent();
    expect($markdown)->toContain('# ', '/api/summary', '/.well-known/search?q={query}')
        ->not->toContain('<html', '<script', 'private-note', 'A carregar mapa');
    if ($path === '/') {
        expect($markdown)->toContain('Eletricidade: 1', 'Água: 1');
    }
})->with(['/', '/falta-eletricidade', '/falta-agua', '/guia-falta-eletricidade', '/guia-falta-agua',
    '/guia-kit-emergencia', '/guia-indemnizacao', '/contactos']);

test('summary aggregates only recent reports and rejects invalid locality input', function () {
    $response = $this->getJson('/api/summary')->assertOk()->assertJson(['power' => 1, 'water' => 1, 'hours' => 24]);
    expect(array_keys($response->json()))->toBe(['as_of', 'hours', 'power', 'water', 'notice']);
    $this->getJson('/api/summary?locality=lisboa')->assertOk()->assertJson(['power' => 1, 'water' => 0]);
    $this->getJson('/api/summary?locality[]=Lisboa')->assertUnprocessable();
    $this->getJson('/api/summary?locality=')->assertUnprocessable();
});

test('MCP discovery matches the running HTTP server and returns only structured totals', function () {
    $card = $this->getJson('/.well-known/mcp/server-card.json')->assertOk()->json();
    expect($card['transport']['endpoint'])->toBe(url('/api/mcp'));
    $rpc = fn ($method, $params) => $this->postJson('/api/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
    ], ['Accept' => 'application/json, text/event-stream']);

    $rpc('initialize', ['protocolVersion' => $card['protocolVersion'], 'capabilities' => (object) [],
        'clientInfo' => ['name' => 'Faltou test', 'version' => '1.0']])
        ->assertOk()->assertJsonPath('result.serverInfo.name', $card['serverInfo']['name'])
        ->assertJsonPath('result.protocolVersion', $card['protocolVersion']);
    $tools = $rpc('tools/list', (object) [])->assertOk()->json('result.tools');
    expect($tools)->toHaveCount(1)->toEqual($card['tools']);
    expect($tools[0]['annotations']['readOnlyHint'])->toBeTrue();
    $result = $rpc('tools/call', ['name' => 'consultar_avisos', 'arguments' => ['locality' => 'Lisboa']])
        ->assertOk()->assertJsonPath('result.isError', false);
    expect($result->json('result.structuredContent'))->toBe($this->getJson('/api/summary?locality=Lisboa')->json());
    expect($result->getContent())->not->toContain('private-note', '38.72123', '-9.14123');
    $rpc('tools/call', ['name' => 'consultar_avisos', 'arguments' => ['locality' => ['Lisboa']]])
        ->assertOk()->assertJsonPath('result.isError', true);
    $this->get('/api/mcp')->assertStatus(405);
});

test('discovery catalogue and skill digest match the public endpoints', function () {
    $this->get('/.well-known/api-catalog')->assertOk()->assertHeader('Content-Type', 'application/linkset+json')
        ->assertJsonPath('linkset.0.service-desc.0.href', url('/openapi.json'))
        ->assertJsonPath('linkset.1.anchor', url('/api/mcp'));
    $skill = $this->getJson('/.well-known/agent-skills/index.json')->assertOk()->json('skills.0');
    $text = $this->get($skill['url'])->assertOk()->getContent();
    expect($skill['digest'])->toBe('sha256:'.hash('sha256', $text));
    expect($text)->toContain('consultar_avisos', 'locality=Lisboa');
    $openApi = json_decode(file_get_contents(public_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($openApi['paths']['/api/summary']['get']['operationId'])->toBe('consultarAvisos');
});

test('agent search finds relevant public pages without exposing reports', function () {
    $response = $this->get('/.well-known/search?q=agua')->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->assertHeader('Accept-Query');
    expect($response->getContent())->toContain('/guia-falta-agua', 'Search results for: "agua"')
        ->not->toContain('private-note', '/guia-indemnizacao');
    $this->get('/.well-known/search?q[]=x')->assertBadRequest();
});
