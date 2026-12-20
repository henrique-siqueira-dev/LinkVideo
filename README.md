# linkVideo — Repositório de vídeos (Laravel 12)

Dashboard onde usuários **master** cadastram vídeos (título, capa, descrição, tipo e classificação indicativa) e qualquer usuário logado assiste num player em modal.

| Tela | O que faz |
|---|---|
| **Biblioteca** (`/dashboard`) | Grade de capas com selo de classificação, busca por título, filtros por tipo e classificação. Botão **▶ Assistir** abre o player em modal |
| **Gerenciar vídeos** (`/videos`, só master) | Lista com assistir, editar e excluir (excluir apaga também o arquivo e a capa) |
| **Novo / editar vídeo** | Formulário com pré-visualização da capa e upload do vídeo com barra de progresso (arrastar e soltar) |

### Regras principais

- **Papéis**: `master` (gerencia vídeos) e `user` (só assiste). Os masters e o administrador vêm do seeder / SQL de instalação (`config/linkvideo.php`).
- **Upload em partes**: o navegador envia o vídeo em pedaços de 8 MB (`VIDEO_CHUNK_MB`), que o servidor junta em `storage/app/private/uploads-tmp`. Assim o vídeo não fica limitado ao `upload_max_filesize` da hospedagem. Se o PHP aceitar menos que 8 MB, a parte diminui sozinha. Limite do vídeo: `VIDEO_MAX_MB` (4 GB).
- **Vídeos protegidos**: vídeos e capas ficam em `storage/app/private` (fora da internet) e são entregues por rota com login. O player consegue avançar/voltar (respostas `206 Partial Content`).
- O conteúdo é conferido pelo tipo real do arquivo (não só pela extensão). Formato recomendado: **MP4 (H.264)**. `.mov` do iPhone em HEVC pode não tocar no Chrome.
- **Classificação indicativa** brasileira: Livre, 10, 12, 14, 16, 18 (`app/Enums/AgeRating.php`). **Tipos** em `app/Enums/Genre.php`.

## Como rodar (Docker no macOS)

```bash
make build
```

Cria o `.env` (com `APP_KEY`, `MASTER_PASSWORD` e `ADMIN_PASSWORD` aleatórias), sobe os containers, instala as dependências, cria as tabelas e os masters e compila o CSS/JS. Entre com um dos e-mails de `config/linkvideo.php` e a `MASTER_PASSWORD` gravada no `.env`, ou com `admin@linkvideo.com` e a `ADMIN_PASSWORD`.

| Serviço | Endereço |
|---|---|
| Sistema | http://localhost:8047 (também abre no celular no mesmo Wi-Fi: `http://<IP do Mac>:8047`) |
| phpMyAdmin | http://localhost:8082 (entra direto como root) |
| Banco (MariaDB 10.11) | `127.0.0.1:3318`, banco `linkvideo` |

| Comando | O que faz |
|---|---|
| `make up` / `make upd` / `make down` | liga no terminal / liga em segundo plano / desliga |
| `make test` | testes do PHP |
| `npm run e2e` | testes no navegador, com uma Noxem simulada (antes, `npm ci`) |
| `make db-seed` / `make db-reset` / `make db-check` | cria os masters / recria o banco / confere o banco |
| `docker compose run --rm node` | recompila o CSS/JS |

> Os scripts de `scripts/` (pacote de deploy e SQL de instalação) ainda usam o PHP e o MySQL do XAMPP.

## Vídeos na Noxem Cloud

Com `VIDEO_STORAGE=noxem` os vídeos novos vão do navegador direto para a Noxem Cloud e tocam pela CDN dela. Com `VIDEO_STORAGE=local` ficam no disco do servidor. Cada vídeo continua onde foi gravado, mesmo trocando a opção.

| Variável | Valor |
|---|---|
| `VIDEO_STORAGE` | `noxem` ou `local` |
| `NOXEM_API_KEY` | chave `sk_live_...` com `streaming.read`, `streaming.write` e `streaming.delete` |
| `NOXEM_API_URL` | `https://api.noxem.cloud/api` |
| `NOXEM_TIMEOUT` | segundos de espera por resposta da API (padrão 20) |

- A chave fica só no servidor; o navegador recebe apenas endereços temporários.
- Depois do envio a Noxem prepara o vídeo. Até ficar pronto, o link fixo mostra "Este filme está sendo preparado".
- **Importar da Noxem** (em Gerenciar vídeos) cadastra os vídeos prontos que estão lá e faltam aqui. Fora de produção, excluir um vídeo importado não apaga o arquivo na Noxem.
- No envio para a Noxem o servidor não vê o arquivo: a conferência é a do navegador, antes do envio, e a do preparo na Noxem.

Para levar os vídeos que já estão no servidor:

```bash
php artisan linkvideo:noxem-migrar
php artisan linkvideo:noxem-migrar --remover-locais
```

O primeiro comando envia; o segundo, rodado quando os vídeos já aparecem como "Noxem Cloud" na lista, apaga as cópias locais.

## Publicar no Coolify (VPS)

Imagem de produção em `docker/prod/` e serviços em `compose.coolify.yaml` (Build Pack "Docker Compose"). O sistema fica na raiz do domínio, com HTTPS do Coolify, banco MySQL 8.4 e os vídeos num volume. Os volumes `linkvideo-mysql` e `linkvideo-storage` guardam os dados de produção: não renomeie nem apague.

| Variável | Origem |
|---|---|
| `APP_KEY`, `MASTER_PASSWORD`, `NOXEM_API_KEY` | obrigatórias, preenchidas no painel |
| `ADMIN_PASSWORD` | senha de `admin@linkvideo.com`; vazia, o administrador não é criado |
| `SERVICE_FQDN_APP`, `SERVICE_USER_MYSQL`, `SERVICE_PASSWORD_MYSQL`, `SERVICE_PASSWORD_MYSQLROOT` | geradas pelo Coolify |
| `VIDEO_STORAGE`, `NOXEM_API_URL`, `DB_DATABASE`, `LOG_LEVEL`, `VIDEO_MAX_MB`, `VIDEO_BATCH_MAX_MB`, `COVER_MAX_KB`, `VIDEO_CHUNK_MB` | opcionais, já têm padrão |

## Publicar online (hospedagem com FTP)

O sistema abre em `https://www.agenciajohncode.com.br/sistemas/linkvideo`. O projeto fica **fora** do `www`; só a parte pública fica acessível. Nesta hospedagem o nginx entrega direto qualquer arquivo que esteja dentro do `www`, então **nunca envie a pasta do projeto inteira para lá**.

```
/home/a/agenciajohncode/
├── linkvideo/                  <- deploy/dist/ENVIAR-POR-FTP/linkvideo   (sistema + .env + vídeos)
└── www/sistemas/linkvideo/     <- deploy/dist/ENVIAR-POR-FTP/www/sistemas/linkvideo  (só 5 itens)
```

Gere o pacote (MySQL do XAMPP ligado):

```bash
bash scripts/gerar-pacote-deploy.sh
```

Ele cria em `deploy/dist/`: a pasta `ENVIAR-POR-FTP/` (espelho do servidor, já com `.env` e `APP_KEY` nova), os mesmos arquivos em dois zips (sem `.env`) e `linkvideo-instalacao.sql`.

1. **Banco** (só na primeira instalação): crie o banco e o usuário no painel; no phpMyAdmin importe `linkvideo-instalacao.sql` (já traz os masters).
2. **`.env`**: preencha `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` em `ENVIAR-POR-FTP/linkvideo/.env` (no Finder, `Cmd+Shift+.` mostra arquivos ocultos).
3. **FTP** (com "mostrar arquivos ocultos" ligado): arraste `ENVIAR-POR-FTP/linkvideo` para `/home/a/agenciajohncode/` e o **conteúdo** de `ENVIAR-POR-FTP/www/sistemas/linkvideo/` para `www/sistemas/linkvideo/`.
4. **Permissões (775)**: `linkvideo/storage/` (com subpastas) e `linkvideo/bootstrap/cache/`.
5. **PHP 8.2+** com `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` e `tokenizer`.
6. **Confira**: o endereço abre o login; `.../sistemas/linkvideo/composer.json` dá **404**; cadastre um vídeo pequeno e assista.

**Espaço em disco**: os vídeos ficam em `/home/a/agenciajohncode/linkvideo/storage/app/private/videos` e contam na cota da hospedagem.
**Erro 413 no envio do vídeo**: o servidor recusa partes de 8 MB; coloque `VIDEO_CHUNK_MB=2` no `.env`.

Nunca envie `database/sql/`, `deploy/` ou o `.env` para dentro do `www`.

## Front-end

Blade + Tailwind CSS 4 + Alpine.js, compilados com Vite (`public/build`). Se alterar CSS/JS: `docker compose run --rm node`.

- Player em modal: `resources/views/partials/player-modal.blade.php` (store Alpine `player` em `resources/js/app.js`).
- Upload em partes: `resources/js/video-uploader.js` + `app/Support/ChunkedUpload.php`.
- Upload para a Noxem: `resources/js/noxem-upload.js` + `app/Support/Noxem/`.
- Streaming e capas com login: `app/Http/Controllers/MediaController.php`.

## Testes

```bash
make test
```

Usam SQLite em memória e disco falso; não tocam no banco `linkvideo` nem nos vídeos.
