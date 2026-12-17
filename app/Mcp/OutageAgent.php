<?php

namespace App\Mcp;

use App\Models\OutageReport;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use JsonException;

class OutageAgent
{
    public function card(): JsonResponse
    {
        return response()->json([
            'name' => 'Faltou',
            'version' => '1.0.0',
            'description' => 'Consulta de avisos comunitários de luz e água nas últimas 24 horas em Portugal. Só leitura.',
            'supportedInterfaces' => [[
                'url' => url('/api/a2a'),
                'protocolBinding' => 'JSONRPC',
                'protocolVersion' => '1.0',
            ]],
            'capabilities' => ['streaming' => false, 'pushNotifications' => false, 'extendedAgentCard' => false],
            'defaultInputModes' => ['text/plain'],
            'defaultOutputModes' => ['text/plain'],
            'skills' => [[
                'id' => 'consultar-avisos',
                'name' => 'Consultar avisos',
                'description' => 'Envie Portugal para o total nacional ou o nome exato da localidade. A resposta inclui os totais por serviço, a hora e um aviso sobre os limites dos dados.',
                'tags' => ['Portugal', 'eletricidade', 'água'],
                'examples' => ['Portugal', 'Lisboa', 'Porto'],
            ]],
        ]);
    }

    public function handle(Request $request): JsonResponse
    {
        try {
            $rpc = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->error(null, -32700, 'Invalid JSON payload');
        }

        $id = $rpc['id'] ?? null;
        if ((! is_int($id) && ! is_string($id)) || ($rpc['jsonrpc'] ?? null) !== '2.0' || ! is_string($rpc['method'] ?? null)) {
            return $this->error(null, -32600, 'Request payload validation error');
        }

        // A2A treats an absent version as 0.3. We implement the 1.0 binding only.
        $version = $request->header('A2A-Version') ?? $request->query('A2A-Version');
        if (! is_string($version) || ! preg_match('/^1\.0(?:\.\d+)?$/D', $version)) {
            return $this->error($id, -32009, 'Version not supported. Send A2A-Version: 1.0');
        }

        $params = $rpc['params'] ?? [];
        if (! is_array($params)) {
            return $this->error($id, -32602, 'Invalid parameters');
        }

        if ($rpc['method'] === 'ListTasks') {
            $pageSize = $params['pageSize'] ?? 50;
            if (! is_int($pageSize) || $pageSize < 1 || $pageSize > 100) {
                return $this->error($id, -32602, 'Invalid parameters');
            }

            return $this->result($id, ['tasks' => [], 'totalSize' => 0, 'pageSize' => $pageSize, 'nextPageToken' => '']);
        }

        // Direct replies have no task lifecycle, stored context or callbacks.
        return match ($rpc['method']) {
            'SendMessage' => $this->sendMessage($id, $params),
            'GetTask', 'CancelTask' => $this->error($id, -32001, 'Task not found'),
            'SendStreamingMessage', 'SubscribeToTask', 'GetExtendedAgentCard' => $this->error($id, -32004, 'Unsupported operation'),
            'CreateTaskPushNotificationConfig', 'GetTaskPushNotificationConfig', 'ListTaskPushNotificationConfigs',
            'DeleteTaskPushNotificationConfig' => $this->error($id, -32003, 'Push notifications not supported'),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function sendMessage(string|int $id, array $params): JsonResponse
    {
        $validation = validator($params, [
            'message.messageId' => ['required', 'string', 'max:256'],
            'message.contextId' => ['sometimes', 'required', 'string', 'max:256'],
            'message.role' => ['required', 'in:ROLE_USER'],
            'message.parts' => ['required', 'array', 'list', 'max:8'],
            'message.parts.*' => ['array'],
            'configuration' => ['sometimes', 'array'],
            'configuration.acceptedOutputModes' => ['sometimes', 'array', 'list'],
        ]);
        if ($validation->fails()) {
            return $this->error($id, -32602, 'Invalid parameters');
        }
        $message = $params['message'];
        if (isset($message['taskId'])) {
            return $this->error($id, -32001, 'Task not found');
        }
        if (isset($params['configuration']['taskPushNotificationConfig'])) {
            return $this->error($id, -32003, 'Push notifications not supported');
        }
        $modes = $params['configuration']['acceptedOutputModes'] ?? [];
        if ($modes && ! in_array('text/plain', $modes, true) && ! in_array('*/*', $modes, true)) {
            return $this->error($id, -32005, 'Only text/plain is supported');
        }
        foreach ($message['parts'] as $part) {
            if (! is_string($part['text'] ?? null) || ($part['mediaType'] ?? 'text/plain') !== 'text/plain'
                || array_intersect(['url', 'raw', 'data'], array_keys($part))) {
                return $this->error($id, -32005, 'Only text/plain is supported');
            }
        }

        $query = trim(implode(' ', array_column($message['parts'], 'text')));
        if ($query === '' || mb_strlen($query) > 120 || preg_match('/[\x00-\x1F]/', $query)) {
            return $this->error($id, -32602, 'Send Portugal or a locality name of up to 120 characters');
        }
        $national = strcasecmp($query, 'Portugal') === 0;
        try {
            $summary = OutageReport::summary($national ? null : $query);
        } catch (QueryException $error) {
            report($error);

            return $this->error($id, -32603, 'Internal error');
        }
        $scope = $national ? 'Portugal' : 'Localidade indicada';
        $text = "$scope, últimas 24 horas. Luz: {$summary['power']}. Água: {$summary['water']}. "
            ."Consulta: {$summary['as_of']}. {$summary['notice']}";

        return $this->result($id, ['message' => [
            'messageId' => (string) Str::uuid(),
            'contextId' => $message['contextId'] ?? (string) Str::uuid(),
            'role' => 'ROLE_AGENT',
            'parts' => [['text' => $text, 'mediaType' => 'text/plain']],
            'metadata' => ['summary' => $summary],
        ]]);
    }

    private function result(string|int $id, array $result): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result])
            ->header('Cache-Control', 'no-store');
    }

    private function error(string|int|null $id, int $code, string $message): JsonResponse
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => compact('code', 'message')]);
    }
}
