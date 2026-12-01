<?php
/**
 * Model para Preferencias de Notificacao por usuario (opt-in/opt-out e quiet hours)
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoPreferencia
{
    private PDO $pdo;

    public const CANAIS_VALIDOS = ['in_app', 'inbox', 'push', 'email'];

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca preferencia especifica por usuario/evento/canal.
     * Hierarquia: usa preferencia exata se existir, senao a generica '*'.
     *
     * @return array|false (com chave 'ativo' booleana e quiet hours)
     */
    public function obter(int $usuarioId, string $evento, string $canal): array|false
    {
        try {
            // Tenta exata
            $sql = "SELECT * FROM notificacao_preferencias_usuario
                    WHERE usuario_id = :uid AND evento = :evento AND canal = :canal
                    LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'uid' => $usuarioId,
                'evento' => $evento,
                'canal' => $canal,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['ativo'] = (bool)$row['ativo'];
                return $row;
            }

            // Fallback: padrao geral por canal (evento = '*')
            $stmt = $this->pdo->prepare(
                "SELECT * FROM notificacao_preferencias_usuario
                 WHERE usuario_id = :uid AND evento = '*' AND canal = :canal
                 LIMIT 1"
            );
            $stmt->execute(['uid' => $usuarioId, 'canal' => $canal]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['ativo'] = (bool)$row['ativo'];
                return $row;
            }

            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoPreferencia::obter: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista todas as preferencias do usuario
     */
    public function listarPorUsuario(int $usuarioId): array
    {
        try {
            $sql = "SELECT * FROM notificacao_preferencias_usuario
                    WHERE usuario_id = :uid
                    ORDER BY evento ASC, canal ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['uid' => $usuarioId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$r) {
                $r['ativo'] = (bool)$r['ativo'];
            }
            return $rows;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoPreferencia::listarPorUsuario: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Atualiza (upsert) preferencia para (usuario, evento, canal).
     *
     * IMPORTANTE: o UPSERT e incremental. Os campos `quiet_inicio`, `quiet_fim`
     * e `timezone` so sao tocados quando explicitamente presentes em $dados
     * (via array_key_exists). Caso contrario, os valores existentes sao
     * preservados. Isto permite que o app mobile faca PUT minimo
     * (so {evento, canal, ativo}) sem apagar quiet hours configurados
     * por outras rotas/telas.
     *
     * @param array $dados [usuario_id, evento, canal, ativo?, quiet_inicio?, quiet_fim?, timezone?]
     * @return bool
     */
    public function atualizar(array $dados): bool
    {
        try {
            $canal = trim((string)($dados['canal'] ?? ''));
            if (!in_array($canal, self::CANAIS_VALIDOS, true)) {
                error_log('Canal invalido em NotificacaoPreferencia::atualizar: ' . $canal);
                return false;
            }

            $temQi = array_key_exists('quiet_inicio', $dados);
            $temQf = array_key_exists('quiet_fim', $dados);
            $temTz = array_key_exists('timezone', $dados);

            // Defaults usados apenas no INSERT inicial. No UPDATE, so se
            // vierem explicitamente do cliente.
            $valQi = $temQi ? $dados['quiet_inicio'] : null;
            $valQf = $temQf ? $dados['quiet_fim'] : null;
            $valTz = $temTz ? $dados['timezone'] : 'Europe/Lisbon';

            $sets = ['ativo = VALUES(ativo)', 'atualizado_em = NOW()'];
            if ($temQi) {
                $sets[] = 'quiet_inicio = VALUES(quiet_inicio)';
            }
            if ($temQf) {
                $sets[] = 'quiet_fim = VALUES(quiet_fim)';
            }
            if ($temTz) {
                $sets[] = 'timezone = VALUES(timezone)';
            }

            $sql = "INSERT INTO notificacao_preferencias_usuario
                        (usuario_id, evento, canal, ativo, quiet_inicio, quiet_fim, timezone)
                    VALUES
                        (:uid, :evento, :canal, :ativo, :qi, :qf, :tz)
                    ON DUPLICATE KEY UPDATE " . implode(', ', $sets);

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'uid' => (int)$dados['usuario_id'],
                'evento' => trim((string)$dados['evento']),
                'canal' => $canal,
                'ativo' => isset($dados['ativo']) ? (int)(bool)$dados['ativo'] : 1,
                'qi' => $valQi,
                'qf' => $valQf,
                'tz' => $valTz,
            ]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoPreferencia::atualizar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verifica se um canal esta dentro do horario silencioso de uma preferencia
     */
    public static function dentroQuietHours(?string $quietInicio, ?string $quietFim, string $timezone = 'Europe/Lisbon'): bool
    {
        if (empty($quietInicio) || empty($quietFim)) {
            return false;
        }
        try {
            $tz = new DateTimeZone($timezone);
            $agora = new DateTime('now', $tz);
            $hora = $agora->format('H:i:s');

            // Suporte a janela que cruza meia-noite (ex: 22:00 -> 07:00)
            if ($quietInicio <= $quietFim) {
                return $hora >= $quietInicio && $hora <= $quietFim;
            }
            return $hora >= $quietInicio || $hora <= $quietFim;
        } catch (Exception $e) {
            return false;
        }
    }
}
