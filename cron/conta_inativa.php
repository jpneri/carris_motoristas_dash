<?php
/**
 * cron/conta_inativa.php
 *
 * Detecta usuarios aprovados que ainda nao ativaram a conta apos X dias e
 * publica eventos `user.activation_reminder_due` (e-mail).
 *
 * Sugestao de crontab (uma vez por dia):
 *   0 10 * * * /usr/bin/php /caminho/do/projeto/cron/conta_inativa.php >> /var/log/notif-cron.log 2>&1
 *
 * Detecta colunas de forma defensiva. Se schema nao tiver os campos esperados,
 * o script sai sem erro.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Apenas CLI";
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/config/database.php';
require_once $root . '/helpers/NotificacaoHelper.php';

$log = function (string $m): void { echo '[' . date('Y-m-d H:i:s') . '] ' . $m . PHP_EOL; };

$prazoDias = 3;

try {
    $pdo = getDatabase();

    // Detectar coluna que indica ativacao (token_expira, ativado_em, primeiro_acesso, etc)
    $temColuna = function (string $tabela, string $col) use ($pdo): bool {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$tabela` LIKE :c");
        $stmt->execute(['c' => $col]);
        return (bool)$stmt->fetch();
    };

    if (!$temColuna('aplicacao', 'criado_em') && !$temColuna('aplicacao', 'created_at')) {
        $log('SKIP: aplicacao sem coluna de criacao');
        exit(0);
    }

    $colCriacao = $temColuna('aplicacao', 'criado_em') ? 'criado_em' : 'created_at';
    $colSenha = 'senha_hash';

    // Heuristica: senha_hash vazia ou NULL e criado ha mais de N dias
    $sql = "SELECT id, nome, email, $colCriacao AS data_criacao
            FROM aplicacao
            WHERE (`$colSenha` IS NULL OR `$colSenha` = '')
              AND `$colCriacao` <= DATE_SUB(NOW(), INTERVAL :dias DAY)
              AND `$colCriacao` >= DATE_SUB(NOW(), INTERVAL 60 DAY)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':dias', $prazoDias, PDO::PARAM_INT);
    $stmt->execute();
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total = 0;
    foreach ($itens as $u) {
        $payload = [
            'entidade_tipo' => 'aplicacao',
            'entidade_id' => (int)$u['id'],
            'cta_url' => '', // sera preenchido pelo fluxo de ativacao
            'dedup_key' => 'ativacao_lembrete:' . (int)$u['id'] . ':' . date('Y-W'),
        ];
        $destino = [[
            'usuario_id' => (int)$u['id'],
            'email' => $u['email'] ?? null,
            'primeiro_nome' => $u['nome'] ?? null,
        ]];
        $eventoId = NotificacaoHelper::publicarEvento('user.activation_reminder_due', $payload, $destino);
        if ($eventoId !== null) {
            $total++;
        }
    }
    $log('conta_inativa: eventos publicados = ' . $total);
} catch (\Throwable $e) {
    $log('ERRO: ' . $e->getMessage());
    exit(1);
}
exit(0);
