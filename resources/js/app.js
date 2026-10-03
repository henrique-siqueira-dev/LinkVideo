import './bootstrap';
import Alpine from 'alpinejs';
import { videoUploader } from './video-uploader';
import { clientLinkModal, copyButton } from './client-links';

/**
 * Modal do player: qualquer botão "Assistir" chama $store.player.open(video).
 */
Alpine.store('player', {
    video: null,

    open(video) {
        this.video = video;
        document.documentElement.classList.add('overflow-hidden');
    },

    close() {
        this.video = null;
        document.documentElement.classList.remove('overflow-hidden');
    },
});

Alpine.data('coverPreview', (initialUrl = null) => ({
    url: initialUrl,

    pick(event) {
        const file = event.target.files[0];
        if (!file) return;
        if (this.url?.startsWith('blob:')) URL.revokeObjectURL(this.url);
        this.url = URL.createObjectURL(file);
    },
}));

Alpine.data('videoUploader', videoUploader);
Alpine.data('clientLinkModal', clientLinkModal);
Alpine.data('copyButton', copyButton);

window.Alpine = Alpine;
Alpine.start();
