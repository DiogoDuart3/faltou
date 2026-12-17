<?php

use App\Http\Middleware\AgentContent;
use App\Mcp\AgentDiscovery;
use Illuminate\Support\Facades\Route;

Route::middleware(AgentContent::class)->group(function () {
    Route::view('/', 'welcome');
    Route::view('/falta-eletricidade', 'outages.power');
    Route::view('/falta-agua', 'outages.water');

    Route::view('/guia-falta-eletricidade', 'pages.guide-power');
    Route::view('/guia-falta-agua', 'pages.guide-water');
    Route::view('/guia-kit-emergencia', 'pages.guide-kit');
    Route::view('/guia-indemnizacao', 'pages.guide-compensation');
    Route::view('/contactos', 'pages.contacts');

});

Route::get('/sitemap.xml', function () {
    return response()
        ->view('sitemap', [], 200)
        ->header('Content-Type', 'application/xml');
});

Route::prefix('.well-known')->group(function () {
    Route::get('/mcp/server-card.json', [AgentDiscovery::class, 'card']);
    Route::get('/mcp.json', [AgentDiscovery::class, 'card']);
    Route::get('/api-catalog', [AgentDiscovery::class, 'catalog']);
    Route::get('/agent-skills/index.json', [AgentDiscovery::class, 'skills']);
    Route::get('/agent-skills/consultar-avisos/SKILL.md', [AgentDiscovery::class, 'skill']);
    Route::get('/search', [AgentDiscovery::class, 'search'])->middleware('throttle:60,1');
});
