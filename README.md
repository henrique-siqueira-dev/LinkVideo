# linkVideo — Repositório de vídeos (Laravel 12)

Dashboard onde usuários **master** cadastram vídeos (título, capa, descrição, tipo e classificação indicativa) e qualquer usuário logado assiste num player em modal.

| Tela | O que faz |
|---|---|
| **Biblioteca** (`/dashboard`) | Grade de capas com selo de classificação, busca por título, filtros por tipo e classificação. Botão **▶ Assistir** abre o player em modal |
| **Gerenciar vídeos** (`/videos`, só master) | Lista com assistir, editar e excluir (excluir apaga também o arquivo e a capa) |
| **Novo / editar vídeo** | Formulário com pré-visualização da capa e upload do vídeo com barra de progresso (arrastar e soltar) |

### Regras principais

- **Papéis**: `master` (gerencia vídeos) e `user` (só assiste). Os dois masters vêm do seeder / SQL de instalação (`config/linkvideo.php`).
- **Upload em partes**: o navegador envia o vídeo em pedaços de 8 MB (`VIDEO_CHUNK_MB`), que o servidor junta em `storage/app/private/uploads-tmp`. Assim o vídeo não fica limitado ao `upload_max_filesize` da hospedagem. Se o PHP aceitar menos que 8 MB, a parte diminui sozinha. Limite do vídeo: `VIDEO_MAX_MB` (4 GB).
- **Vídeos protegidos**: vídeos e capas ficam em `storage/app/private` (fora da internet) e são entregues por rota com login. O player consegue avançar/voltar (respostas `206 Partial Content`).
- O conteúdo é conferido pelo tipo real do arquivo (não só pela extensão). Formato recomendado: **MP4 (H.264)**. `.mov` do iPhone em HEVC pode não tocar no Chrome.
- **Classificação indicativa** brasileira: Livre, 10, 12, 14, 16, 18 (`app/Enums/AgeRating.php`). **Tipos** em `app/Enums/Genre.php`.

## Como rodar (Docker no macOS)

Mantenha o projeto em `~/Projetos/linkvideo`: o Docker Desktop não compartilha `/Applications` por padrão.

| Serviço | Endereço |
|---|---|
| Sistema | http://localhost:8010 (também abre no celular no mesmo Wi-Fi: `http://<IP do Mac>:8010`) |
| phpMyAdmin | http://localhost:8082 (entra direto como root) |
| Banco (MariaDB 10.11) | `127.0.0.1:3318`, banco `linkvideo`, usuário `linkvideo`, senha `linkvideo_local` |

Primeira vez:

1. Crie o `.env` e preencha `MASTER_PASSWORD` (senha inicial dos dois masters):
   ```bash
   cp .env.example .env
   ```
2. Suba os containers (o primeiro build compila extensões do PHP e leva alguns minutos):
   ```bash
   docker compose up -d --build --wait
   ```
3. Instale as dependências, gere a chave, crie as tabelas e os masters, e compile o CSS/JS:
   ```bash
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --seed
   docker compose run --rm node
   ```

Entre com um dos e-mails de `config/linkvideo.php` e a senha do `MASTER_PASSWORD`.

No dia a dia:

- `docker compose up -d` liga e `docker compose down` desliga.
- Comandos do Laravel: `docker compose exec app php artisan ...` (ex.: `migrate` depois de criar uma migration).
- Alterou CSS/JS: `docker compose run --rm node` (ou `docker compose run --rm node npx vite build --watch` para recompilar a cada alteração).
- Recriar o banco do zero: `docker compose exec app php artisan migrate:fresh --seed`.
- `docker compose down -v` apaga também o banco e o `vendor` (volumes do Docker). Os vídeos ficam em `storage/app/private` e não são apagados.

> Os scripts de `scripts/` (pacote de deploy e SQL de instalação) ainda usam o PHP e o MySQL do XAMPP.

## Publicar no Coolify (VPS)

Imagem de produção em `docker/prod/` e serviços em `compose.coolify.yaml` (Build Pack "Docker Compose"). O sistema fica na raiz do domínio, com HTTPS do Coolify, banco MariaDB e os vídeos num volume. Passo a passo em [docs/deploy-coolify.md](docs/deploy-coolify.md).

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

1. **Banco** (só na primeira instalação): crie o banco e o usuário no painel; no phpMyAdmin importe `linkvideo-instalacao.sql` (já traz os dois masters).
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
- Streaming e capas com login: `app/Http/Controllers/MediaController.php`.

## Testes

```bash
docker compose exec app php artisan test
```

Usam SQLite em memória e disco falso; não tocam no banco `linkvideo` nem nos vídeos.
