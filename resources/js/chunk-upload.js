import axios from 'axios';
import { discardNoxemUpload, uploadToNoxem } from './noxem-upload';

const MAX_ATTEMPTS = 5;

const READ_TIMEOUT_MS = 15000;

export function uuid() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();

    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
        (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16),
    );
}

export function formatBytes(bytes) {
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (bytes >= 1024 && i < units.length - 1) {
        bytes /= 1024;
        i++;
    }
    return `${bytes.toLocaleString('pt-BR', { maximumFractionDigits: i ? 1 : 0 })} ${units[i]}`;
}

export function readVideoInfo(file) {
    return new Promise((resolve) => {
        const video = document.createElement('video');
        const url = URL.createObjectURL(file);
        let finished = false;
        const done = (value) => {
            if (finished) return;
            finished = true;
            clearTimeout(timer);
            video.removeAttribute('src');
            video.load();
            URL.revokeObjectURL(url);
            resolve(value);
        };
        const timer = setTimeout(() => done({ duration: null, width: null, height: null, problem: null }), READ_TIMEOUT_MS);

        video.preload = 'metadata';
        video.muted = true;
        video.onloadedmetadata = () =>
            done({
                duration: Number.isFinite(video.duration) ? Math.round(video.duration) : null,
                width: video.videoWidth || null,
                height: video.videoHeight || null,
                problem: video.videoWidth ? null : 'no-picture',
            });
        video.onerror = () => done({ duration: null, width: null, height: null, problem: 'unreadable' });
        video.src = url;
    });
}

async function sha256(blob) {
    if (!window.crypto?.subtle) return null;
    const digest = await window.crypto.subtle.digest('SHA-256', await blob.arrayBuffer());
    return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
}

async function postWithRetry(url, form, signal, onProgress) {
    for (let attempt = 1; ; attempt++) {
        try {
            return await axios.post(url, form, { signal, onUploadProgress: (e) => onProgress(e.loaded) });
        } catch (error) {
            const status = error.response?.status;
            const retryable = !status || status >= 500 || status === 409;
            if (signal?.aborted || attempt >= MAX_ATTEMPTS || !retryable) throw error;
            await new Promise((r) => setTimeout(r, 1000 * attempt));
        }
    }
}

export function uploadVideo(file, config, onProgress, signal, resume = null) {
    const upload = config.driver === 'noxem' ? uploadToNoxem : uploadInChunks;
    return upload(file, config, onProgress, signal, resume);
}

export function discardUpload(config, resume) {
    if (config.driver === 'noxem' && resume) discardNoxemUpload(config, resume);
}

async function uploadInChunks(file, { url, chunkSize }, onProgress, signal, resume = null) {
    const total = Math.ceil(file.size / chunkSize);
    const state = { uploadId: resume?.uploadId ?? uuid(), next: resume?.next ?? 0, total };

    try {
        while (state.next < total) {
            const index = state.next;
            const start = index * chunkSize;
            const chunk = file.slice(start, Math.min(start + chunkSize, file.size));
            const checksum = await sha256(chunk);

            const form = new FormData();
            form.append('upload_id', state.uploadId);
            form.append('index', index);
            form.append('total', total);
            form.append('filename', file.name);
            form.append('filesize', file.size);
            if (checksum) form.append('checksum', checksum);
            form.append('chunk', chunk, `${state.uploadId}.part`);

            const response = await postWithRetry(url, form, signal, (loaded) => {
                onProgress(Math.min(99, ((start + loaded) / file.size) * 100));
            });

            if (response.data.done) return response.data;
            state.next = Math.max(index + 1, response.data.received ?? 0);
        }
    } catch (error) {
        error.resume = state;
        throw error;
    }

    throw new Error('O envio terminou sem confirmação do servidor.');
}

export function describeUploadError(error) {
    const status = error.response?.status;
    const data = error.response?.data ?? {};
    const part = error.resume?.total > 1 ? ` (parou na parte ${error.resume.next + 1} de ${error.resume.total})` : '';

    if (status === 419 || status === 401) {
        return { kind: 'session', message: 'Sua sessão expirou. Recarregue a página e entre novamente.' };
    }
    if (data.errors?.video_file) {
        return { kind: 'file', message: data.errors.video_file[0], convert: Boolean(data.convert) };
    }
    if (data.errors?.chunk) {
        return { kind: 'upload', message: data.errors.chunk[0], resumable: false };
    }
    if (error.storageStatus) {
        return {
            kind: 'upload',
            message: `O armazenamento da Noxem Cloud recusou o vídeo (erro ${error.storageStatus})${part}.`,
            resumable: true,
        };
    }
    if (status === 413) {
        return {
            kind: 'upload',
            message: 'O servidor recusou o tamanho das partes do envio (erro 413). Diminua VIDEO_CHUNK_MB no .env do servidor (ex.: 2) e tente de novo.',
            resumable: false,
        };
    }
    if (status === 409) {
        return {
            kind: 'upload',
            message: `${data.message ?? 'Uma parte do vídeo chegou com defeito.'} Reenviamos ${MAX_ATTEMPTS} vezes sem sucesso.`,
            resumable: true,
        };
    }
    if (status === 503 && data.retry) {
        return { kind: 'upload', message: data.message, resumable: Boolean(error.resume) };
    }
    if (status >= 500) {
        return { kind: 'upload', message: `O servidor falhou ao receber o vídeo (erro ${status})${part}.`, resumable: Boolean(error.resume) };
    }
    if (!status && error.isAxiosError && !error.resume) {
        return { kind: 'upload', message: 'A conexão caiu antes de começar o envio. Confira a internet e tente de novo.', resumable: false };
    }
    if (!status && error.resume) {
        return {
            kind: 'upload',
            message: `A conexão caiu durante o envio${part}. Confira a internet e tente de novo: o envio continua de onde parou.`,
            resumable: true,
        };
    }

    return { kind: 'upload', message: data.message ?? error.message ?? 'O envio do vídeo falhou.', resumable: false };
}

export function uploadErrorMessage(error) {
    if (error.response?.status === 419) return 'Sua sessão expirou. Recarregue a página e entre novamente.';
    return (
        error.response?.data?.errors?.chunk?.[0] ??
        error.response?.data?.message ??
        'Falha na conexão durante o envio. Tente novamente.'
    );
}
