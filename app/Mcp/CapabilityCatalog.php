<?php

namespace App\Mcp;

use Illuminate\Http\JsonResponse;

class CapabilityCatalog
{
    public function index(): JsonResponse
    {
        // ARD §5.1 references descriptors, not the endpoints that execute each operation.
        return response()->json([
            'specVersion' => '0.9',
            'host' => [
                'displayName' => 'Faltou',
                'documentationUrl' => url('/llms.txt'),
            ],
            'entries' => [
                $this->entry('mcp', 'Servidor MCP', 'application/mcp-server-card+json', '/.well-known/mcp/server-card.json', 'consultar_avisos'),
                $this->entry('a2a', 'Agente A2A', 'application/a2a-agent-card+json', '/.well-known/agent-card.json', 'consultar-avisos'),
                $this->entry('api', 'API de resumo', 'application/vnd.oai.openapi+json', '/openapi.json', 'consultarAvisos'),
                $this->entry('skill', 'Guia de consulta', 'application/agent-skills+md', '/.well-known/agent-skills/consultar-avisos/SKILL.md', 'consultar-avisos'),
            ],
        ])->header('Content-Type', 'application/ai-catalog+json')
            ->header('Access-Control-Allow-Origin', '*');
    }

    private function entry(string $kind, string $label, string $type, string $path, string $capability): array
    {
        return [
            '@context' => 'https://agenticresourcediscovery.org/context/v1',
            'identifier' => 'urn:air:faltou.pt:avisos:'.$kind,
            'displayName' => 'Faltou · '.$label,
            'type' => $type,
            'url' => url($path),
            'description' => 'Consulta pública dos totais de avisos comunitários de falta de luz e água nas últimas 24 horas, em Portugal ou por localidade. Os avisos não são confirmações oficiais.',
            'capabilities' => [$capability],
            'representativeQueries' => [
                'Há avisos de falta de luz em Lisboa?',
                'Quantos avisos de falta de água houve no Porto nas últimas 24 horas?',
                'Quantos avisos de luz e água foram publicados em Portugal?',
            ],
        ];
    }
}
