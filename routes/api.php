<?php

use App\Http\Controllers\OutageCommentController;
use App\Http\Controllers\OutageReportController;
use App\Mcp\AgentAccess;
use App\Mcp\FaltouServer;
use App\Mcp\OutageAgent;
use App\Models\OutageReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Route::get('/reports', [OutageReportController::class, 'index']);
Route::post('/reports', [OutageReportController::class, 'store'])->middleware('throttle:reports');

Route::get('/comments', [OutageCommentController::class, 'index']);
Route::post('/comments', [OutageCommentController::class, 'store'])->middleware('throttle:comments');

Mcp::web('/mcp', FaltouServer::class)->middleware('throttle:60,1');

Route::get('/summary', function (Request $request) {
    $data = validator($request->query(), ['locality' => ['sometimes', 'string', 'min:1', 'max:120']]);
    if ($data->fails()) {
        return response()->json($data->errors(), 422);
    }

    return response()->json(OutageReport::summary($data->validated()['locality'] ?? null))
        ->header('Cache-Control', 'no-store');
})->middleware('throttle:60,1');

Route::post('/a2a', [OutageAgent::class, 'handle'])->middleware('throttle:60,1');

Route::post('/agent/register', [AgentAccess::class, 'register'])->middleware('throttle:10,1');
Route::post('/agent/summaries', [AgentAccess::class, 'summaries'])->middleware('throttle:12,1');
