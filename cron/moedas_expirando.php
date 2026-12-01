<?php
/**
 * cron/moedas_expirando.php
 *
 * Detecta saldos de moedas (ouro/prata) com expiracao iminente e publica
 * eventos `wallet.expiracao_iminente` ou `wallet.saldo_expirado`.
 *
 * Sugestao de crontab (uma vez por dia):
 *   0 9 * * * /usr/bin/php /caminho/do/projeto/cron/moedas_expirando.php >> /var/log/notif-cron.log 2>&1
 *
 * Observacao: este script eh PROTETIVO em relacao ao schema atual:
 * detecta automaticamente colunas de validade. Se nao encontrar, sai sem erro.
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

try {
    $pdo = getDatabase();

    // Detectar tabela de moedas/transacoes com validade
    $candidatas = ['transacoes_moedas', 'moedas_saldo', 'aplicacao_moedas', 'wallet'];
    $tabela = null;
    foreach ($candidatas as $t) {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
        $stmt->execute(['t' => $t]);
        if ($stmt->fetch()) {
            $tabela = $t;
            break;
        }
    }
    if (!$tabela) {
        $log('SKIP: nenhuma tabela de moedas conhecida encontrada');
        exit(0);
    }

    // Detectar coluna de validade
    $colsValidade = ['data_expiracao', 'expira_em', 'valido_ate', 'validade'];
    $colValidade = null;
    foreach ($colsValidade as $c) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$tabela` LIKE :c");
        $stmt->execute(['c' => $c]);
        if ($stmt->fetch()) {
            $colValidade = $c;
            break;
        }
    }
    if (!$colValidade) {
        $log('SKIP: tabela ' . $tabela . ' nao possui coluna de validade');
        exit(0);
    }

    // Expira em <= 7 dias e ainda nao expirou
    $sql = "SELECT * FROM `$tabela`
            WHERE `$colValidade` IS NOT NULL
              AND `$colValidade` >= NOW()
              AND `$colValidade` <= DATE_ADD(NOW(), INTERVAL 7 DAY)";
    $stmt = $pdo->query($sql);
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total = 0;
    foreach ($itens as $row) {
        $usuarioId = (int)($row['usuario_id'] ?? $row['aplicacao_id'] ?? 0);
        if ($usuarioId <= 0) {
            continue;
        }
        $valor = $row['valor'] ?? ($row['quantidade'] ?? '');
        $tipo = $row['tipo'] ?? ($row['moeda'] ?? '');
        $payload = [
            'entidade_tipo' => 'wallet',
            'entidade_id' => (int)($row['id'] ?? 0),
            'valor_moeda' => $valor,
            'tipo_moeda' => $tipo,
            'data_expiracao' => $row[$colValidade] ?? '',
            'dedup_key' => 'wallet_exp:' . $usuarioId . ':' . (int)($row['id'] ?? 0) . ':' . date('Y-m-d'),
        ];
        $eventoId = NotificacaoHelper::publicarEvento('wallet.expiracao_iminente', $payload, [$usuarioId]);
        if ($eventoId !== null) {
            $total++;
        }
    }

    $log('moedas_expirando: eventos publicados = ' . $total);
} catch (\Throwable $e) {
    $log('ERRO: ' . $e->getMessage());
    exit(1);
}
exit(0);
