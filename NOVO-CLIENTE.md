# Novo cliente a partir desta base

Este repositório é a **base**. Cada cliente recebe uma cópia só dele: o seu repositório, a sua base de dados e o seu design. As cópias não partilham código nem dados, por isso mudar um cliente nunca afeta outro.

```
cms-headless (base)  ──copia──▶  cms-padaria-central  (design da padaria)
                     ──copia──▶  cms-quinta-do-vale   (design da quinta)
```

## 1. Mostrar a base ao cliente

```bash
composer run demo      # apaga a base de dados local e carrega os dados de demonstração
php artisan serve
```

Abre http://localhost:8000 (o site de demonstração, montado com páginas) e http://localhost:8000/admin (o painel). Com Docker, usa `./docker/setup.sh --fresh` e a porta 8080.

No fim, o terminal mostra a palavra-passe dos dois utilizadores de demonstração. É aleatória e muda sempre que carregas a demonstração. Se preferires uma fixa (por exemplo, para uma demonstração online que o cliente vai abrir várias vezes), escreve-a em `CMS_DEMO_PASSWORD` no `.env` antes do `composer run demo`. Nunca uses `password` nem outra palavra-passe fácil numa demonstração online.

Um percurso que funciona bem:

1. No site, percorre as páginas pelo menu: Início, Serviços (com o submenu), Trabalhos, Sobre e Contactos. Em Contactos, envia uma mensagem pelo formulário.
2. Entra no painel como `admin@example.test`, com a palavra-passe do terminal. Em **Páginas**, abre o **Início**, muda o título do primeiro componente e mostra a pré-visualização ao vivo; publica e atualiza o site.
3. Ainda em **Páginas**, mostra o rascunho (**Recrutamento**), que não aparece no site, e a página agendada (**Formação**), que entra sozinha no submenu de Serviços na data marcada. Mostra o histórico de revisões.
4. Abre **Menus** e **Definições** (contactos, redes sociais, SEO), e a mensagem que chegou pelo formulário.
5. Em **Coleções**, cria um tipo de conteúdo novo ("Menu do dia", "Eventos"…) com os campos que o cliente pedir. Não é preciso programar nem mexer na base de dados.
6. Entra como `editor@example.test` (a palavra-passe é a mesma) para mostrar o que um funcionário do cliente pode e não pode fazer.
7. Se perguntarem pelos dados, abre a base de dados no DBeaver (ou o Adminer em http://localhost:8081, com Docker).

## 2. Criar o projeto do cliente

Usa um nome curto, por exemplo `cms-padaria-central`.

1. No GitHub, cria um repositório **privado e vazio** com esse nome (sem README).
2. Copia a base para lá, mantendo o histórico (assim depois recebes as melhorias da base):

```bash
git clone https://github.com/tiagoferreira07/cms-headless.git cms-padaria-central
cd cms-padaria-central
git remote rename origin base
git remote add origin https://github.com/tiagoferreira07/cms-padaria-central.git
git push -u origin main
```

> Alternativa mais simples: em **Settings → General** da base, marca **Template repository**, e cria cada cliente com **Use this template**. A desvantagem é que a cópia começa sem histórico, e trazer melhorias da base dá mais trabalho (passo 6).

## 3. Configurar e arrancar

Cada cliente tem a sua base de dados PostgreSQL e o seu utilizador, com o nome do projeto. Nada é partilhado com a base nem com outros clientes. No Mac, com o PostgreSQL do Homebrew a correr (`brew services start postgresql@17`):

```bash
composer install
cp .env.example .env
php artisan cms:novo-cliente "Padaria Central" --seed
php artisan storage:link
npm install && npm run build
php artisan serve
```

O `cms:novo-cliente` cria no PostgreSQL um utilizador e uma base de dados `padaria_central` só deste cliente, com uma palavra-passe aleatória, escreve-os no `.env` (guarda o anterior em `.env.backup`), gera uma `APP_KEY` própria, corre as migrações e, com `--seed`, os dados de demonstração (a palavra-passe dos utilizadores de demonstração aparece no terminal, ou é a de `CMS_DEMO_PASSWORD`). Se a base de dados ou o utilizador já existirem, não mexe em nada. No fim mostra os dados para ligar no DBeaver.

Muda também o nome da app no `.env`:

```dotenv
APP_NAME="Padaria Central"
```

Com Docker, usa `./docker/setup.sh`: escreve no `.env` uma palavra-passe aleatória para a base de dados do contentor. Dois clientes com Docker ao mesmo tempo no teu computador usam as mesmas portas (8080, 8081, 5433, 8025). Para um de cada vez, faz `docker compose down` no outro. Para os dois em simultâneo, muda as portas no `docker-compose.yml` de um deles.

## 4. Adaptar o conteúdo

- **No painel**, monta as páginas do cliente em **Páginas**, os menus em **Menus** e os contactos em **Definições**. Em **Coleções**, cria e muda os tipos de conteúdo do cliente. Apaga as páginas e coleções de demonstração que não servirem.
- **Nos dados de demonstração**, se quiseres que `./docker/setup.sh --fresh` já mostre o conteúdo do cliente, muda `database/seeders/DemoContentSeeder.php`: é lá que estão as páginas, os menus, as definições, as coleções e os registos de exemplo.

## 5. Fazer o design

Tens duas formas. Escolhe uma por cliente.

**A. No próprio CMS (mais simples).** O site são as páginas publicadas no painel, desenhadas com o layout `resources/views/site/default.blade.php` e uma view por componente em `resources/views/blocks/`, com Tailwind. Muda o layout e as views para o design do cliente e, se ele precisar de um componente novo, cria a classe em `app/Blocks/` e a sua view. Enquanto não houver página inicial publicada, `/` mostra só um aviso simples. Um só servidor para tudo. O passo a passo, da maqueta ao site (tokens de cor e letra, componente novo com a sua view e o seu teste, lista de verificação mobile-first), está em [`docs/GUIA-AGENTES.md`](docs/GUIA-AGENTES.md).

**B. Frontend separado (Next.js, Astro, Nuxt…).** O CMS serve só o painel e a API, e o site vive noutro projeto. Cria uma chave em **Chaves de API** e usa o SDK:

```js
import { createClient } from '@cms-headless/client';

const cms = createClient({ url: 'https://cms.padariacentral.pt', apiKey: process.env.CMS_API_KEY });
const inicio = await cms.page('/');
const menu = await cms.menu('topo');
const definicoes = await cms.settings();
const { data: trabalhos } = await cms.list('trabalhos', { sort: '-ano' });
```

Se o site for estático (Vercel, Netlify), cria um **Webhook** no painel para o reconstruir sempre que o conteúdo mudar.

## 6. Receber melhorias da base

Quando corriges ou melhoras algo na base, traz para cada cliente assim:

```bash
git fetch base
git merge base/main
```

Se o cliente foi criado com **Use this template**, junta `--allow-unrelated-histories` na primeira vez e conta com conflitos. Para mudanças pequenas, `git cherry-pick <commit>` também serve.

Para os merges darem poucos conflitos, mantém o código específico do cliente nos sítios do design (`resources/views`, `routes/web.php`, `DemoContentSeeder.php`) e faz as melhorias gerais na base primeiro.

## 7. Pôr em produção

Esta secção é uma lista de verificação para o servidor do cliente. Da primeira vez, segue os passos 7.1 a 7.6 por ordem. Depois, para cada atualização, segue o passo 7.7. Nos exemplos, o projeto está em `/var/www/padaria-central`, a base de dados e o utilizador PostgreSQL chamam-se `padaria_central` e o endereço é `https://padariacentral.pt`. Troca-os pelos do cliente.

### 7.1 O `.env` de produção

- [ ] Copia o `.env.example` para `.env` e muda estas linhas:

```dotenv
APP_NAME="Padaria Central"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://padariacentral.pt

LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
CMS_WEBHOOKS_ALLOW_PRIVATE=false

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=padaria_central
DB_USERNAME=padaria_central
DB_PASSWORD=uma-palavra-passe-longa-e-aleatória

MAIL_MAILER=smtp
MAIL_HOST=smtp.exemplo.pt
MAIL_PORT=587
MAIL_USERNAME=site@padariacentral.pt
MAIL_PASSWORD=a-palavra-passe-do-email
MAIL_FROM_ADDRESS="site@padariacentral.pt"
MAIL_FROM_NAME="Padaria Central"
```

- [ ] `APP_ENV=production`: os dados de demonstração nunca são criados, e o Laravel pede confirmação antes de comandos que apagam dados.
- [ ] `APP_DEBUG=false`: quando há um erro, o visitante vê uma página simples. Com `true`, veria o código, as variáveis e as palavras-passe do `.env`.
- [ ] `APP_URL` começa por `https://`: é o endereço usado nos links que o CMS gera.
- [ ] `LOG_LEVEL=warning`: o registo em `storage/logs` guarda só avisos e erros, e não enche o disco.
- [ ] `SESSION_SECURE_COOKIE=true`: o cookie da sessão do painel só viaja por HTTPS.
- [ ] `CMS_WEBHOOKS_ALLOW_PRIVATE=false`: os webhooks só chamam endereços públicos com `https://`.
- [ ] `MAIL_*`: o servidor de email que envia as mensagens do formulário de contacto e os links para redefinir a palavra-passe. Com o `MAIL_MAILER=log` do `.env.example`, os emails só ficam escritos em `storage/logs` e ninguém os recebe. No painel, em **Definições → Contactos**, o campo **Email** é o endereço que recebe as mensagens do site.
- [ ] No PostgreSQL, a base de dados e o utilizador são só deste cliente, com uma palavra-passe longa e aleatória.
- [ ] Depois do passo 7.3, que gera a `APP_KEY`, guarda uma cópia do `.env` num gestor de palavras-passe. Sem a `APP_KEY`, os segredos dos webhooks e os da verificação em dois passos guardados na base de dados deixam de se poder ler (para a verificação em dois passos, `php artisan cms:two-factor-off email` desliga-a a cada conta, que a volta a ligar em A minha conta).
- [ ] Só tu e o PHP podem ler o `.env`: `sudo chown "$USER":www-data .env && chmod 640 .env` (com `www-data`, o utilizador que corre o PHP).

### 7.2 Só HTTPS

- [ ] O domínio tem um certificado válido (por exemplo, do Let's Encrypt com o `certbot`, ou o do alojamento).
- [ ] Todos os pedidos por `http://` são redirecionados para `https://`. No nginx:

```nginx
server {
    listen 80;
    server_name padariacentral.pt www.padariacentral.pt;
    return 301 https://padariacentral.pt$request_uri;
}
```

- [ ] Por HTTPS, o CMS envia o cabeçalho `Strict-Transport-Security` com `includeSubDomains`. Durante um ano, o navegador passa a usar só HTTPS neste domínio **e em todos os subdomínios**. Antes de pôr o site no ar, confirma que os outros subdomínios do cliente (por exemplo, o webmail) também têm HTTPS.
- [ ] Se houver um proxy à frente do Laravel (Cloudflare, um balanceador, um nginx noutro contentor), põe no `.env` `TRUSTED_PROXIES=` com os endereços do proxy separados por vírgulas (por exemplo, `TRUSTED_PROXIES=10.0.0.1`), ou `*` se o servidor só aceitar ligações vindas do proxy. Sem isto, o Laravel não sabe que o pedido veio por HTTPS e vê o IP do proxy em vez do de cada visitante: os limites de tentativas de entrada e do formulário de contacto passam a contar todos os visitantes juntos. Sem proxy, deixa a linha comentada.

### 7.3 Instalar e otimizar

- [ ] Na pasta do projeto, da primeira vez:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan cms:admin tu@exemplo.pt --name="O teu nome"
php artisan storage:link
npm ci && npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- [ ] O `cms:admin` pergunta a palavra-passe e cria o site (com o nome de `CMS_SITE_NAME`, ou de `APP_NAME`) e o teu utilizador. Os dados de demonstração **não** são criados em produção.
- [ ] Os acessos do cliente crias tu no painel: em **Utilizadores** crias a conta, em **Membros** dás-lhe o papel (normalmente `editor`).
- [ ] As pastas `storage` e `bootstrap/cache` podem ser escritas pelo utilizador que corre o PHP (normalmente `www-data`).
- [ ] Depois do `config:cache`, o Laravel já não lê o `.env`. Sempre que mudares o `.env`, corre outra vez `php artisan config:cache`.
- [ ] Se não quiseres o Node no servidor, corre o `npm run build` no teu computador e envia a pasta `public/build`.
- [ ] O `robots.txt` e o `sitemap.xml` são feitos pelo CMS (não há ficheiros em `public/`). Se a configuração do nginx tiver a linha `location = /robots.txt { access_log off; log_not_found off; }`, como no exemplo do Laravel, junta-lhe `try_files $uri /index.php?$query_string;`, senão o `robots.txt` dá 404.
- [ ] Abre `https://padariacentral.pt/robots.txt`: tem de terminar com `Sitemap: https://padariacentral.pt/sitemap.xml`. Se mostrar só `Disallow: /`, o `APP_ENV` não é `production` e o Google não vai indexar o site.

### 7.4 Worker da fila e agendador sempre a correr

Os webhooks e os emails (mensagens do formulário de contacto, links para redefinir a palavra-passe) são enviados por um worker da fila, e a publicação agendada, a limpeza do caixote dos ficheiros (`cms:media-purge`, todos os dias), a das tentativas de entrada falhadas com mais de 90 dias (`cms:activity-purge`, todos os dias) e a cópia de segurança da base de dados (`cms:backup`, às 03:00; precisa do `pg_dump` da versão 17 no servidor, ver o README) precisam do agendador. Sem eles, nada disto acontece, e não aparece nenhum erro no painel.

- [ ] O worker corre com o `supervisor`, que o volta a arrancar se parar. Cria `/etc/supervisor/conf.d/padaria-central-worker.conf`:

```ini
[program:padaria-central-worker]
command=php /var/www/padaria-central/artisan queue:work --sleep=3 --max-time=3600
directory=/var/www/padaria-central
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/www/padaria-central/storage/logs/worker.log
```

- [ ] Ativa-o:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status padaria-central-worker
```

- [ ] O agendador corre pelo `cron` do utilizador `www-data`, uma vez por minuto (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/padaria-central && php artisan schedule:run >> /dev/null 2>&1
```

- [ ] Para confirmar: no painel, em **Webhooks**, envia uma entrega de teste e vê se aparece nas entregas com o código de resposta.

### 7.5 Cópias de segurança

Uma cópia só serve se puderes repô-la. Guarda as cópias também fora do servidor: se o servidor se perder, as cópias que estão nele perdem-se com ele.

- [ ] A cópia da base de dados é feita pelo próprio CMS: o agendador do passo 7.4 corre o `php artisan cms:backup` todos os dias às 03:00. A cópia fica em `storage/app/private/backups`, e as que têm mais de 14 dias (`CMS_BACKUP_KEEP_DAYS`) são apagadas. O `pg_dump` do servidor tem de ser da versão 17, como o PostgreSQL (`pg_dump --version`); se estiver noutro sítio, indica-o em `CMS_PG_DUMP`. Corre `php artisan cms:backup` uma vez à mão para confirmar.
- [ ] As cópias dos ficheiros correm no `crontab` de um utilizador que consegue ler `storage/app/public` (pode ser o `www-data`). A pasta `/var/backups/padaria-central` existe e pertence a esse utilizador.

- [ ] Todos os dias, uma cópia dos ficheiros carregados no painel (`storage/app/public`), também guardada durante 14 dias:

```cron
45 3 * * * tar -czf /var/backups/padaria-central/ficheiros-$(date +\%F).tar.gz -C /var/www/padaria-central/storage/app public && find /var/backups/padaria-central -name 'ficheiros-*.tar.gz' -mtime +14 -delete
```

- [ ] As pastas `storage/app/private/backups` e `/var/backups/padaria-central` são copiadas para outro sítio (outro servidor, ou um armazenamento como o S3 ou o Backblaze, por exemplo com o `rclone`).
- [ ] Se os ficheiros estiverem no S3 (`CMS_MEDIA_DISK=s3`), liga o versionamento no bucket em vez da cópia dos ficheiros.
- [ ] Testa a reposição da primeira vez e depois de três em três meses, numa base de dados à parte, sem tocar na verdadeira:

```bash
sudo -u postgres createdb -O padaria_central padaria_central_teste
pg_restore -h 127.0.0.1 -U padaria_central --no-owner -d padaria_central_teste storage/app/private/backups/padaria-central-2026-12-13-030000.dump
psql -h 127.0.0.1 -U padaria_central -d padaria_central_teste -c "select count(*) from pages;"
sudo -u postgres dropdb padaria_central_teste
tar -tzf /var/backups/padaria-central/ficheiros-2026-12-13.tar.gz | head
```

Se o número de páginas fizer sentido e a lista de ficheiros aparecer, as cópias estão boas.

Para repor a sério: corre `php artisan down` e `sudo supervisorctl stop padaria-central-worker`. Depois, `pg_restore -h 127.0.0.1 -U padaria_central --clean --if-exists --no-owner -d padaria_central` com a cópia escolhida, e `tar -xzf` da cópia dos ficheiros dentro de `storage/app`. Por fim, `sudo supervisorctl start padaria-central-worker` e `php artisan up`.

### 7.6 Antes de entregar ao cliente

- [ ] Abre `https://padariacentral.pt/admin` e entra. Abre um endereço que não existe e confirma que aparece uma página de erro simples, sem código.
- [ ] Abre `http://padariacentral.pt` e confirma que muda sozinho para `https://`.
- [ ] Confirma que o worker está a correr (`sudo supervisorctl status`) e que a primeira cópia de segurança foi feita.
- [ ] O layout do site não carrega scripts de terceiros em que não confies (estatísticas, chat, widgets). O editor de páginas abre o site dentro do painel, com a tua sessão, por isso um script do site corre com os teus acessos.

### 7.7 Atualizar

- [ ] Faz primeiro uma cópia da base de dados: `php artisan cms:backup`.
- [ ] Depois, na pasta do projeto:

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
npm ci && npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan up
```

- [ ] O `queue:restart` pede ao worker para acabar o trabalho que tem em mãos e parar. O `supervisor` arranca-o logo a seguir, já com o código novo. Sem este passo, o worker continua com o código antigo.

### 7.8 Com Docker, em vez dos passos 7.3 e 7.4

Se o servidor do cliente tiver Docker, a imagem de produção (`docker/production/Dockerfile`) já traz o código, os pacotes PHP sem os de desenvolvimento, o painel compilado e o `pg_dump` 17 para as cópias de segurança. O `docker-compose.production.yml` arranca o site, o worker da fila, o agendador e o PostgreSQL 17.

- [ ] No servidor, com o projeto do cliente e o `.env` do passo 7.1, mais `CMS_IMAGE=padaria-central` (o nome da imagem deste cliente). O `DB_HOST` do `.env` é ignorado: o compose liga o site ao contentor `db`. Os registos de erros saem em `docker compose -f docker-compose.production.yml logs`, seja qual for o `LOG_CHANNEL` do `.env`.

```bash
docker compose -f docker-compose.production.yml up -d --build
docker compose -f docker-compose.production.yml exec app php artisan cms:admin tu@exemplo.pt
```

- [ ] Em cada arranque, o contentor do site cria a ligação `storage`, corre as migrações e faz as caches da configuração, das rotas e das vistas. Depois de mudar o `.env`, basta `docker compose -f docker-compose.production.yml up -d`.
- [ ] O site responde em `127.0.0.1:8080`, só dentro do servidor. Põe à frente um proxy com HTTPS no mesmo servidor (Caddy ou Nginx), como no passo 7.2, e define `TRUSTED_PROXIES` no `.env`. Só se o proxy estiver noutra máquina, abre a porta com `CMS_PORT=8080` no `.env` e fecha-a na firewall do fornecedor a quem não for o proxy (o Docker passa à frente do `ufw`).
- [ ] Os ficheiros enviados no painel e as cópias de segurança ficam no volume `storage`, e a base de dados no volume `pgdata`. Não apagues os volumes (`docker compose down -v` apaga-os).
- [ ] Para atualizar: `git pull` e `docker compose -f docker-compose.production.yml up -d --build`. O worker e o agendador só arrancam depois de o site ter corrido as migrações.
- [ ] Cópias de segurança: o agendador corre o `cms:backup` às 03:00, como no passo 7.5, mas as cópias e os ficheiros ficam no volume `storage`, no mesmo servidor. Todos os dias, tira-os do volume para uma pasta do servidor e manda essa pasta para fora (por exemplo com o `rclone`). A linha vai no `crontab` de um utilizador que pode usar o Docker (o `root` ou alguém do grupo `docker`), e a pasta tem de existir (`sudo mkdir -p /var/backups/padaria-central`):

```cron
45 3 * * * cd /srv/padaria-central && docker compose -f docker-compose.production.yml exec -T app tar -czf - -C /var/www/html/storage/app private/backups public > /var/backups/padaria-central/copia-$(date +\%F).tar.gz && find /var/backups/padaria-central -name 'copia-*.tar.gz' -mtime +14 -delete
```

- [ ] Para repor uma cópia da base de dados (apaga o que lá estiver; experimenta primeiro numa base de dados à parte, como no passo 7.5), tira primeiro o `.dump` da cópia do dia (`tar -xzf /var/backups/padaria-central/copia-2026-12-13.tar.gz private/backups/padaria-central-2026-12-13-030000.dump`). Repõe-a com o código da mesma altura, ou corre `php artisan migrate` a seguir:

```bash
docker compose -f docker-compose.production.yml exec app php artisan down
docker compose -f docker-compose.production.yml stop queue scheduler
docker compose -f docker-compose.production.yml exec -T app sh -c 'PGPASSWORD="$DB_PASSWORD" pg_restore -h db -U "$DB_USERNAME" -d "$DB_DATABASE" --clean --if-exists --no-owner' < private/backups/padaria-central-2026-12-13-030000.dump
docker compose -f docker-compose.production.yml start queue scheduler
docker compose -f docker-compose.production.yml exec app php artisan up
```
