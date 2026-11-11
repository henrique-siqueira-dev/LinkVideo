import { describeUploadError, formatBytes, readVideoInfo, uploadInChunks } from './chunk-upload';
import { acceptList, precheckProblem, uploadProblem, warningProblem } from './video-problem';

/**
 * Envia o vídeo em partes para /uploads/chunk e guarda o token devolvido
 * no input hidden "video_token" do formulário. Se o arquivo tiver defeito, o envio cair
 * ou o formato puder não tocar, abre o modal de problema e pede outro arquivo ou reenvio.
 */
export function videoUploader(config) {
    const accept = acceptList(config.extensions);

    return {
        status: config.token ? 'done' : 'idle', // idle | uploading | done | error
        token: config.token ?? '',
        name: config.name ?? '',
        size: config.size ?? 0,
        duration: config.duration ?? '',
        width: '',
        height: '',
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

        /** Arquivo novo: confere no navegador e envia. */
        async start(file) {
            this.cancel();

            const problem = this.validate(file);
            if (problem) {
                this.fail(problem);
                return;
            }

            Object.assign(this, { name: file.name, size: file.size, token: '', progress: 0, error: '', status: 'uploading' });
            const info = await readVideoInfo(file);
            if (this.name !== file.name || this.status !== 'uploading') return; // trocou ou cancelou enquanto conferia
            this.duration = info.duration ?? '';
            this.width = info.width ?? '';
            this.height = info.height ?? '';

            let accepted = false;
            if (info.problem) {
                const answer = await this.$store.videoProblem.ask(precheckProblem(file, info.problem, { accept }));
                if (answer.action === 'file') return this.start(answer.file);
                if (answer.action !== 'accept') return this.fail('Escolha outro arquivo de vídeo.');
                accepted = true; // já sabe que pode não tocar: não pergunta de novo no fim
            }

            return this.send(file, { accepted });
        },

        /** Envia (ou continua enviando) o arquivo e trata o resultado. */
        async send(file, { resume = null, accepted = false } = {}) {
            const controller = new AbortController();
            this.controller = controller;
            this.status = 'uploading';
            this.error = '';

            try {
                const result = await uploadInChunks(file, config, (pct) => (this.progress = pct), controller.signal, resume);
                this.controller = null;

                if (result.warnings?.length && !accepted) {
                    const answer = await this.$store.videoProblem.ask(warningProblem(file, result, { accept }));
                    if (answer.action === 'file') return this.start(answer.file);
                    if (answer.action !== 'accept') return this.fail(result.warnings[0]);
                }

                // O servidor leu do arquivo o que o navegador não conseguiu (ex.: HEVC no Chrome).
                this.duration = this.duration || (result.info?.duration ?? '');
                this.width = this.width || (result.info?.width ?? '');
                this.height = this.height || (result.info?.height ?? '');
                this.token = result.token;
                this.progress = 100;
                this.status = 'done';
            } catch (error) {
                if (controller.signal.aborted) return;
                this.controller = null;

                const problem = describeUploadError(error);
                this.fail(problem.message);
                const answer = await this.$store.videoProblem.ask(uploadProblem(file, problem, { accept }));
                if (answer.action === 'retry') return this.send(file, { resume: problem.resumable ? error.resume : null, accepted });
                if (answer.action === 'file') return this.start(answer.file);
            }
        },

        fail(message) {
            Object.assign(this, { status: 'error', error: message, token: '' });
        },

        onSubmit(event, videoRequired) {
            if (this.status === 'uploading') {
                event.preventDefault();
                return;
            }
            if (videoRequired && !this.token) {
                event.preventDefault();
                this.fail('Selecione o arquivo de vídeo.');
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
            Object.assign(this, { status: 'idle', token: '', name: '', size: 0, duration: '', width: '', height: '', progress: 0, error: '' });
        },
    };
}
