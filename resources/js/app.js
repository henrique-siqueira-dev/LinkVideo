import './bootstrap';
import Alpine from 'alpinejs';
import { videoUploader } from './video-uploader';
import { copyButton } from './copy';
import './money';
import { barChart } from './charts';
import { uploadQueue } from './upload-queue';
import { videoProblemStore } from './video-problem';
import { recoverOnExpiry } from './media-recover';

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

    recover(element) {
        recoverOnExpiry(element);
    },
});

Alpine.store('finance', { open: false });

Alpine.store('videoProblem', videoProblemStore);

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
Alpine.data('copyButton', copyButton);
Alpine.data('barChart', barChart);
Alpine.data('uploadQueue', uploadQueue);

window.Alpine = Alpine;
Alpine.start();
