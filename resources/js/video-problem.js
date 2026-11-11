import { formatBytes } from './chunk-upload';

/**
 * Modal "problema com o vídeo" (partials/video-problem.blade.php): mostra por que o vídeo
 * não serve ou pode não tocar e pergunta o que fazer. ask() devolve uma Promise com a escolha:
 * { action: 'file', file } | { action: 'retry' } | { action: 'accept' } | { action: 'skip' }.
 */
export const videoProblemStore = {
    open: false,
    tone: 'error', // error (precisa resolver) | warning (dá para usar assim mesmo)
    title: '',
    subject: '',
    message: '',
    items: [],
    convert: false,
    accept: '',
    actions: [],
    resolve: null,

    ask(options) {
        this.resolve?.({ action: 'skip' }); // um modal por vez
        Object.assign(this, { tone: 'error', subject: '', message: '', items: [], convert: false, accept: '', ...options, open: true });
        document.documentElement.classList.add('overflow-hidden');
        return new Promise((resolve) => (this.resolve = resolve));
    },

    choose(action, file = null) {
        const resolve = this.resolve;
        this.resolve = null;
        this.open = false;
        document.documentElement.classList.remove('overflow-hidden');
        resolve?.(file ? { action, file } : { action });
    },

    pick(event) {
        const file = event.target.files[0];
        event.target.value = '';
        if (file) this.choose('file', file);
    },
};

/** Aceita do seletor de arquivo do modal: as extensões configuradas + video/*. */
export function acceptList(extensions) {
    return [...extensions.map((e) => `.${e}`), 'video/*'].join(',');
}

function subject(file, context) {
    return [context, file?.name, file ? formatBytes(file.size) : null].filter(Boolean).join(' · ');
}

/** O navegador de quem envia não conseguiu tocar o arquivo (antes de enviar). */
export function precheckProblem(file, problem, { accept, context = '' }) {
    return {
        tone: 'warning',
        title: 'Este navegador não conseguiu tocar o vídeo',
        subject: subject(file, context),
        message:
            problem === 'no-picture'
                ? 'O navegador abriu o arquivo, mas só com o som, sem a imagem. Isso costuma acontecer com vídeos em HEVC (H.265), o formato padrão do iPhone, que não tocam em todos os aparelhos.'
                : 'O navegador não conseguiu abrir este arquivo. Ele pode estar incompleto, corrompido ou num formato que não toca na internet. Se enviar mesmo assim, o servidor confere o arquivo no fim do envio.',
        convert: true,
        accept,
        actions: [
            { id: 'file', label: 'Escolher outro arquivo', primary: true },
            { id: 'accept', label: 'Enviar mesmo assim' },
        ],
    };
}

/** O servidor recebeu o arquivo inteiro, mas ele pode não tocar em todo lugar. */
export function warningProblem(file, result, { accept, context = '' }) {
    return {
        tone: 'warning',
        title: 'Este vídeo pode não tocar em todos os aparelhos',
        subject: subject(file, context),
        message: 'O envio terminou e o arquivo chegou inteiro, mas:',
        items: result.warnings,
        convert: Boolean(result.convert),
        accept,
        actions: [
            { id: 'file', label: 'Enviar outro arquivo', primary: true },
            { id: 'accept', label: 'Usar este mesmo assim' },
        ],
    };
}

/** O envio falhou (problem vem de describeUploadError). */
export function uploadProblem(file, problem, { accept, context = '', skipLabel = 'Fechar' }) {
    const base = { tone: 'error', subject: subject(file, context), message: problem.message, accept };

    if (problem.kind === 'file') {
        return {
            ...base,
            title: 'Este arquivo de vídeo tem um problema',
            convert: Boolean(problem.convert),
            actions: [
                { id: 'file', label: 'Escolher outro arquivo', primary: true },
                { id: 'skip', label: skipLabel },
            ],
        };
    }
    if (problem.kind === 'session') {
        return { ...base, title: 'Sua sessão expirou', actions: [{ id: 'skip', label: 'Entendi', primary: true }] };
    }

    return {
        ...base,
        title: 'O envio do vídeo não terminou',
        actions: [
            { id: 'retry', label: problem.resumable ? 'Continuar o envio' : 'Enviar de novo', primary: true },
            { id: 'file', label: 'Escolher outro arquivo' },
            { id: 'skip', label: skipLabel },
        ],
    };
}
