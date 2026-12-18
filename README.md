# Carris Motoristas — painel e API

## Visão geral

Painel administrativo e API REST para o aplicativo dos motoristas. O painel permite gerir conteúdos de formação, avaliações, desafios, recompensas e comunicação; a API atende o aplicativo móvel com autenticação por JWT e endpoints para cursos, quizzes, feedback, notificações e gamificação.

## Principais funcionalidades

- Autenticação web por sessão e API por JWT, com cookie de sessão persistente assinado.
- Gestão de utilizadores, operadores, permissões e aplicações.
- Cursos e formações com módulos, aulas, progresso e quiz.
- Feedback, desafios, quiz e desafios em grupo.
- Recompensas, moedas, XP, trocas e histórico de transações.
- Notificações in-app, por e-mail e push via Firebase Cloud Messaging.
- Workers de cron para expiração de conteúdo, moedas, lembretes e envio de notificações.
- Gestão de imagens, documentos e conteúdos multimédia.

## Stack tecnológico

| Camada | Tecnologia |
|---|---|
| Linguagem | PHP 8.0 ou superior |
| Framework HTTP | Slim 3 |
| Templates | Twig |
| Base de dados | MySQL ou MariaDB com PDO |
| E-mail | PHPMailer com SMTP |
| Push | Firebase Cloud Messaging (HTTP v1) |
| Autenticação | Sessão PHP no painel e JWT na API |
| Configuração | Variáveis de ambiente carregadas por um loader próprio |

## Arquitetura

O ponto de entrada é `index.php`, que carrega `bootstrap.php`, o container de dependências e as rotas. A configuração é lida de um arquivo `.env` na raiz por meio de `config/env.php`; `config/database.php`, `config/jwt.php` e `config/notificacao.php` consomem essas variáveis. Models, controllers, middleware e helpers ficam separados por responsabilidade. Os workers de cron reutilizam a mesma configuração.

## Estrutura de diretórios

```text
assets/         CSS, JavaScript, ícones e bibliotecas de frontend
config/         Configuração (ambiente, banco, JWT, notificações)
controllers/    Controllers do painel e da API
cron/           Workers de linha de comando
helpers/        E-mail, push, URLs e utilidades
middleware/     Autenticação, permissões e sessão
models/         Acesso a dados
templates/      Templates Twig
bootstrap.php   Inicialização da aplicação
index.php       Ponto de entrada HTTP
routes.php      Definição das rotas
composer.json   Dependências PHP
```

## Requisitos

- PHP 8.0 ou superior com PDO/MySQL, mbstring, openssl, json e curl.
- Composer.
- MySQL 5.7+ ou MariaDB compatível.
- Apache com reescrita de URL habilitada.

## Configuração

Toda a configuração vem de variáveis de ambiente. O arquivo `.env` fica apenas no servidor e não é versionado. Chaves reconhecidas:

### Aplicação

- `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE`, `APP_URL`.

### Banco de dados

- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.

### JWT e sessão persistente

- `JWT_SECRET`, `JWT_ALGORITHM`, `JWT_EXPIRATION`, `JWT_REFRESH_EXPIRATION`, `REMEMBER_ME_SECRET`.

### E-mail

- `MAIL_HOST`, `MAIL_PORT`, `MAIL_USER`, `MAIL_PASS`, `MAIL_ENCRYPTION`, `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_REPLY_TO`, `MAIL_TIMEOUT`.

### Push e workers

- `FCM_ENABLED`, `FCM_PROJECT_ID`, `FCM_CREDENTIALS_PATH`.
- `NOTIF_WORKER_LOTE`, `NOTIF_WORKER_LOCK`, `NOTIF_WORKER_TEMPO_MAX`, `NOTIF_DEDUP_JANELA`, `NOTIF_LOCALE`, `NOTIF_CTA_BASE_URL`, `NOTIF_DEEP_LINK_PREFIX`.

## Instalação

1. Instalar dependências:

~~~bash
composer install --no-dev --optimize-autoloader
composer check-platform-reqs
~~~

2. Copiar .env.example para .env e preencher (nunca versionar o .env). Em produção (APP_ENV=production) a aplicação falha explicitamente se faltarem APP_URL, DB_*, JWT_SECRET ou REMEMBER_ME_SECRET.

3. Criar a base de dados e importar o schema consolidado e o seed de referência entregues no pacote SQL (não versionados neste repositório público):

~~~bash
mysql -u <user> -p <db> < SQL/motoristas-schema.sql
mysql -u <user> -p <db> < SQL/motoristas-seed.sql
~~~

4. Criar o primeiro administrador:

~~~bash
php scripts/create-admin.php --email=admin@exemplo.pt --nome="Administrador" --apelido="Geral" --password="<defina-uma-senha-forte>"
~~~

5. Criar as pastas de upload com escrita para o utilizador do PHP: upload/, assets/images/feedback/, assets/images/recompensas/, assets/images/quiz/, assets/images/formacao/, assets/formacao/aula/. O .htaccess existente bloqueia execução de PHP nesses diretórios.

6. Configurar o Apache (AllowOverride All, mod_rewrite, mod_headers, mod_expires; PHP-FPM ou mod_php). O .htaccess não contém AddHandler/SetHandler de PHP; o handler é definido no vhost/pool. Para PHP-FPM, usar .user.ini ou o pool.

7. Configurar SMTP e, quando aplicável, Firebase (FCM) e o service account fora do webroot.

## Base de dados

- 48 tabelas + 2 views (vw_administracao_lista, vw_aplicacao_lista), criadas com SQL SECURITY INVOKER e sem DEFINER.
- Schema, seed e eventuais dados/uploads de produção são entregues fora do repositório público (pacote SQL / repositório privado / canal seguro).
- Charset utf8mb4 / utf8mb4_unicode_ci; InnoDB; utilizador localhost com privilégios DML/DDL/CREATE VIEW.
- Migrações em sql/migrations/ (para bases existentes).

## Scripts

| Script | Função |
|---|---|
| scripts/create-admin.php | Cria/atualiza administrador do painel (permissão super-admin por omissão) |
| scripts/test-email.php | Envia e-mail de teste via SMTP configurado |
| cron/processar_notificacoes.php | Worker principal do motor de notificações (a cada minuto) |
| cron/expirar_conteudo.php | Avisos de expiração de conteúdo (diário 08:00) |
| cron/lembrete_troca.php | Lembretes de troca (de hora a hora) |
| cron/moedas_expirando.php | Saldos de moedas a expirar (diário 09:00) |
| cron/conta_inativa.php | Contas aprovadas sem senha (diário 10:00) |

## Cron

Usar sempre o binário PHP 8.2 CLI explícito e o fuso Europe/Lisbon (ou ajustar as horas ao fuso do servidor). Garantir escrita em NOTIF_WORKER_LOCK e nos logs.

~~~cron
* * * * * /usr/bin/php8.2 /caminho/do/projeto/cron/processar_notificacoes.php >> /var/log/carris-motoristas/notif-worker.log 2>&1
0 8 * * * /usr/bin/php8.2 /caminho/do/projeto/cron/expirar_conteudo.php >> /var/log/carris-motoristas/notif-cron.log 2>&1
0 * * * * /usr/bin/php8.2 /caminho/do/projeto/cron/lembrete_troca.php >> /var/log/carris-motoristas/notif-cron.log 2>&1
0 9 * * * /usr/bin/php8.2 /caminho/do/projeto/cron/moedas_expirando.php >> /var/log/carris-motoristas/notif-cron.log 2>&1
0 10 * * * /usr/bin/php8.2 /caminho/do/projeto/cron/conta_inativa.php >> /var/log/carris-motoristas/notif-cron.log 2>&1
~~~

## E-mail, push e jogos

- E-mail: PHPMailer SMTP; testar com php scripts/test-email.php <email>; configurar SPF/DKIM/DMARC na TML.
- Push: FCM HTTP v1; definir FCM_ENABLED=1, FCM_PROJECT_ID e FCM_CREDENTIALS_PATH (service account fora do webroot). Sem Firebase configurado, o app funciona em modo sem push (inbox/API mantêm-se).
- Deep links: NOTIF_DEEP_LINK_PREFIX=camposapp:// e NOTIF_CTA_BASE_URL=https://<host>.
- Jogos: /jogos, /jogos/tetris, /jogos/cobra são servidos por esta aplicação (o app PPA abre-os em WebView via GAME_BASE_URL). O .htaccess permite /assets/ e /upload/ diretamente.

## Documentação da API

A rota /doc_api e a coleção Postman não são servidas nesta entrega (templates removidos do repositório público). O contrato da API está descrito nos controllers/routes e no relatório de entrega.

## Testes de fumo

~~~bash
curl -sI https://<host>/login
curl -sI https://<host>/jogos
curl -s https://<host>/api/auth/me
curl -sI https://<host>/.env
php scripts/test-email.php <email>
php cron/processar_notificacoes.php
~~~

## Segurança

- Credenciais de banco, segredo JWT e segredo do cookie persistente são lidos do ambiente.
- O modo de depuração é controlado por `APP_DEBUG`; fora dele, os erros não expõem detalhes.
- Diretórios de configuração, bibliotecas e SQL são bloqueados no servidor web por regras de reescrita.
- Uploads e conteúdos multimédia são limitados por tipo e tamanho.
- Os workers de cron executam apenas por linha de comando.

## Licença

Código proprietário. Todos os direitos reservados ao titular do projeto.
