<?php

namespace App\Http\Middleware;

use App\Models\OutageReport;
use Closure;
use Illuminate\Http\Request;
use League\HTMLToMarkdown\HtmlConverter;
use Symfony\Component\HttpFoundation\Response;

class AgentContent
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->setVary('Accept', false);
        foreach ([
            '/.well-known/ai-catalog.json' => 'ai-catalog',
            '/.well-known/api-catalog' => 'api-catalog',
            '/openapi.json' => 'service-desc',
            '/.well-known/mcp/server-card.json' => 'service-desc',
            '/.well-known/search' => 'search',
            '/auth.md' => 'agent-auth',
            '/llms.txt' => 'service-doc',
            '/sitemap.xml' => 'sitemap',
        ] as $path => $rel) {
            $response->headers->set('Link', '<'.url($path).'>; rel="'.$rel.'"', false);
        }

        if ($request->prefers(['text/html', 'text/markdown']) !== 'text/markdown') {
            return $response;
        }

        $endpoint = url('/.well-known/search');
        $frontMatter = <<<YAML
        ---
        agent:
          instructions: "Pesquise páginas públicas por palavras-chave."
          endpoint: "$endpoint?q={query}"
          method: "GET"
          documentation: "https://developers.cloudflare.com/ai-search/how-to/search-for-agents/"
        ---

        YAML;

        // Interactive pages show placeholders until JavaScript runs. Never convert those as real totals.
        if ($request->is('/', 'falta-eletricidade', 'falta-agua')) {
            $text = $this->outagePage($request);
        } else {
            preg_match('~<main[^>]*>(.*?)</main>~s', $response->getContent(), $main);
            $converter = new HtmlConverter([
                'header_style' => 'atx',
                'strip_tags' => true,
                'remove_nodes' => 'svg script style button input textarea',
            ]);
            $markdown = $converter->convert($main[1] ?? $response->getContent());
            // Flatten presentation whitespace and join decorative step numbers to their headings.
            $text = preg_replace(
                ['/[ \t]+/', '/^ | $/m', '/\n{3,}/', '/^(\d+)\n\n## /m', '/\[ +/', '/ +\]/'],
                [' ', '', "\n\n", '## $1. ', '[', ']'],
                $markdown,
            );
        }

        $response->setContent($frontMatter."\n".$text."\n\n[Avisos comunitários das últimas 24 horas](".url('/api/summary').")\n");
        $response->headers->set('Content-Type', 'text/markdown; charset=UTF-8');

        return $response;
    }

    private function outagePage(Request $request): string
    {
        $title = match ($request->path()) {
            'falta-eletricidade' => 'Reportar falta de luz',
            'falta-agua' => 'Reportar falta de água',
            default => 'Faltou — falhas de luz e água em Portugal',
        };
        $summary = OutageReport::summary(null);

        return "# $title\n\n"
            ."## Avisos em Portugal nas últimas 24 horas\n\n"
            ."- Eletricidade: {$summary['power']}\n- Água: {$summary['water']}\n"
            ."- Consulta: {$summary['as_of']}\n\n{$summary['notice']}\n\n"
            ."A publicação é feita pela pessoa no formulário do site e não avisa o operador.\n\n"
            .'- [Reportar falta de luz]('.url('/falta-eletricidade').")\n"
            .'- [Reportar falta de água]('.url('/falta-agua').")\n"
            .'- [Contactos de avaria]('.url('/contactos').")\n"
            .'- [O que fazer sem luz]('.url('/guia-falta-eletricidade').")\n"
            .'- [O que fazer sem água]('.url('/guia-falta-agua').")\n"
            .'- [Kit de emergência]('.url('/guia-kit-emergencia').")\n"
            .'- [Pedir indemnização]('.url('/guia-indemnizacao').')';
    }
}
