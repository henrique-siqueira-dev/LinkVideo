import axios from 'axios';

const PARALLEL = 3;
const MAX_ATTEMPTS = 4;
const SIGN_BATCH = 100;
const URL_LIFE_USED = 0.9;

const fill = (template, token) => template.replace('__TOKEN__', encodeURIComponent(token));

function putPart(url, blob, signal, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        const onAbort = () => xhr.abort();
        const finish = (settle, value) => {
            signal.removeEventListener('abort', onAbort);
            settle(value);
        };

        xhr.open('PUT', url);
        xhr.upload.onprogress = (e) => onProgress(e.loaded);
        xhr.onload = () =>
            xhr.status >= 200 && xhr.status < 300
                ? finish(resolve)
                : finish(reject, Object.assign(new Error(`PUT ${xhr.status}`), { storageStatus: xhr.status }));
        xhr.onerror = () => finish(reject, new Error('network'));
        xhr.onabort = () => finish(reject, new Error('aborted'));
        signal.addEventListener('abort', onAbort);
        xhr.send(blob);
    });
}

async function openUpload(file, { noxem }, signal) {
    const { data } = await axios.post(
        noxem.startUrl,
        { filename: file.name, filesize: file.size, content_type: file.type || null },
        { signal },
    );
    const state = {
        token: data.token,
        partSize: data.partSize,
        total: data.partCount,
        signed: new Map(),
        sent: new Map(),
        get next() {
            return this.sent.size;
        },
    };
    remember(state, data);
    return state;
}

function remember(state, { parts, expiresIn }) {
    const renewAt = Date.now() + expiresIn * 1000 * URL_LIFE_USED;
    for (const part of parts) state.signed.set(part.partNumber, { ...part, renewAt });
}

export function discardNoxemUpload({ noxem }, state) {
    axios.post(fill(noxem.abortUrl, state.token)).catch(() => {});
}

export async function uploadToNoxem(file, config, onProgress, signal, resume = null) {
    const { noxem } = config;
    const state = resume ?? (await openUpload(file, config, signal));
    const stop = new AbortController();
    const stopAll = () => stop.abort();
    signal?.addEventListener('abort', stopAll);

    const sending = new Map();
    const report = () => {
        let sum = 0;
        for (const bytes of [...state.sent.values(), ...sending.values()]) sum += bytes;
        onProgress(Math.min(99, (sum / file.size) * 100));
    };

    const usable = (n) => state.signed.get(n)?.renewAt > Date.now();
    let signing = null;

    async function sign(first) {
        const numbers = [first];
        for (let n = first + 1; n <= state.total && numbers.length < SIGN_BATCH; n++) {
            if (!state.sent.has(n) && !usable(n)) numbers.push(n);
        }
        const { data } = await axios.post(fill(noxem.signUrl, state.token), { part_numbers: numbers }, { signal: stop.signal });
        remember(state, data);
    }

    async function signedPart(n) {
        while (!usable(n)) {
            signing ??= sign(n).finally(() => (signing = null));
            await signing;
        }
        return state.signed.get(n);
    }

    async function sendPart(n) {
        for (let attempt = 1; ; attempt++) {
            try {
                const part = await signedPart(n);
                stop.signal.throwIfAborted();
                const start = (n - 1) * state.partSize;
                await putPart(part.url, file.slice(start, start + part.size), stop.signal, (bytes) => {
                    sending.set(n, bytes);
                    report();
                });
                sending.delete(n);
                state.sent.set(n, part.size);
                report();
                return;
            } catch (error) {
                sending.delete(n);
                const refused = error.response && error.response.status < 500;
                if (stop.signal.aborted || refused || attempt >= MAX_ATTEMPTS) throw error;
                if (error.storageStatus) state.signed.delete(n);
                await new Promise((r) => setTimeout(r, 1000 * attempt));
            }
        }
    }

    const missing = Array.from({ length: state.total }, (_, i) => i + 1).filter((n) => !state.sent.has(n));
    const worker = async () => {
        while (missing.length && !stop.signal.aborted) await sendPart(missing.shift());
    };

    try {
        await Promise.all(Array.from({ length: PARALLEL }, worker));
        const { data } = await axios.post(fill(noxem.completeUrl, state.token), {}, { signal });
        return data;
    } catch (error) {
        stopAll();
        if (signal?.aborted) discardNoxemUpload(config, state);
        error.resume = state;
        throw error;
    } finally {
        signal?.removeEventListener('abort', stopAll);
    }
}
