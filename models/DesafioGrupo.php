<?php
/**
 * Model para Desafios em Grupo
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class DesafioGrupo
{
    private PDO $pdo;
    private ?array $ultimoErro = null;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    private function setUltimoErro(string $mensagem, int $status = 500, array $contexto = []): void
    {
        $this->ultimoErro = [
            'message' => $mensagem,
            'status' => $status,
            'context' => $contexto
        ];
    }

    public function getUltimoErro(): ?array
    {
        return $this->ultimoErro;
    }

    /**
     * Verifica se o usuário já participa de algum grupo ativo do desafio
     * (líder, aceito, pendente ou solicitado). Status recusado não bloqueia.
     *
     * @param int $desafioId
     * @param int $usuarioId
     * @return int|false
     */
    public function buscarGrupoAtivoUsuarioDesafio(int $desafioId, int $usuarioId): int|false
    {
        try {
            $sql = "SELECT c.id AS convite_id, c.lider_id, m.status AS status_membro
                    FROM desafio_grupo_convites c
                    LEFT JOIN desafio_grupo_membros m 
                        ON m.convite_id = c.id AND m.usuario_id = :usuario_id
                    WHERE c.desafio_id = :desafio_id
                      AND (c.lider_id = :usuario_id OR m.usuario_id = :usuario_id)
                      AND (c.lider_id = :usuario_id OR m.status IN ('aceito','pendente','solicitado'))
                    ORDER BY c.created_at DESC
                    LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'desafio_id' => $desafioId,
                'usuario_id' => $usuarioId
            ]);
            $registro = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($registro) {
                return (int)$registro['convite_id'];
            }
            return false;
        } catch (PDOException $e) {
            error_log('Erro SQL ao verificar grupo ativo do usuário: ' . $e->getMessage());
            $this->setUltimoErro('Erro ao verificar participação em grupo.', 500);
            return false;
        }
    }

    /**
     * Verifica se um usuário já é líder de um grupo para um desafio
     * 
     * @param int $desafioId ID do desafio
     * @param int $liderId ID do líder
     * @return int|false ID do convite existente ou false
     */
    public function verificarSeJaEhLider(int $desafioId, int $liderId): int|false
    {
        try {
            $sqlCheck = "SELECT id FROM desafio_grupo_convites 
                         WHERE desafio_id = :desafio_id AND lider_id = :lider_id 
                         LIMIT 1";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute([
                'desafio_id' => $desafioId,
                'lider_id' => $liderId
            ]);
            
            $grupoExistente = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            if ($grupoExistente) {
                return (int)$grupoExistente['id'];
            }
            
            return false;
        } catch (PDOException $e) {
            error_log('Erro ao verificar se já é líder: ' . $e->getMessage());
            $this->setUltimoErro('Erro ao verificar se já é líder.', 500);
            return false;
        }
    }

    /**
     * Cria um novo convite de grupo para um desafio
     * 
     * @param int $desafioId ID do desafio
     * @param int $liderId ID do líder
     * @param int $operadorId ID do operador
     * @param array $convidadosIds Array de IDs dos convidados
     * @return int|false ID do convite criado ou false em caso de erro
     */
    public function criarConvite(int $desafioId, int $liderId, int $operadorId, array $convidadosIds = []): int|false
    {
        try {
            $this->ultimoErro = null;

            $grupoExistente = $this->buscarGrupoAtivoUsuarioDesafio($desafioId, $liderId);
            if ($grupoExistente) {
                $this->setUltimoErro('Você já participa de um grupo deste desafio.', 400, [
                    'convite_id' => $grupoExistente
                ]);
                return false;
            }

            // Verificar se já há uma transação ativa
            if ($this->pdo->inTransaction()) {
                error_log("Aviso: Tentativa de iniciar transação quando já existe uma ativa");
                $this->pdo->rollBack();
            }

            $this->pdo->beginTransaction();

            // Criar o convite
            $sql = "INSERT INTO desafio_grupo_convites (desafio_id, lider_id, operador_id, status) 
                    VALUES (:desafio_id, :lider_id, :operador_id, 'pendente')";
            
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'desafio_id' => $desafioId,
                'lider_id' => $liderId,
                'operador_id' => $operadorId
            ]);

            if (!$resultado) {
                $errorInfo = $stmt->errorInfo();
                throw new PDOException('Falha ao inserir convite na tabela desafio_grupo_convites: ' . ($errorInfo[2] ?? 'Erro desconhecido'));
            }

            $conviteId = (int)$this->pdo->lastInsertId();

            if ($conviteId <= 0) {
                throw new PDOException('Falha ao obter ID do convite criado');
            }

            // Adicionar líder como membro aceito automaticamente
            $sqlLider = "INSERT INTO desafio_grupo_membros (convite_id, usuario_id, status) 
                         VALUES (:convite_id, :usuario_id, 'aceito')";
            $stmtLider = $this->pdo->prepare($sqlLider);
            $resultadoLider = $stmtLider->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $liderId
            ]);

            if (!$resultadoLider) {
                $errorInfo = $stmtLider->errorInfo();
                throw new PDOException('Falha ao adicionar líder como membro: ' . ($errorInfo[2] ?? 'Erro desconhecido'));
            }

            // Adicionar convidados como pendentes
            if (!empty($convidadosIds)) {
                $sqlConvidado = "INSERT INTO desafio_grupo_membros (convite_id, usuario_id, status) 
                                 VALUES (:convite_id, :usuario_id, 'pendente')";
                $stmtConvidado = $this->pdo->prepare($sqlConvidado);
                
                foreach ($convidadosIds as $convidadoId) {
                    $convidadoId = (int)$convidadoId;
                    if ($convidadoId != $liderId && $convidadoId > 0) { // Não adicionar líder novamente
                        try {
                            $resultadoConvidado = $stmtConvidado->execute([
                                'convite_id' => $conviteId,
                                'usuario_id' => $convidadoId
                            ]);
                            
                            if (!$resultadoConvidado) {
                                $errorInfo = $stmtConvidado->errorInfo();
                                error_log("Erro ao adicionar convidado {$convidadoId}: " . ($errorInfo[2] ?? 'Erro desconhecido'));
                                // Continuar com os outros convidados mesmo se um falhar
                            }
                        } catch (PDOException $e) {
                            // Ignorar erros de duplicação (já existe)
                            if ($e->getCode() != 23000) {
                                error_log("Erro ao adicionar convidado {$convidadoId}: " . $e->getMessage());
                                // Continuar com os outros convidados mesmo se um falhar
                            }
                        }
                    }
                }
            }

            $this->pdo->commit();
            error_log("Convite criado com sucesso. ID: {$conviteId}, Desafio: {$desafioId}, Líder: {$liderId}");
            return $conviteId;

        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (PDOException $rollbackEx) {
                    error_log('Erro ao fazer rollback: ' . $rollbackEx->getMessage());
                }
            }
            $errorInfo = $e->errorInfo ?? [];
            error_log('Erro SQL ao criar convite: ' . $e->getMessage());
            error_log('Código do erro: ' . $e->getCode());
            error_log('SQL State: ' . ($errorInfo[0] ?? 'N/A'));
            error_log('SQL Error: ' . ($errorInfo[2] ?? 'N/A'));
            error_log('Desafio ID: ' . $desafioId . ', Líder ID: ' . $liderId . ', Operador ID: ' . $operadorId);
            
            // Verificar se é erro de foreign key ou constraint
            if (isset($errorInfo[0]) && $errorInfo[0] === '23000') {
                error_log('Erro de constraint (foreign key ou unique): ' . ($errorInfo[2] ?? ''));
                $mensagem = 'Erro de integridade ao criar convite.';

                $erroDetalhe = $errorInfo[2] ?? '';
                if (stripos($erroDetalhe, 'fk_convite_desafio') !== false) {
                    $mensagem = 'Desafio inválido ou removido.';
                } elseif (stripos($erroDetalhe, 'fk_convite_lider') !== false) {
                    $mensagem = 'Líder inválido.';
                } elseif (stripos($erroDetalhe, 'fk_convite_operador') !== false) {
                    $mensagem = 'Operador inválido.';
                } elseif (stripos($erroDetalhe, 'fk_membro_usuario_grupo') !== false) {
                    $mensagem = 'Um ou mais convidados são inválidos.';
                } elseif (stripos($erroDetalhe, 'unique_convite_usuario') !== false) {
                    $mensagem = 'Usuário já está associado ao grupo.';
                }

                $this->setUltimoErro($mensagem, 400, [
                    'sql_state' => $errorInfo[0] ?? null,
                    'sql_error' => $erroDetalhe
                ]);
            } else {
                $this->setUltimoErro('Erro ao criar convite. Tente novamente.', 500);
            }
            
            return false;
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (Exception $rollbackEx) {
                    error_log('Erro ao fazer rollback: ' . $rollbackEx->getMessage());
                }
            }
            error_log('Erro geral ao criar convite: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            error_log('Desafio ID: ' . $desafioId . ', Líder ID: ' . $liderId . ', Operador ID: ' . $operadorId);
            $this->setUltimoErro('Erro inesperado ao criar convite.', 500);
            return false;
        }
    }

    /**
     * Aceita um convite
     * 
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function aceitarConvite(int $conviteId, int $usuarioId): bool
    {
        try {
            // Primeiro verificar se o registro existe e qual o status atual
            $sqlCheck = "SELECT id, status FROM desafio_grupo_membros 
                        WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            $membro = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$membro) {
                error_log("Aceitar convite: Usuário {$usuarioId} não encontrado no grupo {$conviteId}");
                return false;
            }

            $statusAtual = trim($membro['status'] ?? '');
            
            // Verificar se já está aceito
            if ($statusAtual === 'aceito') {
                error_log("Aceitar convite: Usuário {$usuarioId} já está aceito no grupo {$conviteId}");
                return true; // Já está aceito, considerar sucesso
            }

            // Verificar se está pendente ou solicitado
            if (!in_array($statusAtual, ['pendente', 'solicitado'])) {
                error_log("Aceitar convite: Usuário {$usuarioId} tem status inválido '{$statusAtual}' no grupo {$conviteId}. Esperado: pendente ou solicitado");
                return false;
            }

            // Atualizar status para aceito
            $sql = "UPDATE desafio_grupo_membros 
                    SET status = 'aceito', data_resposta = NOW(), updated_at = NOW()
                    WHERE convite_id = :convite_id AND usuario_id = :usuario_id";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            if (!$resultado) {
                error_log("Aceitar convite: Falha ao atualizar status do usuário {$usuarioId} no grupo {$conviteId}");
                return false;
            }

            // Atualizar status do convite se necessário
            $this->atualizarStatusConvite($conviteId);

            return true;

        } catch (PDOException $e) {
            error_log('Erro SQL ao aceitar convite: ' . $e->getMessage() . ' | Convite: ' . $conviteId . ' | Usuário: ' . $usuarioId);
            return false;
        }
    }

    /**
     * Líder aceita um convite pendente de outro membro
     * 
     * @param int $conviteId ID do convite
     * @param int $membroId ID do membro que será aceito
     * @param int $liderId ID do líder (para validação)
     * @return bool
     */
    public function liderAceitarMembro(int $conviteId, int $membroId, int $liderId): bool
    {
        try {
            // Verificar se o usuário é realmente o líder
            $sqlLider = "SELECT id FROM desafio_grupo_convites 
                        WHERE id = :convite_id AND lider_id = :lider_id";
            $stmtLider = $this->pdo->prepare($sqlLider);
            $stmtLider->execute([
                'convite_id' => $conviteId,
                'lider_id' => $liderId
            ]);

            if (!$stmtLider->fetch()) {
                error_log("Líder aceitar membro: Usuário {$liderId} não é líder do grupo {$conviteId}");
                return false;
            }

            // Verificar se o membro existe e está pendente ou solicitado
            $sqlCheck = "SELECT id, status FROM desafio_grupo_membros 
                        WHERE convite_id = :convite_id AND usuario_id = :membro_id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute([
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ]);

            $membro = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$membro) {
                error_log("Líder aceitar membro: Membro {$membroId} não encontrado no grupo {$conviteId}");
                return false;
            }

            $statusAtual = trim($membro['status'] ?? '');
            
            // Verificar se já está aceito
            if ($statusAtual === 'aceito') {
                error_log("Líder aceitar membro: Membro {$membroId} já está aceito no grupo {$conviteId}");
                return true; // Já está aceito, considerar sucesso
            }

            // Verificar se está pendente ou solicitado
            if (!in_array($statusAtual, ['pendente', 'solicitado'])) {
                error_log("Líder aceitar membro: Membro {$membroId} tem status inválido '{$statusAtual}' no grupo {$conviteId}");
                return false;
            }

            // Atualizar status para aceito
            $sql = "UPDATE desafio_grupo_membros 
                    SET status = 'aceito', data_resposta = NOW(), updated_at = NOW()
                    WHERE convite_id = :convite_id AND usuario_id = :membro_id";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ]);

            if (!$resultado) {
                error_log("Líder aceitar membro: Falha ao atualizar status do membro {$membroId} no grupo {$conviteId}");
                return false;
            }

            // Atualizar status do convite se necessário
            $this->atualizarStatusConvite($conviteId);

            return true;

        } catch (PDOException $e) {
            error_log('Erro SQL ao líder aceitar membro: ' . $e->getMessage() . ' | Convite: ' . $conviteId . ' | Membro: ' . $membroId . ' | Líder: ' . $liderId);
            return false;
        }
    }

    /**
     * Rejeita um convite
     * 
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function rejeitarConvite(int $conviteId, int $usuarioId): bool
    {
        try {
            $sql = "UPDATE desafio_grupo_membros 
                    SET status = 'recusado', data_resposta = NOW(), updated_at = NOW()
                    WHERE convite_id = :convite_id AND usuario_id = :usuario_id 
                    AND (status = 'pendente' OR status = 'solicitado')";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            $this->atualizarStatusConvite($conviteId);

            return $resultado;

        } catch (PDOException $e) {
            error_log('Erro SQL ao rejeitar convite: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Adiciona novos convidados a um grupo existente
     * 
     * @param int $conviteId ID do convite/grupo
     * @param int $liderId ID do líder (para validação)
     * @param array $convidadosIds Array de IDs dos convidados
     * @return bool|int Número de convidados adicionados ou false em caso de erro
     */
    public function adicionarConvidados(int $conviteId, int $liderId, array $convidadosIds = []): bool|int
    {
        try {
            $this->ultimoErro = null;

            // Verificar se o grupo existe e se o usuário é o líder
            $sqlCheck = "SELECT c.id, c.desafio_id, c.lider_id, d.tipo_quantidade_pessoas,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_aceitos
                        FROM desafio_grupo_convites c
                        INNER JOIN desafio d ON c.desafio_id = d.id
                        WHERE c.id = :convite_id";
            
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['convite_id' => $conviteId]);
            $grupo = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$grupo) {
                $this->setUltimoErro('Grupo não encontrado', 404);
                return false;
            }

            // Verificar se é o líder
            if ((int)$grupo['lider_id'] !== $liderId) {
                $this->setUltimoErro('Apenas o líder pode adicionar convidados', 403);
                return false;
            }

            // Calcular vagas disponíveis
            $necessario = $this->quantidadeNecessariaPorTipo($grupo['tipo_quantidade_pessoas'] ?? null);
            $totalAceitos = (int)($grupo['total_aceitos'] ?? 0);
            $vagasDisponiveis = max(0, $necessario - $totalAceitos);

            if ($vagasDisponiveis <= 0) {
                $this->setUltimoErro('O grupo está completo. Não há vagas disponíveis.', 400);
                return false;
            }

            // Filtrar convidados válidos
            $convidadosValidos = [];
            foreach ($convidadosIds as $convidadoId) {
                $convidadoId = (int)$convidadoId;
                if ($convidadoId > 0 && $convidadoId != $liderId) {
                    $convidadosValidos[] = $convidadoId;
                }
            }

            if (empty($convidadosValidos)) {
                $this->setUltimoErro('Informe pelo menos um convidado válido', 400);
                return false;
            }

            // Limitar quantidade de convidados às vagas disponíveis
            if (count($convidadosValidos) > $vagasDisponiveis) {
                $convidadosValidos = array_slice($convidadosValidos, 0, $vagasDisponiveis);
            }

            // Verificar se já há uma transação ativa
            if ($this->pdo->inTransaction()) {
                error_log("Aviso: Tentativa de iniciar transação quando já existe uma ativa");
                $this->pdo->rollBack();
            }

            $this->pdo->beginTransaction();

            $sqlConvidado = "INSERT INTO desafio_grupo_membros (convite_id, usuario_id, status) 
                            VALUES (:convite_id, :usuario_id, 'pendente')
                            ON DUPLICATE KEY UPDATE 
                            status = IF(status = 'recusado', 'pendente', status),
                            updated_at = NOW()";
            
            $stmtConvidado = $this->pdo->prepare($sqlConvidado);
            $adicionados = 0;

            foreach ($convidadosValidos as $convidadoId) {
                try {
                    // Verificar se já está no grupo com status diferente de recusado
                    $sqlVerificar = "SELECT id, status FROM desafio_grupo_membros 
                                    WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
                    $stmtVerificar = $this->pdo->prepare($sqlVerificar);
                    $stmtVerificar->execute([
                        'convite_id' => $conviteId,
                        'usuario_id' => $convidadoId
                    ]);
                    $membroExistente = $stmtVerificar->fetch(PDO::FETCH_ASSOC);

                    if ($membroExistente) {
                        $statusAtual = trim($membroExistente['status'] ?? '');
                        // Se já está aceito, pendente ou solicitado, pular
                        if (in_array($statusAtual, ['aceito', 'pendente', 'solicitado'], true)) {
                            continue;
                        }
                        // Se está recusado, atualizar para pendente
                        if ($statusAtual === 'recusado') {
                            $sqlUpdate = "UPDATE desafio_grupo_membros 
                                         SET status = 'pendente', updated_at = NOW() 
                                         WHERE id = :id";
                            $stmtUpdate = $this->pdo->prepare($sqlUpdate);
                            $stmtUpdate->execute(['id' => $membroExistente['id']]);
                            $adicionados++;
                            continue;
                        }
                    }

                    // Adicionar novo convidado
                    $resultado = $stmtConvidado->execute([
                        'convite_id' => $conviteId,
                        'usuario_id' => $convidadoId
                    ]);

                    if ($resultado) {
                        $adicionados++;
                    } else {
                        $errorInfo = $stmtConvidado->errorInfo();
                        error_log("Erro ao adicionar convidado {$convidadoId}: " . ($errorInfo[2] ?? 'Erro desconhecido'));
                    }
                } catch (PDOException $e) {
                    // Ignorar erros de duplicação (já existe)
                    if ($e->getCode() != 23000) {
                        error_log("Erro ao adicionar convidado {$convidadoId}: " . $e->getMessage());
                    } else {
                        // Se já existe, tentar atualizar para pendente se estiver recusado
                        $adicionados++;
                    }
                }
            }

            if ($adicionados > 0) {
                // Atualizar status do convite se necessário
                $this->atualizarStatusConvite($conviteId);
            }

            $this->pdo->commit();
            error_log("Convidados adicionados com sucesso. Grupo: {$conviteId}, Adicionados: {$adicionados}");
            return $adicionados;

        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (PDOException $rollbackEx) {
                    error_log('Erro ao fazer rollback: ' . $rollbackEx->getMessage());
                }
            }
            error_log('Erro SQL ao adicionar convidados: ' . $e->getMessage());
            $this->setUltimoErro('Erro ao adicionar convidados', 500);
            return false;
        }
    }

    /**
     * Remove um membro do grupo (apenas líder pode usar)
     * Remove completamente o membro da tabela (DELETE), independente do status
     * 
     * @param int $conviteId ID do convite/grupo
     * @param int $liderId ID do líder (para validação)
     * @param int $membroId ID do membro a ser removido
     * @return bool
     */
    public function removerMembro(int $conviteId, int $liderId, int $membroId): bool
    {
        try {
            $this->ultimoErro = null;

            // Verificar se o grupo existe e se o usuário é o líder
            $sqlCheck = "SELECT id, lider_id FROM desafio_grupo_convites 
                        WHERE id = :convite_id";
            
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute(['convite_id' => $conviteId]);
            $grupo = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$grupo) {
                $this->setUltimoErro('Grupo não encontrado', 404);
                return false;
            }

            // Verificar se é o líder
            if ((int)$grupo['lider_id'] !== $liderId) {
                $this->setUltimoErro('Apenas o líder pode remover membros', 403);
                return false;
            }

            // Não permitir remover o próprio líder
            if ($membroId === $liderId) {
                $this->setUltimoErro('O líder não pode remover a si mesmo. Use a rota de sair do grupo.', 400);
                return false;
            }

            // Verificar se o membro existe no grupo
            $sqlMembro = "SELECT id, status FROM desafio_grupo_membros 
                         WHERE convite_id = :convite_id AND usuario_id = :membro_id";
            $stmtMembro = $this->pdo->prepare($sqlMembro);
            $stmtMembro->execute([
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ]);
            $membro = $stmtMembro->fetch(PDO::FETCH_ASSOC);

            if (!$membro) {
                $this->setUltimoErro('Membro não encontrado no grupo', 404);
                return false;
            }

            $statusMembro = trim($membro['status'] ?? '');

            // Verificar se já há uma transação ativa
            if ($this->pdo->inTransaction()) {
                error_log("Aviso: Tentativa de iniciar transação quando já existe uma ativa");
                $this->pdo->rollBack();
            }

            $this->pdo->beginTransaction();

            // Remover completamente o membro (DELETE), independente do status
            $sql = "DELETE FROM desafio_grupo_membros 
                   WHERE convite_id = :convite_id AND usuario_id = :membro_id";
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'membro_id' => $membroId
            ]);

            if ($resultado) {
                // Atualizar status do convite se necessário
                $this->atualizarStatusConvite($conviteId);
            }

            $this->pdo->commit();
            error_log("Membro removido completamente (DELETE). Grupo: {$conviteId}, Membro: {$membroId}, Status anterior: {$statusMembro}");
            return $resultado;

        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->pdo->rollBack();
                } catch (PDOException $rollbackEx) {
                    error_log('Erro ao fazer rollback: ' . $rollbackEx->getMessage());
                }
            }
            error_log('Erro SQL ao remover membro: ' . $e->getMessage());
            $this->setUltimoErro('Erro ao remover membro', 500);
            return false;
        }
    }

    /**
     * Solicita entrada em um grupo (usuário pede para entrar)
     * 
     * @param int $conviteId ID do convite/grupo
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function solicitarEntrada(int $conviteId, int $usuarioId): bool
    {
        try {
            // Verificar se já existe registro
            $sqlCheck = "SELECT id, status FROM desafio_grupo_membros 
                        WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
            $stmtCheck = $this->pdo->prepare($sqlCheck);
            $stmtCheck->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            $existente = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existente) {
                // Se já existe e está aceito ou pendente, não pode solicitar novamente
                if ($existente['status'] === 'aceito' || $existente['status'] === 'pendente') {
                    return false;
                }
                
                // Se foi recusado ou está solicitado, pode atualizar
                $sql = "UPDATE desafio_grupo_membros 
                        SET status = 'solicitado', data_resposta = NULL, updated_at = NOW()
                        WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
            } else {
                // Criar nova solicitação
                $sql = "INSERT INTO desafio_grupo_membros (convite_id, usuario_id, status) 
                        VALUES (:convite_id, :usuario_id, 'solicitado')";
            }

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

        } catch (PDOException $e) {
            error_log('Erro SQL ao solicitar entrada: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove um membro do grupo (sair)
     * Se for líder, transfere liderança para o próximo membro
     * Se for o último membro, remove o grupo
     * 
     * @param int $conviteId ID do convite/grupo
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function sairDoGrupo(int $conviteId, int $usuarioId): bool
    {
        try {
            $this->pdo->beginTransaction();

            // Verificar se é líder
            $sqlCheckLider = "SELECT lider_id FROM desafio_grupo_convites 
                             WHERE id = :convite_id AND lider_id = :usuario_id";
            $stmtCheckLider = $this->pdo->prepare($sqlCheckLider);
            $stmtCheckLider->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            $ehLider = $stmtCheckLider->fetch() !== false;

            if ($ehLider) {
                // Se é líder, precisa transferir liderança antes de sair
                // Buscar próximo membro aceito mais antigo (ordem de entrada)
                $sqlProximoLider = "SELECT usuario_id FROM desafio_grupo_membros 
                                   WHERE convite_id = :convite_id 
                                   AND usuario_id != :usuario_id 
                                   AND status = 'aceito'
                                   ORDER BY created_at ASC 
                                   LIMIT 1";
                
                $stmtProximoLider = $this->pdo->prepare($sqlProximoLider);
                $stmtProximoLider->execute([
                    'convite_id' => $conviteId,
                    'usuario_id' => $usuarioId
                ]);
                
                $proximoLider = $stmtProximoLider->fetch(PDO::FETCH_ASSOC);

                if ($proximoLider) {
                    // Transferir liderança para o próximo membro
                    $novoLiderId = (int)$proximoLider['usuario_id'];
                    $sqlTransferir = "UPDATE desafio_grupo_convites 
                                     SET lider_id = :novo_lider_id 
                                     WHERE id = :convite_id";
                    $stmtTransferir = $this->pdo->prepare($sqlTransferir);
                    $stmtTransferir->execute([
                        'novo_lider_id' => $novoLiderId,
                        'convite_id' => $conviteId
                    ]);
                } else {
                    // Não há mais membros aceitos além do líder - remover o grupo
                    // Primeiro remover o líder dos membros
                    $sqlRemoverLider = "DELETE FROM desafio_grupo_membros 
                                       WHERE convite_id = :convite_id AND usuario_id = :usuario_id";
                    $stmtRemoverLider = $this->pdo->prepare($sqlRemoverLider);
                    $stmtRemoverLider->execute([
                        'convite_id' => $conviteId,
                        'usuario_id' => $usuarioId
                    ]);

                    // Remover todos os membros pendentes/recusados
                    $sqlRemoverTodos = "DELETE FROM desafio_grupo_membros WHERE convite_id = :convite_id";
                    $stmtRemoverTodos = $this->pdo->prepare($sqlRemoverTodos);
                    $stmtRemoverTodos->execute(['convite_id' => $conviteId]);

                    // Remover o grupo
                    $sqlRemoverGrupo = "DELETE FROM desafio_grupo_convites WHERE id = :convite_id";
                    $stmtRemoverGrupo = $this->pdo->prepare($sqlRemoverGrupo);
                    $stmtRemoverGrupo->execute(['convite_id' => $conviteId]);

                    $this->pdo->commit();
                    return true;
                }
            }

            // Remover membro (líder que transferiu liderança ou membro comum)
            $sql = "DELETE FROM desafio_grupo_membros 
                    WHERE convite_id = :convite_id AND usuario_id = :usuario_id";

            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            if ($resultado) {
                $this->atualizarStatusConvite($conviteId);
            }

            $this->pdo->commit();
            return $resultado;

        } catch (PDOException $e) {
            $this->pdo->rollBack();
            error_log('Erro SQL ao sair do grupo: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lista TODOS os grupos do usuário (líder, membro, pendente, solicitado)
     * Inclui nomes dos integrantes, quantidade total e status de aceitação
     * 
     * @param int $usuarioId ID do usuário
     * @return array
     */
    public function listarTodosGruposUsuario(int $usuarioId): array
    {
        try {
            // Buscar grupos onde o usuário é líder
            $sqlLider = "SELECT 
                        c.id AS convite_id,
                        c.desafio_id,
                        c.lider_id,
                        c.operador_id,
                        c.status AS status_grupo,
                        c.data_expiracao,
                        c.created_at AS data_criacao,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.imagem AS desafio_imagem,
                        d.data_expiracao AS desafio_data_expiracao,
                        d.tipo_quantidade_pessoas,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_membros_aceitos
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    WHERE c.lider_id = :usuario_id";

            // Buscar grupos onde o usuário é membro
            $sqlMembro = "SELECT 
                        c.id AS convite_id,
                        c.desafio_id,
                        c.lider_id,
                        c.operador_id,
                        c.status AS status_grupo,
                        c.data_expiracao,
                        c.created_at AS data_criacao,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.imagem AS desafio_imagem,
                        d.data_expiracao AS desafio_data_expiracao,
                        d.tipo_quantidade_pessoas,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_membros_aceitos
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    INNER JOIN desafio_grupo_membros m ON c.id = m.convite_id
                    WHERE m.usuario_id = :usuario_id";

            // Executar ambas as queries e combinar resultados
            $stmtLider = $this->pdo->prepare($sqlLider);
            $stmtLider->execute(['usuario_id' => $usuarioId]);
            $gruposLider = $stmtLider->fetchAll(PDO::FETCH_ASSOC);

            $stmtMembro = $this->pdo->prepare($sqlMembro);
            $stmtMembro->execute(['usuario_id' => $usuarioId]);
            $gruposMembro = $stmtMembro->fetchAll(PDO::FETCH_ASSOC);

            // Combinar e remover duplicatas
            $todos = [];
            $idsProcessados = [];
            
            foreach ($gruposLider as $grupo) {
                $id = (int)$grupo['convite_id'];
                if (!in_array($id, $idsProcessados)) {
                    $todos[] = $grupo;
                    $idsProcessados[] = $id;
                }
            }
            
            foreach ($gruposMembro as $grupo) {
                $id = (int)$grupo['convite_id'];
                if (!in_array($id, $idsProcessados)) {
                    $todos[] = $grupo;
                    $idsProcessados[] = $id;
                }
            }
            
            // Ordenar por data de criação
            usort($todos, function($a, $b) {
                return strtotime($b['data_criacao']) - strtotime($a['data_criacao']);
            });

            if (empty($todos)) {
                return [];
            }

            $grupos = [];
            foreach ($todos as $grupo) {
                $conviteId = (int)($grupo['convite_id'] ?? 0);
                $liderId = (int)($grupo['lider_id'] ?? 0);
                
                if ($conviteId <= 0) {
                    continue;
                }
                
                // Verificar se é líder
                $ehLider = ($liderId == $usuarioId);
                
                // Buscar status do usuário no grupo
                $sqlStatusMembro = "SELECT status FROM desafio_grupo_membros 
                             WHERE convite_id = :convite_id AND usuario_id = :usuario_id 
                             LIMIT 1";
                $stmtStatusMembro = $this->pdo->prepare($sqlStatusMembro);
                $stmtStatusMembro->execute([
                    'convite_id' => $conviteId,
                    'usuario_id' => $usuarioId
                ]);
                $membroData = $stmtStatusMembro->fetch(PDO::FETCH_ASSOC);
                $statusMembro = $membroData ? trim($membroData['status'] ?? '') : '';
                
                // Definir meu_status
                if ($ehLider) {
                    $grupo['meu_status'] = 'lider';
                } elseif ($statusMembro === 'aceito') {
                    $grupo['meu_status'] = 'membro';
                } elseif ($statusMembro === 'pendente') {
                    $grupo['meu_status'] = 'pendente';
                } elseif ($statusMembro === 'solicitado') {
                    $grupo['meu_status'] = 'solicitado';
                } elseif ($statusMembro === 'recusado') {
                    $grupo['meu_status'] = 'recusado';
                } else {
                    $grupo['meu_status'] = null;
                }
                
                $grupo['aceito'] = $ehLider || ($statusMembro === 'aceito');
                $grupo['sou_lider'] = $ehLider;
                $grupo['status_membro'] = $statusMembro ?: null;
                
                // Buscar integrantes aceitos
                $sqlIntegrantes = "SELECT 
                                    CONCAT(a.nome, ' ', a.apelido) AS nome_completo,
                                    a.id AS usuario_id,
                                    CASE WHEN c.lider_id = a.id THEN 1 ELSE 0 END AS eh_lider
                                  FROM desafio_grupo_membros dm
                                  INNER JOIN aplicacao a ON dm.usuario_id = a.id
                                  INNER JOIN desafio_grupo_convites c ON dm.convite_id = c.id
                                  WHERE dm.convite_id = :convite_id 
                                  AND dm.status = 'aceito'
                                  ORDER BY eh_lider DESC, dm.created_at ASC";
                
                $stmtIntegrantes = $this->pdo->prepare($sqlIntegrantes);
                $stmtIntegrantes->execute(['convite_id' => $conviteId]);
                $integrantes = $stmtIntegrantes->fetchAll(PDO::FETCH_ASSOC);

                $grupo['integrantes'] = array_map(function($integrante) {
                    return $integrante['nome_completo'];
                }, $integrantes);

                $grupo['quantidade_integrantes'] = count($integrantes);
                
                // Adicionar ao array de grupos
                $grupos[] = $grupo;
            }

            return $grupos;

        } catch (PDOException $e) {
            error_log('Erro SQL ao listar todos os grupos do usuário: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Lista grupos do usuário com seu status (líder, membro, pendente)
     * Inclui nomes dos integrantes e quantidade total
     * Retorna apenas grupos onde o usuário é líder ou membro aceito
     * 
     * @param int $usuarioId ID do usuário
     * @return array
     */
    public function listarGruposUsuario(int $usuarioId): array
    {
        try {
            $sql = "SELECT 
                        c.id AS convite_id,
                        c.desafio_id,
                        c.lider_id,
                        c.operador_id,
                        c.status AS status_grupo,
                        c.data_expiracao,
                        c.created_at AS data_criacao,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.imagem AS desafio_imagem,
                        d.data_expiracao AS desafio_data_expiracao,
                        d.tipo_quantidade_pessoas,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        CASE 
                            WHEN c.lider_id = :usuario_id THEN 'lider'
                            WHEN m.status = 'aceito' THEN 'membro'
                            WHEN m.status = 'pendente' THEN 'pendente'
                            WHEN m.status = 'solicitado' THEN 'solicitado'
                            ELSE NULL
                        END AS meu_status,
                        m.status AS status_membro,
                        m.data_resposta,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_membros_aceitos
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    LEFT JOIN desafio_grupo_membros m ON c.id = m.convite_id AND m.usuario_id = :usuario_id
                    WHERE (c.lider_id = :usuario_id OR (m.usuario_id = :usuario_id AND m.status = 'aceito'))
                    ORDER BY c.created_at DESC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['usuario_id' => $usuarioId]);

            $grupos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Para cada grupo, buscar integrantes e adicionar informações
            foreach ($grupos as &$grupo) {
                $conviteId = (int)$grupo['convite_id'];
                
                // Buscar todos os integrantes aceitos (incluindo líder)
                $sqlIntegrantes = "SELECT 
                                    CONCAT(a.nome, ' ', a.apelido) AS nome_completo,
                                    a.id AS usuario_id,
                                    CASE WHEN c.lider_id = a.id THEN 1 ELSE 0 END AS eh_lider
                                  FROM desafio_grupo_membros dm
                                  INNER JOIN aplicacao a ON dm.usuario_id = a.id
                                  INNER JOIN desafio_grupo_convites c ON dm.convite_id = c.id
                                  WHERE dm.convite_id = :convite_id 
                                  AND dm.status = 'aceito'
                                  ORDER BY eh_lider DESC, dm.created_at ASC";
                
                $stmtIntegrantes = $this->pdo->prepare($sqlIntegrantes);
                $stmtIntegrantes->execute(['convite_id' => $conviteId]);
                $integrantes = $stmtIntegrantes->fetchAll(PDO::FETCH_ASSOC);

                // Adicionar lista de nomes dos integrantes
                $grupo['integrantes'] = array_map(function($integrante) {
                    return $integrante['nome_completo'];
                }, $integrantes);

                // Contar total de integrantes (incluindo líder)
                $grupo['quantidade_integrantes'] = count($integrantes);

                // Indicação explícita se o usuário autenticado é o líder
                $grupo['sou_lider'] = (($grupo['meu_status'] ?? '') === 'lider');
            }

            return $grupos;

        } catch (PDOException $e) {
            error_log('Erro SQL ao listar grupos do usuário: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca um convite por ID
     * 
     * @param int $conviteId ID do convite
     * @return array|false
     */
    public function buscarConvite(int $conviteId): array|false
    {
        try {
            $sql = "SELECT 
                        c.*,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.imagem AS desafio_imagem,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        l.email AS lider_email
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    WHERE c.id = :convite_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['convite_id' => $conviteId]);
            $convite = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($convite) {
                $convite['membros'] = $this->buscarMembros($conviteId);
            }

            return $convite ?: false;

        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar convite: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca o status do usuário em um grupo
     * 
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário
     * @return string|null Status do membro ou null se não encontrado
     */
    public function buscarStatusMembro(int $conviteId, int $usuarioId): ?string
    {
        try {
            $sql = "SELECT status FROM desafio_grupo_membros 
                   WHERE convite_id = :convite_id AND usuario_id = :usuario_id 
                   LIMIT 1";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            return $resultado ? trim($resultado['status'] ?? '') : null;
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar status do membro: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Cancela uma solicitação ou convite pendente: altera status para 'recusado' (mantém o registro).
     * Usado quando o convidado recusa/sai ou quando o líder rejeita o convite/solicitação.
     *
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário (membro pendente ou solicitado)
     * @return bool
     */
    public function cancelarSolicitacao(int $conviteId, int $usuarioId): bool
    {
        try {
            $sql = "UPDATE desafio_grupo_membros 
                    SET status = 'recusado', data_resposta = NOW(), updated_at = NOW()
                    WHERE convite_id = :convite_id 
                    AND usuario_id = :usuario_id 
                    AND status IN ('pendente', 'solicitado')";
            $stmt = $this->pdo->prepare($sql);
            $resultado = $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);
            
            if ($resultado) {
                $this->atualizarStatusConvite($conviteId);
            }
            
            return $resultado;
        } catch (PDOException $e) {
            error_log('Erro SQL ao cancelar solicitação: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca membros de um grupo
     * 
     * @param int $conviteId ID do convite
     * @return array
     */
    public function buscarMembros(int $conviteId): array
    {
        try {
            $sql = "SELECT 
                        m.*,
                        CONCAT(a.nome, ' ', a.apelido) AS usuario_nome,
                        a.email AS usuario_email,
                        CASE WHEN c.lider_id = a.id THEN 1 ELSE 0 END AS eh_lider
                    FROM desafio_grupo_membros m
                    INNER JOIN aplicacao a ON m.usuario_id = a.id
                    INNER JOIN desafio_grupo_convites c ON m.convite_id = c.id
                    WHERE m.convite_id = :convite_id
                    ORDER BY eh_lider DESC, m.status ASC, a.nome ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['convite_id' => $conviteId]);

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar membros: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Busca o convite_id do grupo do usuário para um desafio específico
     * Retorna o convite_id se o usuário estiver em apenas um grupo do desafio
     * 
     * @param int $desafioId ID do desafio
     * @param int $usuarioId ID do usuário
     * @return int|false ID do convite ou false se não encontrar ou houver múltiplos
     */
    public function buscarConviteIdPorDesafio(int $desafioId, int $usuarioId): int|false
    {
        try {
            // Buscar grupos onde o usuário é líder ou membro
            $sql = "SELECT DISTINCT c.id AS convite_id
                    FROM desafio_grupo_convites c
                    WHERE c.desafio_id = :desafio_id 
                      AND (c.lider_id = :usuario_id 
                           OR EXISTS (
                               SELECT 1 FROM desafio_grupo_membros m 
                               WHERE m.convite_id = c.id AND m.usuario_id = :usuario_id
                           ))
                    ORDER BY c.created_at DESC";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'desafio_id' => $desafioId,
                'usuario_id' => $usuarioId
            ]);
            
            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Se não encontrou nenhum grupo
            if (empty($resultados)) {
                return false;
            }
            
            // Se encontrou apenas um grupo, retornar
            if (count($resultados) === 1) {
                return (int)$resultados[0]['convite_id'];
            }
            
            // Se encontrou múltiplos grupos, retornar o mais recente (primeiro da lista)
            return (int)$resultados[0]['convite_id'];
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar convite por desafio: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca o convite_id do grupo onde o usuário é LÍDER para um desafio específico
     * 
     * @param int $desafioId ID do desafio
     * @param int $liderId ID do líder
     * @return int|false ID do convite ou false se não encontrar
     */
    public function buscarConviteIdPorDesafioComoLider(int $desafioId, int $liderId): int|false
    {
        try {
            // Buscar grupos onde o usuário é especificamente o LÍDER
            $sql = "SELECT id AS convite_id
                    FROM desafio_grupo_convites 
                    WHERE desafio_id = :desafio_id 
                      AND lider_id = :lider_id
                    ORDER BY created_at DESC
                    LIMIT 1";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'desafio_id' => $desafioId,
                'lider_id' => $liderId
            ]);
            
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($resultado) {
                return (int)$resultado['convite_id'];
            }
            
            return false;
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar convite por desafio como líder: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verifica se um usuário é membro de um grupo
     * 
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário
     * @return bool
     */
    public function isMembro(int $conviteId, int $usuarioId): bool
    {
        try {
            // Verificar se é líder
            $sqlLider = "SELECT id FROM desafio_grupo_convites 
                        WHERE id = :convite_id AND lider_id = :usuario_id";
            $stmtLider = $this->pdo->prepare($sqlLider);
            $stmtLider->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            if ($stmtLider->fetch()) {
                return true;
            }

            // Verificar se é membro aceito
            $sql = "SELECT id FROM desafio_grupo_membros 
                    WHERE convite_id = :convite_id 
                    AND usuario_id = :usuario_id 
                    AND status = 'aceito'";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'convite_id' => $conviteId,
                'usuario_id' => $usuarioId
            ]);

            return $stmt->fetch() !== false;

        } catch (PDOException $e) {
            error_log('Erro SQL ao verificar membro: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Busca detalhes completos do grupo com membros formatados e estatísticas
     * 
     * @param int $conviteId ID do convite
     * @param int $usuarioId ID do usuário autenticado
     * @return array|false
     */
    public function buscarDetalhesGrupoComMembros(int $conviteId, int $usuarioId): array|false
    {
        try {
            // Buscar dados do grupo
            $sql = "SELECT 
                        c.id AS convite_id,
                        c.desafio_id,
                        c.lider_id,
                        c.operador_id,
                        c.status AS status_grupo,
                        c.data_expiracao,
                        c.created_at AS data_criacao,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.descricao AS desafio_descricao,
                        d.imagem AS desafio_imagem,
                        d.data_expiracao AS desafio_data_expiracao,
                        d.tipo_quantidade_pessoas,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_membros_aceitos
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    WHERE c.id = :convite_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['convite_id' => $conviteId]);
            $grupo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$grupo) {
                return false;
            }

            // Verificar se usuário tem acesso
            $ehLider = ($grupo['lider_id'] == $usuarioId);
            $statusMembro = $this->buscarStatusMembro($conviteId, $usuarioId);
            
            if (!$ehLider && empty($statusMembro)) {
                return false; // Sem acesso
            }

            // Calcular quantidades
            $necessario = $this->quantidadeNecessariaPorTipo($grupo['tipo_quantidade_pessoas'] ?? null);
            $totalAceitos = (int)($grupo['total_membros_aceitos'] ?? 0);
            $vagasDisponiveis = max(0, $necessario - $totalAceitos);

            // Definir meu_status
            $meuStatus = null;
            if ($ehLider) {
                $meuStatus = 'lider';
            } elseif ($statusMembro === 'aceito') {
                $meuStatus = 'membro';
            } elseif ($statusMembro === 'pendente') {
                $meuStatus = 'pendente';
            } elseif ($statusMembro === 'solicitado') {
                $meuStatus = 'solicitado';
            }

            // Buscar TODOS os membros (incluindo líder)
            // Primeiro buscar o líder
            $liderId = (int)$grupo['lider_id'];
            $sqlLider = "SELECT 
                            c.lider_id AS usuario_id,
                            CONCAT(a.nome, ' ', a.apelido) AS nome,
                            'aceito' AS status_membro,
                            c.created_at AS created_at,
                            c.created_at AS data_resposta
                         FROM desafio_grupo_convites c
                         INNER JOIN aplicacao a ON c.lider_id = a.id
                         WHERE c.id = :convite_id";
            $stmtLider = $this->pdo->prepare($sqlLider);
            $stmtLider->execute(['convite_id' => $conviteId]);
            $lider = $stmtLider->fetch(PDO::FETCH_ASSOC);

            // Buscar outros membros
            $sqlMembros = "SELECT 
                            m.usuario_id,
                            m.status AS status_membro,
                            m.created_at,
                            m.data_resposta,
                            CONCAT(a.nome, ' ', a.apelido) AS nome
                          FROM desafio_grupo_membros m
                          INNER JOIN aplicacao a ON m.usuario_id = a.id
                          WHERE m.convite_id = :convite_id
                          ORDER BY m.status ASC, m.created_at ASC";

            $stmtMembros = $this->pdo->prepare($sqlMembros);
            $stmtMembros->execute(['convite_id' => $conviteId]);
            $membrosRaw = $stmtMembros->fetchAll(PDO::FETCH_ASSOC);

            // Processar membros
            $membros = [];
            
            // Adicionar líder primeiro (apenas se não for o usuário autenticado)
            if ($lider && (int)$lider['usuario_id'] != $usuarioId) {
                $membros[] = $this->formatarMembro($lider, $meuStatus, true);
            }

            // Adicionar outros membros (excluindo líder e o próprio usuário autenticado)
            foreach ($membrosRaw as $membroRaw) {
                $membroUserId = (int)($membroRaw['usuario_id'] ?? 0);
                
                // Pular se for o líder (já foi processado acima)
                if ($membroUserId == $grupo['lider_id']) {
                    continue;
                }
                
                // Pular se for o próprio usuário autenticado
                if ($membroUserId == $usuarioId) {
                    continue;
                }

                $membros[] = $this->formatarMembro($membroRaw, $meuStatus, false);
            }

            // Estatísticas
            $totalPendentes = 0;
            foreach ($membros as $m) {
                if (in_array($m['status_membro'], ['pendente', 'solicitado'])) {
                    $totalPendentes++;
                }
            }

            // Montar resposta
            $resultado = [
                'grupo' => [
                    'convite_id' => (int)$grupo['convite_id'],
                    'desafio_id' => (int)$grupo['desafio_id'],
                    'desafio_nome' => $grupo['desafio_nome'] ?? '',
                    'desafio_subtitulo' => $grupo['desafio_subtitulo'] ?? '',
                    'desafio_descricao' => $grupo['desafio_descricao'] ?? '',
                    'desafio_imagem' => $grupo['desafio_imagem'] ?? '',
                    'desafio_data_expiracao' => $grupo['desafio_data_expiracao'] ?? null,
                    'tipo_quantidade_pessoas' => $grupo['tipo_quantidade_pessoas'] ?? null,
                    'status_grupo' => $grupo['status_grupo'] ?? 'pendente',
                    'data_criacao' => $grupo['data_criacao'] ?? null,
                    'data_expiracao' => $grupo['data_expiracao'] ?? null,
                    'lider_id' => (int)$grupo['lider_id'],
                    'lider_nome' => $grupo['lider_nome'] ?? '',
                    'operador_id' => (int)($grupo['operador_id'] ?? 0),
                    'quantidade_integrantes' => $totalAceitos,
                    'quantidade_necessaria' => $necessario,
                    'total_membros_aceitos' => $totalAceitos,
                    'meu_status' => $meuStatus,
                    'aceito' => $ehLider || ($statusMembro === 'aceito')
                ],
                'membros' => $membros,
                'estatisticas' => [
                    'total_membros' => $totalAceitos,
                    'total_pendentes' => $totalPendentes,
                    'total_aceitos' => $totalAceitos,
                    'vagas_disponiveis' => $vagasDisponiveis,
                    'esta_completo' => ($vagasDisponiveis === 0)
                ]
            ];

            return $resultado;

        } catch (PDOException $e) {
            error_log('Erro SQL ao buscar detalhes do grupo: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Formata um membro com role, status (ação) e dados relevantes
     * 
     * @param array $membro Dados do membro
     * @param string|null $meuStatus Status do usuário autenticado
     * @param bool $isLider Se é o líder
     * @return array
     */
    private function formatarMembro(array $membro, ?string $meuStatus, bool $isLider): array
    {
        $statusMembro = trim($membro['status_membro'] ?? '');
        $usuarioId = (int)($membro['usuario_id'] ?? 0);
        
        // Determinar role
        $role = 'Membro';
        if (in_array($statusMembro, ['pendente', 'solicitado', 'recusado'])) {
            $role = 'Pendente';
        }
        
        // Determinar status (ação)
        $status = null;
        if ($statusMembro === 'aceito' && !$isLider) {
            $status = 'remover'; // Membro aceito, pode remover
        } elseif ($statusMembro === 'pendente' && $meuStatus === 'lider') {
            $status = 'aceitar'; // Líder pode aceitar convite pendente
        } elseif ($statusMembro === 'solicitado') {
            $status = 'convite'; // Convite enviado, aguardando resposta
        }
        
        // Montar dados do membro
        $membroFormatado = [
            'usuario_id' => $usuarioId,
            'nome' => $membro['nome'] ?? '',
            'role' => $role,
            'status' => $status,
            'status_membro' => $statusMembro ?: 'aceito',
            'is_lider' => $isLider
        ];
        
        // Adicionar datas relevantes
        if ($statusMembro === 'aceito') {
            $membroFormatado['data_entrada'] = $membro['data_resposta'] ?? $membro['created_at'] ?? null;
        } elseif ($statusMembro === 'solicitado') {
            $membroFormatado['data_solicitacao'] = $membro['created_at'] ?? null;
        } elseif ($statusMembro === 'pendente') {
            $membroFormatado['data_convite'] = $membro['created_at'] ?? null;
        }
        
        return $membroFormatado;
    }

    /**
     * Retorna quantidade necessária de membros conforme tipo do desafio
     */
    private function quantidadeNecessariaPorTipo(?string $tipoQuantidadePessoas): int
    {
        if (!$tipoQuantidadePessoas) {
            return 1;
        }
        switch ($tipoQuantidadePessoas) {
            case 'Grupo_2': return 2;
            case 'Grupo_3': return 3;
            case 'Grupo_4': return 4;
            case 'Grupo_5': return 5;
            default: return 1;
        }
    }

    /**
     * Lista equipes formadas de um desafio específico:
     * - Grupos onde o usuário é líder ou membro (sempre)
     * - Grupos de outros com vagas disponíveis (para poder solicitar entrada)
     * 
     * @param int $desafioId ID do desafio
     * @param int $usuarioId ID do usuário
     * @return array|false Array de grupos ou false se não houver grupos
     */
    public function listarGruposPorDesafio(int $desafioId, int $usuarioId): array|false
    {
        try {
            // Buscar todos os grupos do desafio
            $sql = "SELECT 
                        c.id AS convite_id,
                        c.desafio_id,
                        c.lider_id,
                        c.operador_id,
                        c.status AS status_grupo,
                        c.data_expiracao,
                        c.created_at AS data_criacao,
                        d.nome AS desafio_nome,
                        d.subtitulo AS desafio_subtitulo,
                        d.imagem AS desafio_imagem,
                        d.data_expiracao AS desafio_data_expiracao,
                        d.tipo_quantidade_pessoas,
                        CONCAT(l.nome, ' ', l.apelido) AS lider_nome,
                        (SELECT COUNT(*) FROM desafio_grupo_membros WHERE convite_id = c.id AND status = 'aceito') AS total_membros_aceitos
                    FROM desafio_grupo_convites c
                    INNER JOIN desafio d ON c.desafio_id = d.id
                    LEFT JOIN aplicacao l ON c.lider_id = l.id
                    WHERE c.desafio_id = :desafio_id
                    ORDER BY c.created_at DESC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['desafio_id' => $desafioId]);
            $todos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($todos)) {
                return false;
            }

            $grupos = [];
            foreach ($todos as $grupo) {
                $conviteId = (int)($grupo['convite_id'] ?? 0);
                $liderId = (int)($grupo['lider_id'] ?? 0);
                
                if ($conviteId <= 0) {
                    continue;
                }
                
                // Verificar se é líder
                $ehLider = ($liderId == $usuarioId);
                
                // Buscar status do usuário no grupo diretamente
                $sqlMembro = "SELECT status FROM desafio_grupo_membros 
                             WHERE convite_id = :convite_id AND usuario_id = :usuario_id 
                             LIMIT 1";
                $stmtMembro = $this->pdo->prepare($sqlMembro);
                $stmtMembro->execute([
                    'convite_id' => $conviteId,
                    'usuario_id' => $usuarioId
                ]);
                $membroData = $stmtMembro->fetch(PDO::FETCH_ASSOC);
                $statusMembro = $membroData ? trim($membroData['status'] ?? '') : '';
                
                // Verificar se está no grupo
                $estouNoGrupo = $ehLider || in_array($statusMembro, ['aceito', 'pendente', 'solicitado'], true);
                
                // Calcular vagas
                $necessario = $this->quantidadeNecessariaPorTipo($grupo['tipo_quantidade_pessoas'] ?? null);
                $totalAceitos = (int)($grupo['total_membros_aceitos'] ?? 0);
                $vagasDisponiveis = max(0, $necessario - $totalAceitos);
                $temVaga = $vagasDisponiveis > 0;
                
                // Incluir se: é líder OU está no grupo OU tem vaga
                if (!$ehLider && !$estouNoGrupo && !$temVaga) {
                    continue;
                }
                
                // Definir meu_status
                if ($ehLider) {
                    $grupo['meu_status'] = 'lider';
                } elseif ($statusMembro === 'aceito') {
                    $grupo['meu_status'] = 'membro';
                } elseif ($statusMembro === 'pendente') {
                    $grupo['meu_status'] = 'pendente';
                } elseif ($statusMembro === 'solicitado') {
                    $grupo['meu_status'] = 'solicitado';
                } elseif ($temVaga) {
                    $grupo['meu_status'] = 'disponivel';
                }
                
                $grupo['aceito'] = $ehLider || ($statusMembro === 'aceito');
                $grupo['sou_lider'] = $ehLider;
                $grupo['posso_solicitar_entrada'] = !$estouNoGrupo && $temVaga;
                $grupo['vagas_disponiveis'] = $vagasDisponiveis;
                $grupo['tem_vaga'] = $temVaga;
                $grupo['quantidade_necessaria'] = $necessario;

                // Buscar integrantes aceitos
                $sqlIntegrantes = "SELECT 
                                    CONCAT(a.nome, ' ', a.apelido) AS nome_completo,
                                    a.id AS usuario_id,
                                    CASE WHEN c.lider_id = a.id THEN 1 ELSE 0 END AS eh_lider
                                  FROM desafio_grupo_membros dm
                                  INNER JOIN aplicacao a ON dm.usuario_id = a.id
                                  INNER JOIN desafio_grupo_convites c ON dm.convite_id = c.id
                                  WHERE dm.convite_id = :convite_id 
                                  AND dm.status = 'aceito'
                                  ORDER BY eh_lider DESC, dm.created_at ASC";

                $stmtIntegrantes = $this->pdo->prepare($sqlIntegrantes);
                $stmtIntegrantes->execute(['convite_id' => $conviteId]);
                $integrantes = $stmtIntegrantes->fetchAll(PDO::FETCH_ASSOC);

                $grupo['integrantes'] = array_map(function ($i) {
                    return $i['nome_completo'];
                }, $integrantes);
                $grupo['quantidade_integrantes'] = count($integrantes);

                $grupos[] = $grupo;
            }

            if (empty($grupos)) {
                return false;
            }

            return $grupos;

        } catch (PDOException $e) {
            error_log('Erro SQL ao listar grupos por desafio: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Atualiza o status geral do convite baseado nos status dos membros
     * 
     * @param int $conviteId ID do convite
     * @return void
     */
    private function atualizarStatusConvite(int $conviteId): void
    {
        try {
            // Contar membros aceitos
            $sqlCount = "SELECT COUNT(*) as total FROM desafio_grupo_membros 
                        WHERE convite_id = :convite_id AND status = 'aceito'";
            $stmtCount = $this->pdo->prepare($sqlCount);
            $stmtCount->execute(['convite_id' => $conviteId]);
            $totalAceitos = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            // Buscar tipo de quantidade de pessoas do desafio
            $sqlDesafio = "SELECT d.tipo_quantidade_pessoas 
                          FROM desafio_grupo_convites c
                          INNER JOIN desafio d ON c.desafio_id = d.id
                          WHERE c.id = :convite_id";
            $stmtDesafio = $this->pdo->prepare($sqlDesafio);
            $stmtDesafio->execute(['convite_id' => $conviteId]);
            $desafio = $stmtDesafio->fetch(PDO::FETCH_ASSOC);

            // Determinar quantidade necessária baseado no tipo
            $necessario = 1; // Individual
            if ($desafio) {
                switch ($desafio['tipo_quantidade_pessoas']) {
                    case 'Grupo_2': $necessario = 2; break;
                    case 'Grupo_3': $necessario = 3; break;
                    case 'Grupo_4': $necessario = 4; break;
                    case 'Grupo_5': $necessario = 5; break;
                }
            }

            // Atualizar status do convite
            $status = 'pendente';
            if ($totalAceitos >= $necessario) {
                $status = 'ativo';
            }

            $sqlUpdate = "UPDATE desafio_grupo_convites SET status = :status WHERE id = :convite_id";
            $stmtUpdate = $this->pdo->prepare($sqlUpdate);
            $stmtUpdate->execute([
                'status' => $status,
                'convite_id' => $conviteId
            ]);

        } catch (PDOException $e) {
            error_log('Erro ao atualizar status do convite: ' . $e->getMessage());
        }
    }
}
