<?php
/**
 * Model para Templates do motor de notificacoes
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class NotificacaoTemplate
{
    private PDO $pdo;

    public const CANAIS_VALIDOS = ['in_app', 'inbox', 'push', 'email'];

    /** Locais aceites ao criar/atualizar pela administração */
    public const LOCALES_VALIDOS = ['pt-PT'];

    /** Versões admissíveis no formulário (alinhado com UNIQUE por linha). */
    public const VERSAO_MIN = 1;
    public const VERSAO_MAX = 99;

    /**
     * Chaves de evento permitidas (iguais à matriz do NotificacaoHelper).
     *
     * @return list<string>
     */
    public static function chavesEventoValidas(): array
    {
        require_once __DIR__ . '/../helpers/NotificacaoHelper.php';
        return NotificacaoHelper::chavesEventoMatriz();
    }

    /**
     * Chaves aceites no CRUD: matriz do motor + qualquer chave já presente na BD (modelos antigos).
     *
     * @return list<string>
     */
    public static function chavesPermitidasParaCrud(): array
    {
        $base = self::chavesEventoValidas();
        try {
            $inst = new self();
            $fromDb = $inst->listarChavesDistintas();
        } catch (\Throwable $e) {
            error_log('NotificacaoTemplate::chavesPermitidasParaCrud: ' . $e->getMessage());
            return $base;
        }
        $merged = array_unique(array_merge($base, $fromDb));
        sort($merged, SORT_STRING);
        return array_values($merged);
    }

    /**
     * @return list<string>
     */
    public function listarChavesDistintas(): array
    {
        try {
            $stmt = $this->pdo->query('SELECT DISTINCT chave FROM notificacao_templates ORDER BY chave ASC');
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return array_values(array_filter(array_map(static fn ($r) => isset($r['chave']) ? (string)$r['chave'] : '', $rows)));
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::listarChavesDistintas: ' . $e->getMessage());
            return [];
        }
    }

    public static function rotuloCanal(string $canal): string
    {
        return match ($canal) {
            'in_app' => 'Caixa de entrada (app)',
            'inbox' => 'Inbox',
            'push' => 'Push',
            'email' => 'E-mail',
            default => $canal !== '' ? $canal : '—',
        };
    }

    public static function rotuloLocale(string $locale): string
    {
        return match ($locale) {
            'pt-PT' => 'Português (Portugal)',
            default => $locale !== '' ? $locale : '—',
        };
    }

    public static function descricaoChaveEvento(string $chave): string
    {
        static $map = [
            'content.feedback_published' => 'Novo feedback publicado',
            'content.quiz_published' => 'Novo quiz publicado',
            'content.desafio_published' => 'Novo desafio publicado',
            'content.expiracao_risco' => 'Conteúdo prestes a expirar',
            'content.concluido' => 'Conteúdo concluído / pontos',
            'formacao.published' => 'Nova formação publicada',
            'formacao.inscricao_pendente' => 'Inscrição em formação pendente',
            'desafio_grupo.convite_enviado' => 'Convite para desafio em grupo',
            'desafio_grupo.solicitacao_entrada' => 'Pedido de entrada no grupo',
            'desafio_grupo.membro_aprovado' => 'Membro aprovado no grupo',
            'desafio_grupo.membro_removido' => 'Membro removido do grupo',
            'desafio_grupo.equipe_cheia' => 'Equipa cheia',
            'desafio_grupo.aguardando_correcao_admin' => 'Aguardando correção (admin)',
            'recompensa.publicada' => 'Recompensa publicada',
            'recompensa.escassez' => 'Escassez de recompensa',
            'recompensa.promocao' => 'Promoção de recompensa',
            'troca.status_confirmado' => 'Troca confirmada',
            'troca.status_disponivel' => 'Recompensa disponível para retirada',
            'troca.status_retirada' => 'Retirada concluída',
            'troca.presente_automatico' => 'Presente automático',
            'troca.retirada_prazo_alerta' => 'Alerta de prazo de retirada',
            'wallet.expiracao_iminente' => 'Moedas a expirar',
            'wallet.saldo_expirado' => 'Saldo expirado',
            'user.account_approved' => 'Conta aprovada',
            'user.activation_reminder_due' => 'Lembrete de ativação',
            'user.password_reset_requested' => 'Pedido de recuperação de senha',
            'user.password_changed' => 'Senha alterada',
            'dashboard.broadcast_colaboradores' => 'Broadcast manual',
            'dashboard.campanha' => 'Campanha segmentada',
        ];
        return $map[$chave] ?? $chave;
    }

    /**
     * Opções para selects na página de configuração (JSON-friendly).
     *
     * @return array{chaves: list<array{valor: string, rotulo: string}>, canais: list<array{valor: string, rotulo: string}>, locales: list<array{valor: string, rotulo: string}>, versoes: list<int>}
     */
    public static function opcoesFormularioAdmin(): array
    {
        $chaves = self::chavesPermitidasParaCrud();
        $optsChaves = [];
        foreach ($chaves as $k) {
            $optsChaves[] = ['valor' => $k, 'rotulo' => self::descricaoChaveEvento($k)];
        }
        $optsCanais = [];
        foreach (self::CANAIS_VALIDOS as $c) {
            $optsCanais[] = ['valor' => $c, 'rotulo' => self::rotuloCanal($c)];
        }
        $optsLocales = [];
        foreach (self::LOCALES_VALIDOS as $lc) {
            $optsLocales[] = ['valor' => $lc, 'rotulo' => self::rotuloLocale($lc)];
        }
        return [
            'chaves' => $optsChaves,
            'canais' => $optsCanais,
            'locales' => $optsLocales,
            'versoes' => range(self::VERSAO_MIN, self::VERSAO_MAX),
        ];
    }

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca um template ativo pela chave/canal/locale.
     * Retorna a maior versao ativa.
     *
     * @param string $chave
     * @param string $canal
     * @param string $locale
     * @return array|false
     */
    public function buscarPorChave(string $chave, string $canal, string $locale = 'pt-PT'): array|false
    {
        try {
            $sql = "SELECT * FROM notificacao_templates
                    WHERE chave = :chave AND canal = :canal AND locale = :locale AND ativo = 1
                    ORDER BY versao DESC
                    LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'chave' => $chave,
                'canal' => $canal,
                'locale' => $locale,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }
            $row['variaveis'] = !empty($row['variaveis_json'])
                ? json_decode($row['variaveis_json'], true)
                : [];
            return $row;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::buscarPorChave: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista templates com filtros simples
     */
    public function listar(array $filtros = []): array
    {
        try {
            $where = ['1=1'];
            $params = [];

            if (!empty($filtros['chave'])) {
                $where[] = 'chave LIKE :chave';
                $params['chave'] = '%' . trim($filtros['chave']) . '%';
            }
            if (!empty($filtros['canal'])) {
                $where[] = 'canal = :canal';
                $params['canal'] = trim($filtros['canal']);
            }
            if (isset($filtros['ativo'])) {
                $where[] = 'ativo = :ativo';
                $params['ativo'] = (int)(bool)$filtros['ativo'];
            }

            $sql = "SELECT * FROM notificacao_templates
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY chave ASC, canal ASC, versao DESC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::listar: ' . $e->getMessage());
            return [];
        }
    }

    public function buscarPorId(int $id): array|false
    {
        try {
            $sql = "SELECT * FROM notificacao_templates WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::buscarPorId: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cria template (Super Admin)
     *
     * @param array $dados [chave, canal, locale?, versao?, assunto_template?, corpo_template, variaveis?, ativo?, criado_por?]
     * @return int|false
     */
    public function criar(array $dados): int|false
    {
        try {
            $canal = trim($dados['canal']);
            if (!in_array($canal, self::CANAIS_VALIDOS, true)) {
                error_log('Canal invalido em NotificacaoTemplate::criar: ' . $canal);
                return false;
            }

            $variaveisJson = null;
            if (isset($dados['variaveis']) && is_array($dados['variaveis'])) {
                $variaveisJson = json_encode($dados['variaveis'], JSON_UNESCAPED_UNICODE);
            }

            $sql = "INSERT INTO notificacao_templates (
                        chave, canal, locale, versao, assunto_template, corpo_template,
                        variaveis_json, ativo, criado_por
                    ) VALUES (
                        :chave, :canal, :locale, :versao, :assunto_template, :corpo_template,
                        :variaveis_json, :ativo, :criado_por
                    )";
            $locale = isset($dados['locale']) ? trim((string)$dados['locale']) : 'pt-PT';
            if (!in_array($locale, self::LOCALES_VALIDOS, true)) {
                error_log('Locale invalido em NotificacaoTemplate::criar: ' . $locale);
                return false;
            }

            $versao = isset($dados['versao']) ? (int)$dados['versao'] : 1;
            if ($versao < self::VERSAO_MIN || $versao > self::VERSAO_MAX) {
                error_log('Versao fora do intervalo em NotificacaoTemplate::criar: ' . $versao);
                return false;
            }

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'chave' => trim($dados['chave']),
                'canal' => $canal,
                'locale' => $locale,
                'versao' => $versao,
                'assunto_template' => isset($dados['assunto_template']) ? trim($dados['assunto_template']) : null,
                'corpo_template' => $dados['corpo_template'],
                'variaveis_json' => $variaveisJson,
                'ativo' => isset($dados['ativo']) ? (int)(bool)$dados['ativo'] : 1,
                'criado_por' => isset($dados['criado_por']) ? (int)$dados['criado_por'] : null,
            ]);
            if ($resultado) {
                return (int)$this->pdo->lastInsertId();
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::criar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza template existente
     */
    public function atualizar(int $id, array $dados): bool
    {
        try {
            $campos = [];
            $params = ['id' => $id];

            if (isset($dados['assunto_template'])) {
                $campos[] = 'assunto_template = :assunto_template';
                $params['assunto_template'] = trim($dados['assunto_template']);
            }
            if (isset($dados['corpo_template'])) {
                $campos[] = 'corpo_template = :corpo_template';
                $params['corpo_template'] = $dados['corpo_template'];
            }
            if (isset($dados['variaveis']) && is_array($dados['variaveis'])) {
                $campos[] = 'variaveis_json = :variaveis_json';
                $params['variaveis_json'] = json_encode($dados['variaveis'], JSON_UNESCAPED_UNICODE);
            }
            if (isset($dados['ativo'])) {
                $campos[] = 'ativo = :ativo';
                $params['ativo'] = (int)(bool)$dados['ativo'];
            }
            if (isset($dados['versao'])) {
                $v = (int)$dados['versao'];
                if ($v < self::VERSAO_MIN || $v > self::VERSAO_MAX) {
                    error_log('Versao fora do intervalo em NotificacaoTemplate::atualizar: ' . $v);
                    return false;
                }
                $campos[] = 'versao = :versao';
                $params['versao'] = $v;
            }
            if (isset($dados['chave'])) {
                $campos[] = 'chave = :chave';
                $params['chave'] = trim((string)$dados['chave']);
            }
            if (isset($dados['canal'])) {
                $canal = trim((string)$dados['canal']);
                if (!in_array($canal, self::CANAIS_VALIDOS, true)) {
                    error_log('Canal invalido em NotificacaoTemplate::atualizar: ' . $canal);
                    return false;
                }
                $campos[] = 'canal = :canal';
                $params['canal'] = $canal;
            }
            if (isset($dados['locale'])) {
                $locale = trim((string)$dados['locale']);
                if (!in_array($locale, self::LOCALES_VALIDOS, true)) {
                    error_log('Locale invalido em NotificacaoTemplate::atualizar: ' . $locale);
                    return false;
                }
                $campos[] = 'locale = :locale';
                $params['locale'] = $locale;
            }

            if (empty($campos)) {
                return false;
            }

            $sql = "UPDATE notificacao_templates SET " . implode(', ', $campos) . " WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::atualizar: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verifica se já existe linha com a mesma combinação (chave, canal, locale, versao).
     */
    public function existeCombinacao(string $chave, string $canal, string $locale, int $versao, ?int $excetoId = null): bool
    {
        try {
            $sql = 'SELECT COUNT(*) FROM notificacao_templates
                    WHERE chave = :chave AND canal = :canal AND locale = :locale AND versao = :versao';
            $params = [
                'chave' => trim($chave),
                'canal' => trim($canal),
                'locale' => trim($locale),
                'versao' => $versao,
            ];
            if ($excetoId !== null && $excetoId > 0) {
                $sql .= ' AND id <> :exceto';
                $params['exceto'] = $excetoId;
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int)$stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::existeCombinacao: ' . $e->getMessage());
            return true;
        }
    }

    public function eliminar(int $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM notificacao_templates WHERE id = :id');
            return $stmt->execute(['id' => $id]);
        } catch (PDOException $e) {
            error_log('Erro SQL NotificacaoTemplate::eliminar: ' . $e->getMessage());
            return false;
        }
    }
}
