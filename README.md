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

1. Instalar dependências com o Composer.
2. Criar o arquivo `.env` no servidor.
3. Configurar o servidor web apontando para a raiz do projeto.
4. Configurar os workers de cron, se utilizados.

## Base de dados

Os scripts SQL e o schema **não são publicados** neste repositório. O banco deve ser criado e mantido no ambiente de destino.

## Segurança

- Credenciais de banco, segredo JWT e segredo do cookie persistente são lidos do ambiente.
- O modo de depuração é controlado por `APP_DEBUG`; fora dele, os erros não expõem detalhes.
- Diretórios de configuração, bibliotecas e SQL são bloqueados no servidor web por regras de reescrita.
- Uploads e conteúdos multimédia são limitados por tipo e tamanho.
- Os workers de cron executam apenas por linha de comando.

## Licença

Código proprietário. Todos os direitos reservados ao titular do projeto.
