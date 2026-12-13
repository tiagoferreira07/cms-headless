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

Abre http://localhost:8000 (o site de demonstração) e http://localhost:8000/admin (o painel). Com Docker, usa `./docker/setup.sh --fresh` e a porta 8080.

No fim, o terminal mostra a palavra-passe dos dois utilizadores de demonstração. É aleatória e muda sempre que carregas a demonstração. Se preferires uma fixa (por exemplo, para uma demonstração online que o cliente vai abrir várias vezes), escreve-a em `CMS_DEMO_PASSWORD` no `.env` antes do `composer run demo`. Nunca uses `password` nem outra palavra-passe fácil numa demonstração online.

Um percurso que funciona bem:

1. No site, mostra as secções: página inicial, projetos, equipa, artigos e contactos.
2. Entra no painel como `admin@example.test`, com a palavra-passe do terminal, e muda o título da **Página inicial**, grava e atualiza o site.
3. Abre **Artigos**: há um rascunho que não aparece no site até ser publicado. Mostra o histórico de revisões.
4. Em **Coleções**, cria um tipo de conteúdo novo ("Serviços", "Menu", "Eventos"…) com os campos que o cliente pedir. Não é preciso programar nem mexer na base de dados.
5. Entra como `editor@example.test` (a palavra-passe é a mesma) para mostrar o que um funcionário do cliente pode e não pode fazer.
6. Se perguntarem pelos dados, abre a base de dados no DBeaver (ou o Adminer em http://localhost:8081, com Docker).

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

- **No painel**, em **Coleções**, cria e muda os tipos de conteúdo do cliente. Apaga as coleções de demonstração que não servirem.
- **Nos dados de demonstração**, se quiseres que `./docker/setup.sh --fresh` já mostre o conteúdo do cliente, muda `database/seeders/DemoContentSeeder.php`: é lá que estão as coleções, os campos e os registos de exemplo.

## 5. Fazer o design

Tens duas formas. Escolhe uma por cliente.

**A. No próprio CMS (mais simples).** O site em `/` é o ficheiro `resources/views/demo.blade.php`, com Tailwind. Os dados chegam já prontos do `app/Http/Controllers/DemoSiteController.php`. Substitui o HTML pelo design do cliente, e acrescenta páginas novas em `routes/web.php` se precisares. Um só servidor para tudo.

**B. Frontend separado (Next.js, Astro, Nuxt…).** O CMS serve só o painel e a API, e o site vive noutro projeto. Cria uma chave em **Chaves de API** e usa o SDK:

```js
import { createClient } from '@cms-headless/client';

const cms = createClient({ url: 'https://cms.padariacentral.pt', apiKey: process.env.CMS_API_KEY });
const { data: projetos } = await cms.list('projetos', { sort: '-ano' });
const contactos = await cms.single('contactos');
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

No servidor do cliente:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://cms.padariacentral.pt
```

```bash
php artisan migrate --force
php artisan cms:admin tu@exemplo.pt --name="O teu nome"
php artisan storage:link
npm run build
```

Os dados de demonstração **não** são criados em produção. O `cms:admin` cria o site (com o nome de `CMS_SITE_NAME`) e o teu utilizador. Os acessos do cliente crias tu no painel: em **Utilizadores** crias a conta, em **Membros** dás-lhe o papel (normalmente `editor`).

Precisas também do worker da fila e do agendador a correr (ver "Webhooks" no README).
