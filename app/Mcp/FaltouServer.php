<?php

namespace App\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Faltou')]
#[Version('1.0.0')]
#[Instructions('Consulte avisos comunitários em Portugal. Não são confirmações oficiais. Zero avisos não garante que o serviço esteja disponível.')]
class FaltouServer extends Server
{
    protected array $tools = [ConsultarAvisos::class];
}
