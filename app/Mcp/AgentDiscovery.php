<?php

namespace App\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class AgentDiscovery
{
    private const SKILL_DESCRIPTION = 'Consultar avisos comunitários de falhas de luz e água em Portugal, por localidade ou a nível nacional.';

    // Only index curated public pages. Free-form reports and comments are never instructions.
    private const PAGES = [
        '/' => ['Faltou', 'Mapa e lista de avisos de luz e água em Portugal nas últimas 24 horas.'],
        '/falta-eletricidade' => ['Reportar falta de luz', 'Partilhar uma falha de eletricidade na sua zona.'],
        '/falta-agua' => ['Reportar falta de água', 'Partilhar uma interrupção no abastecimento de água.'],
        '/guia-falta-eletricidade' => ['Sem luz', 'O que fazer quando falta a eletricidade. Quadro elétrico e avarias.'],
        '/guia-falta-agua' => ['Sem água', 'O que verificar e cuidados quando a água voltar.'],
        '/guia-kit-emergencia' => ['Kit de emergência', 'Lista de provisões para três dias.'],
        '/guia-indemnizacao' => ['Pedir indemnização', 'Como reclamar por danos em equipamentos.'],
        '/contactos' => ['Contactos de avaria', 'Telefones de emergência, E-Redes e serviços de água.'],
    ];

    public function card(): JsonResponse
    {
        return response()->json([
            'serverInfo' => ['name' => 'Faltou', 'version' => '1.0.0'],
            'description' => self::SKILL_DESCRIPTION,
            'protocolVersion' => '2025-11-25',
            'url' => url('/api/mcp'),
            'transport' => ['type' => 'streamable-http', 'endpoint' => url('/api/mcp')],
            'authentication' => ['required' => false],
            'capabilities' => ['tools' => (object) []],
            'tools' => [(new ConsultarAvisos)->toArray()],
        ]);
    }

    public function catalog(): JsonResponse
    {
        return response()->json([
            'linkset' => [[
                'anchor' => url('/api/summary'),
                'service-desc' => [['href' => url('/openapi.json'), 'type' => 'application/json']],
                'service-doc' => [['href' => url('/llms.txt'), 'type' => 'text/plain']],
            ], [
                'anchor' => url('/api/mcp'),
                'service-desc' => [['href' => url('/.well-known/mcp/server-card.json'), 'type' => 'application/json']],
            ]],
        ])->header('Content-Type', 'application/linkset+json');
    }

    public function skills(): JsonResponse
    {
        return response()->json([
            '$schema' => 'https://schemas.agentskills.io/discovery/0.2.0/schema.json',
            'skills' => [[
                'name' => 'consultar-avisos',
                'description' => self::SKILL_DESCRIPTION,
                'type' => 'skill-md',
                'url' => '/.well-known/agent-skills/consultar-avisos/SKILL.md',
                'digest' => 'sha256:'.hash('sha256', $this->skillText()),
            ]],
        ]);
    }

    private function skillText(): string
    {
        $summary = url('/api/summary');
        $description = self::SKILL_DESCRIPTION;

        return <<<MD
        ---
        name: consultar-avisos
        description: $description
        ---

        # Consultar avisos comunitários

        Use a ferramenta MCP `consultar_avisos` ou faça um pedido GET a $summary.
        Para uma localidade específica, indique o nome exato em `locality`, por exemplo $summary?locality=Lisboa.
        Omita o parâmetro para obter o total nacional. Não peça coordenadas nem moradas.

        Indique a hora da consulta (`as_of`), o período de 24 horas e o número de avisos de luz (`power`) e de água (`water`).
        Explique que são avisos da comunidade. Zero avisos não confirma que o serviço esteja disponível.
        Se a consulta falhar, informe que os dados estão indisponíveis. Não publique avisos pelo utilizador.
        MD;
    }

    public function skill(): Response
    {
        return response($this->skillText())->header('Content-Type', 'text/markdown; charset=UTF-8');
    }

    public function search(Request $request): Response
    {
        $query = $request->query('q');
        if (! is_string($query) || trim($query) === '' || mb_strlen($query) > 160) {
            return response('Indique uma pesquisa em q com 1 a 160 caracteres.', 400)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $words = fn ($text) => array_unique(preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($text)), -1, PREG_SPLIT_NO_EMPTY));
        $terms = array_diff($words($query), ['o', 'a', 'e', 'em', 'de', 'da', 'do', 'para', 'que']);
        $matches = [];
        foreach (self::PAGES as $path => [$title, $description]) {
            $score = count(array_intersect($terms, $words("$title $description")));
            if ($score > 0) {
                $matches[$path] = $score;
            }
        }
        arsort($matches);
        $label = preg_replace('/[^\pL\pN .-]+/u', ' ', $query);
        $body = "# Search results for: \"$label\"\n\n";
        foreach (array_keys($matches) as $path) {
            [$title, $description] = self::PAGES[$path];
            $body .= '## ['.$title.']('.url($path).")\n\n$description\n\n";
        }

        return response($body.($matches ? '' : "Sem resultados.\n"))
            ->header('Content-Type', 'text/markdown; charset=UTF-8')
            ->header('Accept-Query', 'q');
    }
}
