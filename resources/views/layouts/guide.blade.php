@extends('layouts.app')

@php
    $allGuides = [
        ['url' => '/guia-falta-eletricidade', 'title' => 'Sem luz: o que fazer', 'icon' => 'zap', 'tone' => 'ember'],
        ['url' => '/guia-falta-agua', 'title' => 'Sem água: o que fazer', 'icon' => 'droplet', 'tone' => 'river'],
        ['url' => '/guia-kit-emergencia', 'title' => 'Kit de emergência', 'icon' => 'package', 'tone' => 'sand'],
        ['url' => '/guia-indemnizacao', 'title' => 'Pedir indemnização', 'icon' => 'scale', 'tone' => ''],
        ['url' => '/contactos', 'title' => 'Contactos de avaria', 'icon' => 'phone', 'tone' => ''],
    ];
    $currentPath = '/' . ltrim(request()->path(), '/');
    $otherGuides = array_values(array_filter($allGuides, fn ($g) => $g['url'] !== $currentPath));
    $guideTone = trim($__env->yieldContent('guide-tone'));
@endphp

@section('content')
    <section id="inicio-guia" class="guide-head border-b border-line bg-white">
        <div class="container-page max-w-5xl pt-4 pb-6 sm:pt-6 sm:pb-10">
            <nav class="flex flex-wrap items-center gap-1 text-muted" aria-label="Navegação estrutural">
                <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center underline underline-offset-4 hover:text-ink">Início</a>
                <x-icon name="chevron-right" :size="14" />
                <span>@yield('guide-section', 'Guias')</span>
                <button class="btn btn-secondary ml-auto" type="button" data-guide-print hidden>Imprimir</button>
            </nav>
            <div class="mt-2 flex items-start gap-3 sm:mt-4 sm:gap-4">
                <span class="icon-tile {{ $guideTone ? 'icon-tile-' . $guideTone : '' }} sm:!h-12 sm:!w-12">
                    <x-icon :name="trim($__env->yieldContent('guide-icon', 'book'))" :size="22" />
                </span>
                <div class="min-w-0">
                    <h1 class="max-w-3xl text-[1.75rem] leading-tight font-semibold tracking-tight sm:text-4xl">
                        @yield('guide-heading')
                    </h1>
                    <p class="mt-2 max-w-2xl text-base text-muted sm:text-lg">@yield('guide-lead')</p>
                </div>
            </div>
            <nav aria-label="Acesso rápido" class="guide-actions">
                @yield('guide-actions')
            </nav>
        </div>
    </section>

    <section class="guide-content container-page max-w-5xl py-6 sm:py-10">
        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-10">
            <article class="prose-guide min-w-0">
                @yield('guide-body')
            </article>

            <aside class="space-y-4 lg:self-start" aria-label="Informação complementar">
                @yield('guide-aside')
            </aside>
        </div>
    </section>

    <section class="guide-related border-t border-line bg-white">
        <div class="container-page max-w-5xl py-8 sm:py-10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xl font-semibold">Mais ajuda</h2>
                <a class="btn btn-secondary" href="#inicio-guia">
                    <x-icon name="chevron-down" class="rotate-180" /> Voltar ao início
                </a>
            </div>
            <div class="mt-3 grid gap-2 sm:grid-cols-2 sm:gap-3">
                @foreach (array_slice($otherGuides, 0, 4) as $guide)
                    <a href="{{ url($guide['url']) }}" class="link-row">
                        <span class="flex items-center gap-3">
                            <span class="icon-tile !h-9 !w-9 {{ $guide['tone'] ? 'icon-tile-' . $guide['tone'] : '' }}">
                                <x-icon :name="$guide['icon']" :size="18" />
                            </span>
                            {{ $guide['title'] }}
                        </span>
                        <x-icon name="chevron-right" :size="16" class="shrink-0 text-muted" />
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        const guidePrint = document.querySelector('[data-guide-print]');
        if (typeof window.print === 'function') {
            guidePrint.hidden = false;
            guidePrint.addEventListener('click', () => window.print());
        }
    </script>
@endpush
