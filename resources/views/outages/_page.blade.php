@php
    $btnClass = $type === 'water' ? 'btn-water' : 'btn-power';
@endphp

<section class="container-page pt-5 sm:pt-8" data-outage-page data-outage-type="{{ $type }}">
    <div class="flex items-center gap-3 sm:gap-4">
        <span class="icon-tile icon-tile-{{ $tone }} !h-12 !w-12"><x-icon :name="$icon" :size="24" /></span>
        <div class="min-w-0">
            <h1 class="text-2xl leading-tight font-semibold tracking-tight sm:text-3xl">{{ $title }}</h1>
            <p class="mt-1 text-muted">Este aviso informa a comunidade. Para comunicar a avaria ao operador,
                <a class="font-medium underline underline-offset-4" href="{{ url('/contactos') }}">consulte os contactos</a>.
            </p>
        </div>
    </div>

    <div class="mt-5 grid grid-cols-1 items-start gap-5 sm:mt-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:gap-6">

        {{-- Report form --}}
        <form class="card min-w-0 space-y-6" data-report-form novalidate>
            <div>
                <div class="step">
                    <span class="step-number">1</span>
                    <h2 class="step-title">Onde está a acontecer?</h2>
                </div>
                <div class="mt-3 space-y-3">
                    <label class="field">
                        <span class="field-label">Concelho</span>
                        <select class="input" data-municipality aria-describedby="local-status" autocomplete="off">
                            <option value="">Escolha o concelho</option>
                        </select>
                    </label>
                    <p class="text-muted">Pode escolher o concelho sem internet. Com GPS, publica o ponto indicado pelo dispositivo.</p>
                    <div class="report-locate">
                        <button class="btn btn-secondary" type="button" data-use-location>
                            <x-icon name="locate" /> Usar GPS
                        </button>
                        <button class="btn btn-secondary" type="button" data-toggle-map aria-expanded="false" aria-controls="report-map">
                            <x-icon name="map-pin" /> <span>Marcar no mapa</span>
                        </button>
                    </div>
                    <div id="report-map" class="space-y-2" hidden>
                        <p class="text-muted">Toque no local da falha. Os outros pontos são avisos da comunidade.</p>
                        <div class="map-shell">
                            <div class="map" data-map aria-label="{{ $mapCaption }}">A carregar mapa…</div>
                        </div>
                    </div>
                    <p class="text-muted" role="status" data-map-message hidden></p>
                    <div class="location-status" data-location-status-box>
                        <x-icon name="map-pin" :size="18" class="shrink-0" />
                        <span id="local-status" class="min-w-0 break-words" data-location-status role="status">Ainda não escolheu o local.</span>
                    </div>
                    <details class="group">
                        <summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 text-sm font-medium text-muted hover:text-ink [&::-webkit-details-marker]:hidden">
                            <x-icon name="chevron-right" :size="14" class="transition group-open:rotate-90" />
                            Inserir coordenadas
                        </summary>
                        <div class="mt-1 grid grid-cols-2 gap-3">
                            <label class="field">
                                <span class="field-label">Latitude</span>
                                <input class="input" type="text" inputmode="decimal" data-lat placeholder="39.5" />
                            </label>
                            <label class="field">
                                <span class="field-label">Longitude</span>
                                <input class="input" type="text" inputmode="decimal" data-lng placeholder="-8.0" />
                            </label>
                        </div>
                    </details>
                </div>
            </div>

            <div>
                <div class="step">
                    <span class="step-number">2</span>
                    <h2 class="step-title">O que está afetado?</h2>
                </div>
                <fieldset class="mt-3 grid grid-cols-2 gap-2">
                    <legend class="sr-only">Impacto</legend>
                    @foreach ($impacts as $value => $impactLabel)
                        <label class="choice">
                            <input type="radio" name="impact" value="{{ $value }}" class="sr-only" data-impact
                                @checked($loop->first)>
                            {{ $impactLabel }}
                        </label>
                    @endforeach
                </fieldset>
                <label class="field mt-4">
                    <span class="field-label">
                        <span>Descrição <span class="font-normal text-muted">(opcional)</span></span>
                        <span class="field-hint"><span data-count-for="note">0</span>/160</span>
                    </span>
                    <textarea class="input" rows="2" maxlength="160" data-note data-counted="note"
                        placeholder="{{ $notePlaceholder }}"></textarea>
                </label>
                <p class="mt-3 flex items-start gap-2 text-sm text-muted">
                    <x-icon name="shield" :size="16" class="mt-0.5 shrink-0" />
                    O ponto no mapa e a descrição ficam públicos durante 24 horas. Evite indicar a sua morada.
                </p>
            </div>

            <div class="sticky-submit space-y-2">
                <p class="form-status text-center" data-form-status role="status"></p>
                <button class="btn {{ $btnClass }} btn-lg w-full" type="submit">Publicar aviso</button>
            </div>
        </form>

        {{-- Live info --}}
        <div class="min-w-0 space-y-5">
            <div class="card !p-0" data-tabs>
                <div class="px-4 pt-4">
                    <h2 class="step-title">Últimas 24 horas</h2>
                    <p class="text-muted">Avisos em Portugal · <strong class="text-ink" data-report-count="{{ $type }}">–</strong></p>
                    <p class="text-muted" data-freshness role="status"></p>
                </div>
                <div class="border-b border-line p-3">
                    <div class="tabs tabs-full" role="tablist" aria-label="Atividade da comunidade">
                        <button type="button" class="tab" role="tab" aria-selected="true" id="tab-avisos-{{ $type }}"
                            aria-controls="painel-avisos-{{ $type }}" data-tab="avisos">
                            Avisos
                        </button>
                        <button type="button" class="tab" role="tab" aria-selected="false" id="tab-comentarios-{{ $type }}"
                            aria-controls="painel-comentarios-{{ $type }}" data-tab="comentarios">
                            Comentários
                        </button>
                    </div>
                </div>

                <div class="p-3 sm:p-4" role="tabpanel" id="painel-avisos-{{ $type }}"
                    aria-labelledby="tab-avisos-{{ $type }}" data-tab-panel="avisos">
                    <div class="max-h-[30rem] space-y-2 overflow-y-auto" data-report-list>
                        <div class="skeleton"></div>
                        <div class="skeleton"></div>
                    </div>
                </div>

                <div class="p-3 sm:p-4" role="tabpanel" id="painel-comentarios-{{ $type }}"
                    aria-labelledby="tab-comentarios-{{ $type }}" data-tab-panel="comentarios" data-comments hidden>
                    <form class="space-y-2" data-comment-form novalidate>
                        <label class="field-label" for="comment-{{ $type }}">
                            <span>Atualização curta para a comunidade</span>
                            <span class="field-hint shrink-0"><span data-count-for="comment">0</span>/140</span>
                        </label>
                        <div class="space-y-2">
                            <textarea id="comment-{{ $type }}" class="input" rows="2" maxlength="140" data-comment-text
                                data-counted="comment" placeholder="{{ $commentPlaceholder }}"></textarea>
                            <button class="btn btn-primary w-full" type="submit">
                                <x-icon name="send" :size="18" /> Enviar comentário
                            </button>
                        </div>
                        <p class="form-status" data-comment-status role="status"></p>
                    </form>
                    <div class="mt-3 max-h-96 space-y-2 overflow-y-auto" data-comment-list>
                        <div class="skeleton !h-12"></div>
                    </div>
                </div>
            </div>

            <div class="card-flat flex flex-col gap-4">
                <div class="flex items-start gap-3">
                    <span class="icon-tile"><x-icon name="phone" :size="18" /></span>
                    <div>
                        <div class="font-semibold">{{ $contactTitle }}</div>
                        <p class="text-sm text-muted">{{ $contactText }}</p>
                    </div>
                </div>
                <div class="report-help-actions">
                    @if (!empty($contactPhone))
                        <a href="tel:{{ str_replace(' ', '', $contactPhone) }}" class="btn btn-secondary tabular-nums">
                            <x-icon name="phone" :size="16" /> {{ $contactPhone }}
                        </a>
                    @else
                        <a href="{{ url('/contactos') }}" class="btn btn-secondary">Ver contactos</a>
                    @endif
                    <a href="{{ url($guideUrl) }}" class="btn btn-secondary">O que fazer <x-icon name="arrow-right" :size="14" /></a>
                </div>
            </div>
        </div>
    </div>
</section>
