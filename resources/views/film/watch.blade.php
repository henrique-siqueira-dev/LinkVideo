{{-- Tela do link fixo. O filme ocupa a tela já com a capa e o "Carregando…" e começa sozinho
     (resources/js/film.js). Vídeo em pé: altura da tela; deitado: largura da tela.
     Sem opção de download: sem botão de baixar e sem clique direito. --}}
<x-layouts.public :title="$video->title" :footer="$footer">
    <x-slot:head>
        <link rel="preload" as="image" href="{{ $coverUrl }}" fetchpriority="high">
    </x-slot:head>

    <div data-film data-vertical="{{ $video->isVertical() ? 1 : 0 }}" oncontextmenu="return false"
         class="group relative w-full overflow-hidden bg-black data-[vertical=0]:aspect-video data-[vertical=0]:max-h-svh data-[vertical=1]:h-svh">
        {{-- A própria capa, desfocada, preenche as laterais. --}}
        <div class="absolute inset-0 scale-110 bg-cover bg-center opacity-40 blur-2xl" style="background-image: url('{{ $coverUrl }}')"></div>

        <video class="absolute inset-0 size-full object-contain" controls playsinline preload="auto"
               controlslist="nodownload noremoteplayback" disableremoteplayback
               oncontextmenu="return false" draggable="false"
               poster="{{ $coverUrl }}" src="{{ $streamUrl }}">
            Seu navegador não suporta a reprodução deste vídeo.
        </video>

        {{-- Logo e título por cima enquanto o filme não está rodando. --}}
        <div class="pointer-events-none absolute inset-x-0 top-0 bg-gradient-to-b from-black/75 via-black/30 to-transparent px-4 pb-12 pt-4 transition-opacity duration-500 group-data-[playing]:opacity-0 sm:px-6">
            <x-logo />
            <p class="mt-3 max-w-xl truncate text-lg font-bold text-white drop-shadow sm:text-xl">{{ $video->title }}</p>
        </div>

        <div data-film-loading class="pointer-events-none absolute inset-0 grid place-items-center">
            <div class="flex flex-col items-center gap-3 rounded-2xl bg-black/55 px-6 py-4 backdrop-blur-sm">
                <span class="size-10 animate-spin rounded-full border-[3px] border-white/20 border-t-white"></span>
                <span class="text-sm font-medium text-white/90">Carregando…</span>
            </div>
        </div>

        {{-- Começou sem som (o navegador não deixa com som sem um toque) ou não começou:
             um toque em qualquer lugar ativa o som e, no celular, a tela cheia. --}}
        <button type="button" data-film-start hidden class="absolute inset-0 grid w-full place-items-center">
            <span class="flex items-center gap-2.5 rounded-full bg-brand-600 px-6 py-3.5 text-base font-semibold text-white shadow-2xl shadow-black/60 ring-4 ring-white/10">
                <x-icon data-film-icon="sound" name="volume" class="size-5" />
                <x-icon data-film-icon="play" name="play" class="hidden size-5" />
                <span data-film-start-label>Toque para ativar o som</span>
            </span>
        </button>

        <p data-film-error hidden class="absolute inset-x-4 top-1/2 mx-auto max-w-sm -translate-y-1/2 rounded-xl bg-black/80 px-4 py-3 text-center text-sm text-zinc-200">
            Não foi possível carregar o vídeo. Verifique a internet e abra o link de novo.
        </p>
    </div>

    <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-6 sm:px-6">
        <div class="flex flex-wrap items-center gap-3">
            <x-rating-badge :rating="$video->age_rating" />
            <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">{{ $video->title }}</h1>
        </div>
        <p class="mt-2 text-sm text-zinc-400">
            {{ $video->genre->label() }}
            @if ($video->formattedDuration()) <span class="text-ink-600">•</span> {{ $video->formattedDuration() }} @endif
            <span class="text-ink-600">•</span> {{ $video->age_rating->description() }}
        </p>

        @if ($video->description)
            <p class="mt-5 whitespace-pre-line text-sm leading-relaxed text-zinc-300">{{ $video->description }}</p>
        @endif
    </main>
</x-layouts.public>
