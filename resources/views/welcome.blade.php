@extends('layouts.app')

@section('title', 'Faltou - Alertas comunitários de luz e água em Portugal')
@section(
    'description',
    'Partilha avisos de falta de eletricidade e água com localização rápida e visibilidade por 24 horas.'
)

@push('schema')
    <script type="application/ld+json">
    {
      "@@context": "https://schema.org",
      "@@type": "WebSite",
      "name": "Faltou",
      "url": "{{ url('/') }}"
    }
    </script>
@endpush

@section('content')
    <section class="container-page home-start" aria-labelledby="home-title">
        <h1 id="home-title">Faltou a luz ou a água?</h1>
        <p>Avise os seus vizinhos ou consulte os avisos da sua zona.</p>
        <div class="report-actions">
            @foreach ([
                ['power', 'eletricidade', 'zap', 'Falta de luz'],
                ['water', 'agua', 'droplet', 'Falta de água'],
            ] as [$type, $slug, $icon, $label])
                <a class="report-cta report-cta-{{ $type }}" href="{{ url('/falta-'.$slug) }}">
                    <span class="action-icon"><x-icon :name="$icon" :size="30" /></span>
                    <span><strong>{{ $label }}</strong><span>Publicar aviso</span></span>
                    <x-icon name="arrow-right" :size="26" class="ml-auto shrink-0" />
                </a>
            @endforeach
        </div>
    </section>

    <section id="mapa" class="container-page community" aria-labelledby="avisos-recentes">
        <div class="community-heading">
            <h2 id="avisos-recentes">Avisos das últimas 24 horas</h2>
            <span class="freshness" role="status" data-freshness>A consultar avisos…</span>
        </div>
        <div class="community-panel">
            <div class="report-browser">
                <label for="zona" class="font-semibold">Procurar por localidade</label>
                <div class="search-field">
                    <x-icon name="map-pin" :size="21" />
                    <input type="search" id="zona" data-zone placeholder="Ex. Coimbra" autocomplete="off">
                </div>
                <div class="tabs tabs-full" role="group" aria-label="Filtrar por serviço">
                    @foreach (['all' => 'Todos', 'power' => 'Luz', 'water' => 'Água'] as $type => $label)
                        <button type="button" class="tab" aria-pressed="{{ $type === 'all' ? 'true' : 'false' }}" data-feed-filter="{{ $type }}">
                            {{ $label }} <span data-report-count="{{ $type }}">–</span>
                        </button>
                    @endforeach
                </div>
                <div class="report-results" data-report-feed aria-live="polite">
                    <noscript>Ative o JavaScript para ver a lista ou consulte o <a class="underline" href="/api/summary">resumo nacional</a>.</noscript>
                    <div class="skeleton"></div>
                </div>
            </div>
            <div class="home-map">
                <div class="map map--xl" data-report-map data-map-scope="all" aria-label="Mapa de avisos">A carregar mapa…</div>
                <button class="btn btn-secondary" type="button" data-locate aria-describedby="gps-feedback">
                    <x-icon name="locate" class="shrink-0" /> A minha localização
                </button>
                <button class="btn btn-secondary" type="button" data-map-reset hidden>Voltar à vista geral</button>
                <div class="map-legend">
                    <span class="legend-item"><span class="legend-dot legend-power"></span> Luz</span>
                    <span class="legend-item"><span class="legend-dot legend-water"></span> Água</span>
                </div>
            </div>
        </div>
        <p id="gps-feedback" data-location-feedback role="status"></p>
        <p class="mt-3 text-sm text-muted">Os avisos são da comunidade. Para comunicar uma avaria ao fornecedor, consulte os <a class="font-semibold underline" href="/contactos">contactos de avaria</a>.</p>
    </section>

    {{-- Emergency strip --}}
    <section class="container-page mt-6 sm:mt-8">
        <div class="flex flex-col gap-4 rounded-2xl bg-ink p-5 text-white sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div class="flex items-start gap-4">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/10">
                    <x-icon name="phone" />
                </span>
                <div>
                    <h2 class="font-semibold">Avaria elétrica? Ligue à E-Redes.</h2>
                    <p class="mt-0.5 text-sm text-white/75">
                        Linha gratuita 24h. O Faltou é comunitário e não comunica avarias aos operadores.
                    </p>
                </div>
            </div>
            <div class="grid shrink-0 gap-2 sm:flex">
                <a href="tel:800506506" class="btn bg-white text-ink tabular-nums hover:bg-white/90">
                    <x-icon name="phone" :size="16" /> 800 506 506
                </a>
                <a href="{{ url('/contactos') }}" class="btn border border-white/25 text-white hover:bg-white/10">Contactos</a>
            </div>
        </div>
    </section>

    {{-- How it works --}}
    <section id="como-funciona" class="container-page scroll-mt-20 pt-10 sm:pt-14">
        <h2 class="text-xl font-semibold sm:text-2xl">Como funciona</h2>
        <ol class="mt-4 grid gap-3 md:grid-cols-3 md:gap-4">
            @foreach ([
                ['title' => 'Indique onde', 'text' => 'Escolha o concelho, use a sua localização ou toque no mapa.'],
                ['title' => 'Publique o aviso', 'text' => 'Uma frase curta chega. O aviso fica visível durante 24 horas para quem está por perto.'],
                ['title' => 'Acompanhe a zona', 'text' => 'Veja outros avisos, deixe comentários e avise quando o serviço for restabelecido.'],
            ] as $i => $step)
                <li class="card-flat flex gap-3 !p-4">
                    <span class="step-number">{{ $i + 1 }}</span>
                    <div>
                        <h3 class="font-semibold">{{ $step['title'] }}</h3>
                        <p class="mt-0.5 text-sm text-muted">{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Guides --}}
    <section class="container-page pt-10 sm:pt-14">
        <div class="flex items-end justify-between gap-4">
            <h2 class="text-xl font-semibold sm:text-2xl">Guias práticos</h2>
            <a href="{{ url('/contactos') }}" class="btn btn-ghost -mr-3 hidden sm:inline-flex">
                Contactos de avaria <x-icon name="arrow-right" :size="16" />
            </a>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4">
            @foreach ([
                ['url' => '/guia-falta-eletricidade', 'title' => 'Sem luz: o que fazer', 'text' => 'Verificações em casa, segurança e quem contactar.', 'icon' => 'zap', 'tone' => 'ember'],
                ['url' => '/guia-falta-agua', 'title' => 'Sem água: o que fazer', 'text' => 'Identifique a causa e saiba cuidados no regresso da água.', 'icon' => 'droplet', 'tone' => 'river'],
                ['url' => '/guia-kit-emergencia', 'title' => 'Kit de emergência', 'text' => 'O essencial para ter em casa para 3 dias.', 'icon' => 'package', 'tone' => 'sand'],
                ['url' => '/guia-indemnizacao', 'title' => 'Pedir indemnização', 'text' => 'Equipamentos danificados? Saiba como reclamar.', 'icon' => 'scale', 'tone' => ''],
            ] as $guide)
                <a href="{{ url($guide['url']) }}"
                    class="group card-flat flex items-center gap-4 !p-4 transition hover:border-ink/25 lg:flex-col lg:items-start lg:!p-5">
                    <span class="icon-tile {{ $guide['tone'] ? 'icon-tile-' . $guide['tone'] : '' }}">
                        <x-icon :name="$guide['icon']" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold">{{ $guide['title'] }}</span>
                        <span class="mt-0.5 block text-sm text-muted">{{ $guide['text'] }}</span>
                    </span>
                    <x-icon name="chevron-right" :size="18" class="shrink-0 text-muted transition group-hover:translate-x-0.5 lg:hidden" />
                </a>
            @endforeach
        </div>
    </section>
@endsection
