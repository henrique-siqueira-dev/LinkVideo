import { recoverOnExpiry } from './media-recover';

const stage = document.querySelector('[data-film]');
const video = stage?.querySelector('video');

if (video) {
    recoverOnExpiry(video);

    const loading = stage.querySelector('[data-film-loading]');
    const start = stage.querySelector('[data-film-start]');
    const error = stage.querySelector('[data-film-error]');

    const isVertical = () =>
        video.videoWidth ? video.videoHeight > video.videoWidth : stage.dataset.vertical === '1';

    const setLoading = (on) => (loading.hidden = !on);

    function lockOrientation() {
        screen.orientation?.lock?.(isVertical() ? 'portrait' : 'landscape').catch(() => {});
    }

    function enterFullscreen() {
        const request = video.requestFullscreen ?? video.webkitRequestFullscreen;
        try {
            if (request) {
                Promise.resolve(request.call(video)).then(lockOrientation, () => {});
            } else {
                video.webkitEnterFullscreen?.();
            }
        } catch {
        }
    }

    start.addEventListener('click', () => {
        start.hidden = true;
        video.controls = true;
        setLoading(video.readyState < HTMLMediaElement.HAVE_FUTURE_DATA);
        video.play().catch(() => {
            setLoading(false);
            start.hidden = false;
        });
        enterFullscreen();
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
        }
    });
}
