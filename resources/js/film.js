/**
 * Tela do link fixo (film/watch.blade.php). Leve de propósito: sem Alpine, sem o JS do painel.
 *
 * O filme começa sozinho. Os navegadores só deixam começar COM SOM depois de um toque na página,
 * então: tenta com som; se não deixar, começa sem som e mostra "Toque para ativar o som".
 * Esse toque liga o som e, no celular/tablet, abre a tela cheia (deitando a tela se o vídeo
 * for horizontal, onde o aparelho permite). Tela cheia também só é permitida depois de um toque.
 */
const stage = document.querySelector('[data-film]');

if (stage) {
    const video = stage.querySelector('video');
    const loading = stage.querySelector('[data-film-loading]');
    const start = stage.querySelector('[data-film-start]');
    const label = stage.querySelector('[data-film-start-label]');
    const error = stage.querySelector('[data-film-error]');
    const touchDevice = window.matchMedia('(pointer: coarse)').matches;

    const isVertical = () =>
        video.videoWidth ? video.videoHeight > video.videoWidth : stage.dataset.vertical === '1';

    const setLoading = (on) => (loading.hidden = !on);

    function offer(kind) {
        const verb = touchDevice ? 'Toque' : 'Clique';
        label.textContent = kind === 'sound' ? `${verb} para ativar o som` : `${verb} para assistir`;
        stage.querySelector('[data-film-icon="sound"]').classList.toggle('hidden', kind !== 'sound');
        stage.querySelector('[data-film-icon="play"]').classList.toggle('hidden', kind === 'sound');
        start.hidden = false;
    }

    function lockOrientation() {
        screen.orientation?.lock?.(isVertical() ? 'portrait' : 'landscape').catch(() => {});
    }

    function enterFullscreen() {
        const request = video.requestFullscreen ?? video.webkitRequestFullscreen;
        try {
            if (request) {
                Promise.resolve(request.call(video)).then(lockOrientation, () => {});
            } else {
                video.webkitEnterFullscreen?.(); // iPhone
            }
        } catch {
            // Sem tela cheia neste aparelho: segue tocando na página.
        }
    }

    async function autoplay() {
        try {
            await video.play();
        } catch {
            video.muted = true;
            try {
                await video.play();
                offer('sound');
            } catch {
                // Bloqueado até sem som (ex.: modo economia de energia do iPhone).
                video.muted = false;
                setLoading(false);
                offer('play');
            }
        }
    }

    start.addEventListener('click', () => {
        start.hidden = true;
        video.muted = false;
        video.volume = 1;
        video.play().catch(() => {});
        if (touchDevice) enterFullscreen();
    });

    video.addEventListener('loadedmetadata', () => (stage.dataset.vertical = isVertical() ? '1' : '0'));
    video.addEventListener('waiting', () => !video.paused && setLoading(true));
    video.addEventListener('playing', () => {
        setLoading(false);
        stage.dataset.playing = '';
    });
    for (const event of ['pause', 'ended']) {
        video.addEventListener(event, () => delete stage.dataset.playing);
    }
    video.addEventListener('error', () => {
        setLoading(false);
        start.hidden = true;
        error.hidden = false;
    });

    document.addEventListener('fullscreenchange', () => {
        try {
            if (!document.fullscreenElement) screen.orientation?.unlock?.();
        } catch {
            // Aparelho sem controle de orientação.
        }
    });

    autoplay();
}
