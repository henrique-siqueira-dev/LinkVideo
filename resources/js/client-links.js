import axios from 'axios';

/** Copia texto para a área de transferência (com alternativa para navegadores antigos). */
export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        document.execCommand('copy');
        field.remove();
    }
}

/** Janela "Gerar link do cliente" (lista de vídeos e página de links). */
export function clientLinkModal(reloadOnClose = false) {
    return {
        open: false,
        loading: null,
        url: '',
        title: '',
        listUrl: '',
        copied: false,

        async generate(endpoint, title, key) {
            if (this.loading) return;
            this.loading = key;

            try {
                const { data } = await axios.post(endpoint, {}, { headers: { Accept: 'application/json' } });
                Object.assign(this, { url: data.url, listUrl: data.list_url, title, copied: false, open: true });
            } catch (error) {
                alert(
                    error.response?.status === 419
                        ? 'Sua sessão expirou. Recarregue a página e tente de novo.'
                        : 'Não foi possível gerar o link. Tente novamente.',
                );
            } finally {
                this.loading = null;
            }
        },

        async copy() {
            await copyText(this.url);
            this.copied = true;
            setTimeout(() => (this.copied = false), 2000);
        },

        get whatsappUrl() {
            return 'https://wa.me/?text=' + encodeURIComponent(`Olá! Segue o link para assistir "${this.title}":\n${this.url}`);
        },

        close() {
            this.open = false;
            if (reloadOnClose) window.location.reload();
        },
    };
}

/** Botão "Copiar" das linhas da página de links. */
export function copyButton(text) {
    return {
        copied: false,
        async copy() {
            await copyText(text);
            this.copied = true;
            setTimeout(() => (this.copied = false), 2000);
        },
    };
}
