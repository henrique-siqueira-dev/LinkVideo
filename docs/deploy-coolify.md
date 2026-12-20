# Deploy no Coolify

O Coolify monta a imagem a partir do GitHub e cuida do domínio e do HTTPS.
Arquivos usados: `compose.coolify.yaml` e `docker/prod/Dockerfile`.
O ambiente local (`compose.yaml`) e o pacote por FTP (`scripts/gerar-pacote-deploy.sh`) continuam iguais.

## 1. Criar o recurso

1. No Coolify: **+ New Resource → Private Repository (with GitHub App)** e escolha `Agenciajohncode/linkvideo`, branch `main`.
2. **Build Pack:** `Docker Compose`.
3. **Docker Compose Location:** `/compose.coolify.yaml`.

## 2. Domínio

Em **Domains**, no serviço **app**: `https://linkvideo.seudominio.com.br:80`
(o `:80` diz ao Coolify a porta interna do container; o acesso público fica em https).
Aponte o DNS do domínio (registro A) para o IP da VPS antes do primeiro deploy, para o certificado sair.

O sistema fica na **raiz** do domínio (não em `/sistemas/linkvideo`, como na hospedagem antiga).

## 3. Variáveis de ambiente

Em **Environment Variables** o Coolify lista as variáveis do compose. Preencha:

| Variável | Valor |
|---|---|
| `APP_KEY` | gere uma vez (comando abaixo) e **guarde**; trocar depois derruba as sessões |
| `APP_URL` | `https://linkvideo.seudominio.com.br` (sem barra no final; o mesmo domínio de Domains) |
| `MASTER_PASSWORD` | senha inicial dos dois masters de `config/linkvideo.php` (só é usada na primeira subida) |
| `DB_PASSWORD` | senha longa para o banco |
| `DB_ROOT_PASSWORD` | outra senha longa, para o root do MariaDB |

Opcionais (os padrões servem): `APP_NAME` (`linkVideo`), `DB_DATABASE`/`DB_USERNAME` (`linkvideo`), `LOG_LEVEL` (`warning`),
`VIDEO_MAX_MB` (`4096`), `VIDEO_BATCH_MAX_MB` (`4096`), `COVER_MAX_KB` (`5120`), `VIDEO_CHUNK_MB` (`8`).

Para gerar a `APP_KEY` em qualquer máquina com Docker:

```bash
docker run --rm php:8.2-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

Marque `APP_KEY`, `MASTER_PASSWORD`, `DB_PASSWORD` e `DB_ROOT_PASSWORD` como secretas (cadeado), se a sua versão do Coolify oferecer.

## 4. Deploy

Clique em **Deploy**. Na primeira subida o container `app`:
1. espera o MariaDB ficar pronto;
2. cria as tabelas (`migrate`);
3. cria os dois masters com `MASTER_PASSWORD` (só os que ainda não existem; senha trocada depois não é sobrescrita);
4. gera os caches e sobe o site (Apache). O healthcheck usa `/up`.

Trocar `MASTER_PASSWORD` depois **não** muda a senha de quem já existe: use **Minha conta** no sistema.

## 5. Conferir depois do deploy

- O domínio abre a tela de login e `.../composer.json` dá **404**.
- Cadastre um vídeo pequeno, copie o link fixo e abra no **Safari de um iPhone**, no Wi-Fi e no 4G.
- Se o envio de vídeos grandes cair em internet lenta, coloque `VIDEO_CHUNK_MB=4` e faça **Redeploy**.

## Terminal (aba Terminal do serviço `app` no Coolify)

```bash
php artisan linkvideo:verificar-videos   # confere os vídeos cadastrados (quais não tocam e por quê)
php artisan migrate:status
```

## Dados e backup

- Banco: volume `dbdata` (MariaDB). Vídeos, capas, envios em andamento e logs: volume `storage`
  (`storage/app/private/videos` e `storage/app/private/covers`).
- Os vídeos ocupam o disco da VPS: acompanhe o espaço livre.
- Configure o backup do volume `dbdata` (ou um dump agendado) no Coolify. O volume `storage` guarda os vídeos e as capas.

## Trazer os filmes da hospedagem antiga (opcional)

Os links fixos são `https://<domínio>/filme/<slug>`. Com o domínio novo, os links já enviados pelo endereço antigo
(`.../sistemas/linkvideo/filme/...`) só continuam funcionando se a hospedagem antiga redirecionar para o domínio novo.

Para levar filmes, visualizações e usuários, no terminal da VPS (o Coolify mostra o nome de cada container):

```bash
# 1) Banco: exporte o banco da hospedagem antiga pelo phpMyAdmin (linkvideo.sql) e importe.
docker exec -i <container-db> sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" linkvideo' < linkvideo.sql

# 2) Vídeos e capas: baixe por FTP linkvideo/storage/app/private/{videos,covers} e copie para o volume.
docker cp videos/. <container-app>:/var/www/html/storage/app/private/videos/
docker cp covers/. <container-app>:/var/www/html/storage/app/private/covers/
docker exec <container-app> chown -R www-data:www-data storage

# 3) Confira.
docker exec <container-app> php artisan linkvideo:verificar-videos
```

Importe o banco **antes** de cadastrar qualquer vídeo no Coolify, para não misturar os dados.
