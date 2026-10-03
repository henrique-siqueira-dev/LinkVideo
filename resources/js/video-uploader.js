import axios from 'axios';

const MAX_RETRIES = 3;

function uuid() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();

    // crypto.randomUUID só existe em HTTPS/localhost.
    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
        (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
    );
}

function formatBytes(bytes) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (bytes >= 1024 && i < units.length - 1) {
        bytes /= 1024;
        i++;
    }
    return `${bytes.toLocaleString('pt-BR', { maximumFractionDigits: i ? 1 : 0 })} ${units[i]}`;
}

/** Lê a duração (em segundos) do arquivo local antes do envio. */
function readDuration(file) {
    return new Promise((resolve) => {
        const video = document.createElement('video');
        const url = URL.createObjectURL(file);
        const done = (value) => {
            URL.revokeObjectURL(url);
            resolve(value);
        };
        video.preload = 'metadata';
        video.onloadedmetadata = () => done(Number.isFinite(video.duration) ? Math.round(video.duration) : null);
        video.onerror = () => done(null);
        video.src = url;
    });
}

/**
 * Envia o vídeo em partes para /uploads/chunk e guarda o token devolvido
 * no input hidden "video_token" do formulário.
 */
export function videoUploader(config) {
    return {
        status: config.token ? 'done' : 'idle', // idle | uploading | done | error
        token: config.token ?? '',
        name: config.name ?? '',
        size: config.size ?? 0,
        duration: config.duration ?? '',
        progress: config.token ? 100 : 0,
        error: '',
        dragging: false,
        submitting: false,
        controller: null,

        get sizeLabel() {
            return this.size ? formatBytes(this.size) : '';
        },

        get uploadedLabel() {
            return formatBytes((this.size * this.progress) / 100);
        },

        onInput(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (file) this.start(file);
        },

        onDrop(event) {
            this.dragging = false;
            const file = event.dataTransfer.files[0];
            if (file) this.start(file);
        },

        validate(file) {
            const extension = file.name.split('.').pop().toLowerCase();
            if (!config.extensions.includes(extension)) {
                return `Formato não suportado. Use: ${config.extensions.join(', ').toUpperCase()}.`;
            }
            if (file.size > config.maxBytes) {
                return `O vídeo excede o limite de ${config.maxLabel}.`;
            }
            return null;
        },

        async start(file) {
            this.cancel();

            const problem = this.validate(file);
            if (problem) {
                this.status = 'error';
                this.error = problem;
                return;
            }

            this.name = file.name;
            this.size = file.size;
            this.token = '';
            this.progress = 0;
            this.error = '';
            this.status = 'uploading';
            this.duration = (await readDuration(file)) ?? '';

            const controller = new AbortController();
            this.controller = controller;

            try {
                this.token = await this.send(file, controller.signal);
                this.progress = 100;
                this.status = 'done';
            } catch (error) {
                if (controller.signal.aborted) return;
                this.status = 'error';
                this.error =
                    (error.response?.status === 419 ? 'Sua sessão expirou. Recarregue a página e entre novamente.' : null) ??
                    error.response?.data?.errors?.chunk?.[0] ??
                    error.response?.data?.message ??
                    'Falha na conexão durante o envio. Tente novamente.';
            } finally {
                if (this.controller === controller) this.controller = null;
            }
        },

        async send(file, signal) {
            const uploadId = uuid();
            const chunkSize = config.chunkSize;
            const total = Math.ceil(file.size / chunkSize);

            for (let index = 0; index < total; index++) {
                const start = index * chunkSize;
                const blob = file.slice(start, Math.min(start + chunkSize, file.size));

                const form = new FormData();
                form.append('upload_id', uploadId);
                form.append('index', index);
                form.append('total', total);
                form.append('filename', file.name);
                form.append('filesize', file.size);
                form.append('chunk', blob, `${uploadId}.part`);

                const response = await this.postWithRetry(form, signal, (loaded) => {
                    this.progress = Math.min(99, ((start + loaded) / file.size) * 100);
                });

                if (response.data.done) return response.data.token;
            }

            throw new Error('Upload terminou sem confirmação do servidor.');
        },

        async postWithRetry(form, signal, onProgress) {
            for (let attempt = 1; ; attempt++) {
                try {
                    return await axios.post(config.url, form, {
                        signal,
                        onUploadProgress: (e) => onProgress(e.loaded),
                    });
                } catch (error) {
                    // Erros de validação (422) não adiantam repetir.
                    const status = error.response?.status;
                    if (signal.aborted || attempt >= MAX_RETRIES || (status && status < 500)) throw error;
                    await new Promise((r) => setTimeout(r, 1000 * attempt));
                }
            }
        },

        onSubmit(event, videoRequired) {
            if (this.status === 'uploading') {
                event.preventDefault();
                return;
            }
            if (videoRequired && !this.token) {
                event.preventDefault();
                this.status = 'error';
                this.error = 'Selecione o arquivo de vídeo.';
                return;
            }
            this.submitting = true;
        },

        cancel() {
            this.controller?.abort();
            this.controller = null;
        },

        reset() {
            this.cancel();
            Object.assign(this, { status: 'idle', token: '', name: '', size: 0, duration: '', progress: 0, error: '' });
        },
    };
}
