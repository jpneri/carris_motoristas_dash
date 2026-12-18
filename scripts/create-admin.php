#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cria ou atualiza um administrador do painel Carris Motoristas.
 *
 * Uso:
 *   php scripts/create-admin.php --email=admin@exemplo.pt --nome="Administrador" --apelido="Geral" --password="<defina-uma-senha-forte>"
 *   ADMIN_EMAIL=... ADMIN_PASSWORD=... php scripts/create-admin.php
 *
 * Opcoes: --email, --nome, --apelido, --password, --permissao=super-admin, --permissao-id=N
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito a CLI');
}

$root = dirname(__DIR__);
require_once $root . '/config/env.php';
require_once $root . '/config/database.php';

function arg(string $name): ?string
{
    global $argv;
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $name . '=')) {
            return substr($a, strlen($name) + 3);
        }
    }
    return null;
}

$email = trim((string) (arg('email') ?? getenv('ADMIN_EMAIL') ?: ''));
$nome = trim((string) (arg('nome') ?? getenv('ADMIN_NOME') ?: ''));
$apelido = trim((string) (arg('apelido') ?? getenv('ADMIN_APELIDO') ?: 'Administrador'));
$password = (string) (arg('password') ?? getenv('ADMIN_PASSWORD') ?: '');
$permissaoSlug = trim((string) (arg('permissao') ?? 'super-admin'));
$permissaoIdArg = arg('permissao-id');

if ($email === '' || $nome === '') {
    fwrite(STDERR, "Uso: php scripts/create-admin.php --email=... --nome=... [--apelido=...] [--password=...] [--permissao=super-admin|--permissao-id=N]" . PHP_EOL);
    exit(1);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, 'E-mail invalido.' . PHP_EOL);
    exit(1);
}
if ($password === '') {
    fwrite(STDERR, 'Senha (min. 8 caracteres): ');
    $isTty = function_exists('stream_isatty') && stream_isatty(STDIN);
    if ($isTty && function_exists('shell_exec')) {
        @shell_exec('stty -echo');
    }
    $password = trim((string) fgets(STDIN));
    if ($isTty && function_exists('shell_exec')) {
        @shell_exec('stty echo');
        fwrite(STDERR, PHP_EOL);
    }
}
if (strlen($password) < 8) {
    fwrite(STDERR, 'A senha deve ter pelo menos 8 caracteres.' . PHP_EOL);
    exit(1);
}

try {
    $pdo = getDatabase();
    $permissaoId = $permissaoIdArg !== null && $permissaoIdArg !== '' ? (int) $permissaoIdArg : 0;
    if ($permissaoId <= 0) {
        $stmt = $pdo->prepare('SELECT id FROM permissoes WHERE slug = ? LIMIT 1');
        $stmt->execute([$permissaoSlug]);
        $row = $stmt->fetch();
        if (!$row) {
            fwrite(STDERR, 'Permissao nao encontrada (slug=' . $permissaoSlug . '). Execute o seed SQL ou use --permissao-id=N.' . PHP_EOL);
            exit(1);
        }
        $permissaoId = (int) $row['id'];
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $existing = $pdo->prepare('SELECT id FROM administracao WHERE email = ? LIMIT 1');
    $existing->execute([$email]);
    $found = $existing->fetch();

    if ($found) {
        $upd = $pdo->prepare('UPDATE administracao SET nome = ?, apelido = ?, senha_hash = ?, permissao_id = ?, status = ?, permitir_acesso = ?, excluido_em = NULL WHERE id = ?');
        $upd->execute([$nome, $apelido, $hash, $permissaoId, 'ativo', 'sim', (int) $found['id']]);
        echo 'Administrador atualizado: ' . $email . ' (id=' . (int) $found['id'] . ', permissao_id=' . $permissaoId . ')' . PHP_EOL;
    } else {
        $ins = $pdo->prepare('INSERT INTO administracao (nome, apelido, email, senha_hash, permissao_id, status, permitir_acesso) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([$nome, $apelido, $email, $hash, $permissaoId, 'ativo', 'sim']);
        echo 'Administrador criado: ' . $email . ' (id=' . (int) $pdo->lastInsertId() . ', permissao_id=' . $permissaoId . ')' . PHP_EOL;
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

exit(0);
