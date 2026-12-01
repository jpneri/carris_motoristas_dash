<?php
/**
 * cron/lembrete_troca.php
 *
 * Detecta trocas no estado 'disponivel' proximas do prazo de retirada e
 * publica eventos `troca.retirada_prazo_alerta`.
 *
 * Sugestao de crontab (a cada hora):
 *   0 * * * * /usr/bin/php /caminho/do/projeto/cron/lembrete_troca.php >> /var/log/notif-cron.log 2>&1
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

    // Detectar coluna prazo (pode ser data_limite_retirada, prazo, etc)
    $colunasCandidatas = ['data_limite_retirada', 'prazo_retirada', 'data_expiracao', 'prazo'];
    $colunaPrazo = null;
    foreach ($colunasCandidatas as $col) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `trocas` LIKE :c");
        $stmt->execute(['c' => $col]);
        if ($stmt->fetch()) {
            $colunaPrazo = $col;
            break;
        }
    }

    if (!$colunaPrazo) {
        $log('SKIP: tabela trocas nao possui coluna de prazo conhecida');
        exit(0);
    }

    $sql = "SELECT id, usuario_id, recompensa_id, status, `$colunaPrazo` AS prazo
            FROM trocas
            WHERE status = 'disponivel'
              AND `$colunaPrazo` IS NOT NULL
              AND `$colunaPrazo` >= NOW()
              AND `$colunaPrazo` <= DATE_ADD(NOW(), INTERVAL 24 HOUR)";
    $stmt = $pdo->query($sql);
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total = 0;
    foreach ($itens as $item) {
        $payload = [
            'entidade_tipo' => 'troca',
            'entidade_id' => (int)$item['id'],
            'recompensa_nome' => '', // pode ser preenchido por join futuro
            'prazo_retirada' => $item['prazo'] ?? '',
            'dedup_key' => 'troca_alerta:' . (int)$item['id'] . ':' . date('Y-m-d-H'),
        ];
        $usuarioId = (int)($item['usuario_id'] ?? 0);
        if ($usuarioId <= 0) {
            continue;
        }
        $eventoId = NotificacaoHelper::publicarEvento('troca.retirada_prazo_alerta', $payload, [$usuarioId]);
        if ($eventoId !== null) {
            $total++;
        }
    }
    $log('lembrete_troca: eventos publicados = ' . $total);
} catch (\Throwable $e) {
    $log('ERRO: ' . $e->getMessage());
    exit(1);
}
exit(0);
