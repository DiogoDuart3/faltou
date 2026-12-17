<?php

namespace App\Mcp;

use App\Models\OutageReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('consultar_avisos')]
#[Description('Conta avisos comunitários de luz e água das últimas 24 horas em Portugal. Pode indicar o nome exato da localidade.')]
#[IsReadOnly]
class ConsultarAvisos extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['locality' => $schema->string()->min(1)->max(120)->description('Localidade, por exemplo Lisboa')];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'as_of' => $schema->string()->format('date-time')->required(),
            'hours' => $schema->integer()->required(),
            'power' => $schema->integer()->description('Avisos de falta de luz')->required(),
            'water' => $schema->integer()->description('Avisos de falta de água')->required(),
            'notice' => $schema->string()->required(),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['locality' => ['sometimes', 'string', 'min:1', 'max:120']]);

        return Response::structured(OutageReport::summary($data['locality'] ?? null));
    }
}
