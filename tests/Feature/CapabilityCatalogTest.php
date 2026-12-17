<?php

test('ARD exposes unique discovery entries with natural-language examples and public descriptors', function () {
    $manifest = $this->get('/.well-known/ai-catalog.json')->assertOk()
        ->assertHeader('Content-Type', 'application/ai-catalog+json')
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertJsonPath('specVersion', '0.9')
        ->assertJsonPath('host.displayName', 'Faltou')
        ->json();

    $entries = $manifest['entries'];
    expect($entries)->toHaveCount(4);
    expect(array_unique(array_column($entries, 'identifier')))->toHaveCount(4);
    foreach ($entries as $entry) {
        expect($entry['identifier'])->toStartWith('urn:air:faltou.pt:avisos:');
        expect($entry['representativeQueries'])->toHaveCount(3);
        expect($entry)->not->toHaveKey('data');
        expect($entry['url'])->toStartWith(url('/').'/');
    }
});

test('each ARD capability matches the native descriptor it references', function () {
    $entries = array_column($this->getJson('/.well-known/ai-catalog.json')->assertOk()->json('entries'), null, 'type');

    $mcp = $entries['application/mcp-server-card+json'];
    $tool = $this->getJson($mcp['url'])->assertOk()->json('tools.0');
    expect($mcp['capabilities'])->toBe([$tool['name']]);
    expect($tool['annotations']['readOnlyHint'])->toBeTrue();

    $a2a = $entries['application/a2a-agent-card+json'];
    $agent = $this->getJson($a2a['url'])->assertOk()->json();
    expect($a2a['capabilities'])->toBe(array_column($agent['skills'], 'id'));

    $api = $entries['application/vnd.oai.openapi+json'];
    expect($api['url'])->toBe(url('/openapi.json'));
    $schema = json_decode(file_get_contents(public_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($api['capabilities'])->toBe([$schema['paths']['/api/summary']['get']['operationId']]);

    $skill = $entries['application/agent-skills+md'];
    $index = $this->getJson('/.well-known/agent-skills/index.json')->assertOk()->json('skills.0');
    expect($skill['capabilities'])->toBe([$index['name']]);
    expect($skill['url'])->toBe(url($index['url']));
});
