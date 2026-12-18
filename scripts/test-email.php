#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Envia um e-mail de teste usando a configuracao SMTP atual (PHPMailer).
 * Uso: php scripts/test-email.php destinatario@exemplo.pt
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso restrito a CLI');
}

$to = $argv[1] ?? '';
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, 'Uso: php scripts/test-email.php destinatario@exemplo.pt' . PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/config/env.php';
require_once $root . '/helpers/EmailHelper.php';

$result = EmailHelper::enviar(
    [$to],
    'Teste de envio - Carris Motoristas',
    '<p>Este e um e-mail de teste do Carris Motoristas. Se o recebeu, o envio esta funcional.</p>'
);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(!empty($result['ok']) ? 0 : 1);
