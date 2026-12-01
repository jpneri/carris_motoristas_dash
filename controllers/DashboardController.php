<?php
/**
 * Controller do Dashboard
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class DashboardController extends BaseController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca estatísticas do dashboard
     */
    private function buscarEstatisticas(): array
    {
        $stats = [];

        // 1. Utilizadores Ativos
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM aplicacao 
                    WHERE status = 'ativo' AND excluido_em IS NULL";
            $stmt = $this->pdo->query($sql);
            $stats['utilizadores_ativos'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
        } catch (Exception $e) {
            error_log('Erro ao buscar utilizadores ativos: ' . $e->getMessage());
            $stats['utilizadores_ativos'] = 0;
        }

        // 2. Recompensas (gráfico de rosca)
        try {
            $sql = "SELECT 
                        COUNT(CASE WHEN status = 'retirada' THEN 1 END) as completas,
                        COUNT(CASE WHEN status = 'disponivel' THEN 1 END) as aguardando,
                        COUNT(CASE WHEN status = 'pendente' THEN 1 END) as pendentes
                    FROM trocas 
                    WHERE deleted_at IS NULL";
            $stmt = $this->pdo->query($sql);
            $recompensas = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['recompensas'] = [
                'completas' => (int)($recompensas['completas'] ?? 0),
                'aguardando' => (int)($recompensas['aguardando'] ?? 0),
                'pendentes' => (int)($recompensas['pendentes'] ?? 0)
            ];
        } catch (Exception $e) {
            error_log('Erro ao buscar estatísticas de recompensas: ' . $e->getMessage());
            $stats['recompensas'] = ['completas' => 0, 'aguardando' => 0, 'pendentes' => 0];
        }

        // 3. Economia Total
        try {
            $sql = "SELECT COALESCE(SUM(valor_final), 0) as total_economia 
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')";
            $stmt = $this->pdo->query($sql);
            $economia = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['economia_total'] = (float)($economia['total_economia'] ?? 0);
        } catch (Exception $e) {
            error_log('Erro ao buscar economia total: ' . $e->getMessage());
            $stats['economia_total'] = 0;
        }

        // 4. Interações em Aberto
        try {
            $sql = "SELECT 
                        COUNT(CASE WHEN status IN ('pendente', 'incompleto') THEN 1 END) as abertas,
                        COUNT(*) as total
                    FROM feedback_respostas";
            $stmt = $this->pdo->query($sql);
            $interacoes = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['interacoes'] = [
                'abertas' => (int)($interacoes['abertas'] ?? 0),
                'total' => (int)($interacoes['total'] ?? 0)
            ];
        } catch (Exception $e) {
            error_log('Erro ao buscar interações: ' . $e->getMessage());
            $stats['interacoes'] = ['abertas' => 0, 'total' => 0];
        }

        // 5. Recompensas Disponíveis
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM recompensas 
                    WHERE excluido = 0 
                    AND status = 'publicado' 
                    AND (quantidade_estoque > 0 OR quantidade_estoque = -1)";
            $stmt = $this->pdo->query($sql);
            $stats['recompensas_disponiveis'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
        } catch (Exception $e) {
            error_log('Erro ao buscar recompensas disponíveis: ' . $e->getMessage());
            $stats['recompensas_disponiveis'] = 0;
        }

        // 6. Trocas Realizadas
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')";
            $stmt = $this->pdo->query($sql);
            $stats['trocas_realizadas'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
        } catch (Exception $e) {
            error_log('Erro ao buscar trocas realizadas: ' . $e->getMessage());
            $stats['trocas_realizadas'] = 0;
        }

        // 7. Economia Real
        try {
            $sql = "SELECT COALESCE(SUM(valor_final), 0) as total_economia 
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')";
            $stmt = $this->pdo->query($sql);
            $economia = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['economia_real'] = (float)($economia['total_economia'] ?? 0);
        } catch (Exception $e) {
            error_log('Erro ao buscar economia real: ' . $e->getMessage());
            $stats['economia_real'] = 0;
        }

        return $stats;
    }

    /**
     * Busca dados para os gráficos mensais
     */
    private function buscarDadosGraficos(): array
    {
        $dados = [];

        // 1. Trocas Iniciadas por mês (últimos 12 meses do ano atual)
        try {
            $anoAtual = (int)date('Y');
            $sql = "SELECT 
                        MONTH(created_at) as mes,
                        COUNT(*) as total
                    FROM trocas 
                    WHERE deleted_at IS NULL
                    AND YEAR(created_at) = :ano
                    GROUP BY MONTH(created_at)
                    ORDER BY mes ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['ano' => $anoAtual]);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Criar array com 12 meses (preencher com 0 se não houver dados)
            $trocasPorMes = array_fill(0, 12, 0);
            foreach ($trocas as $troca) {
                $mes = (int)$troca['mes'] - 1; // 0-11 para array (Jan=0, Dec=11)
                if ($mes >= 0 && $mes < 12) {
                    $trocasPorMes[$mes] = (int)$troca['total'];
                }
            }
            $dados['trocas_iniciadas'] = $trocasPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar trocas iniciadas: ' . $e->getMessage());
            $dados['trocas_iniciadas'] = array_fill(0, 12, 0);
        }

        // 2. Utilizadores Cadastrados por mês (últimos 12 meses do ano atual)
        try {
            $anoAtual = (int)date('Y');
            $sql = "SELECT 
                        MONTH(criado_em) as mes,
                        COUNT(*) as total
                    FROM aplicacao 
                    WHERE excluido_em IS NULL
                    AND YEAR(criado_em) = :ano
                    GROUP BY MONTH(criado_em)
                    ORDER BY mes ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['ano' => $anoAtual]);
            $cadastrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $cadastradosPorMes = array_fill(0, 12, 0);
            foreach ($cadastrados as $cad) {
                $mes = (int)$cad['mes'] - 1;
                if ($mes >= 0 && $mes < 12) {
                    $cadastradosPorMes[$mes] = (int)$cad['total'];
                }
            }
            $dados['utilizadores_cadastrados'] = $cadastradosPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar utilizadores cadastrados: ' . $e->getMessage());
            $dados['utilizadores_cadastrados'] = array_fill(0, 12, 0);
        }

        // 3. Utilizadores Ativos por mês (últimos 12 meses)
        // Considerando "ativo" como usuário que teve alguma atividade (troca, feedback, quiz) no mês
        try {
            // Verificar quais tabelas existem
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at as data_atividade FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL";
            }
            
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at as data_atividade FROM feedback_respostas";
            }
            
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at as data_atividade FROM quiz_respostas";
            }
            
            if (empty($tabelas)) {
                // Se nenhuma tabela existir, usar apenas trocas como fallback
                $tabelas[] = "SELECT usuario_id, created_at as data_atividade FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL";
            }
            
            $anoAtual = (int)date('Y');
            $sql = "SELECT 
                        MONTH(data_atividade) as mes,
                        COUNT(DISTINCT usuario_id) as total
                    FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                    WHERE YEAR(data_atividade) = :ano
                    GROUP BY MONTH(data_atividade)
                    ORDER BY mes ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['ano' => $anoAtual]);
            $ativos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $ativosPorMes = array_fill(0, 12, 0);
            foreach ($ativos as $ativo) {
                $mes = (int)$ativo['mes'] - 1;
                if ($mes >= 0 && $mes < 12) {
                    $ativosPorMes[$mes] = (int)$ativo['total'];
                }
            }
            $dados['utilizadores_ativos_mes'] = $ativosPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar utilizadores ativos por mês: ' . $e->getMessage());
            $dados['utilizadores_ativos_mes'] = array_fill(0, 12, 0);
        }

        // 4. Aulas Assistidas (total de horas)
        try {
            $sql = "SELECT COALESCE(SUM(tempo_assistido), 0) / 3600 as total_horas
                    FROM formacao_aula_progresso 
                    WHERE assistida = 1";
            $stmt = $this->pdo->query($sql);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $dados['aulas_assistidas_horas'] = round((float)($result['total_horas'] ?? 0), 0);
        } catch (Exception $e) {
            error_log('Erro ao buscar aulas assistidas: ' . $e->getMessage());
            $dados['aulas_assistidas_horas'] = 0;
        }

        return $dados;
    }

    /**
     * Busca dados de engajamento por utilizador
     */
    private function buscarEngajamentoUtilizadores(int $pagina = 1, int $porPagina = 5): array
    {
        try {
            $offset = ($pagina - 1) * $porPagina;

            // Contar total
            $sqlCount = "SELECT COUNT(DISTINCT a.id) as total
                        FROM aplicacao a
                        WHERE a.excluido_em IS NULL";
            $stmtCount = $this->pdo->query($sqlCount);
            $total = (int)$stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            // Buscar dados
            $sql = "SELECT 
                        a.id,
                        CONCAT(a.nome, ' ', a.apelido) as nome,
                        a.email,
                        COALESCE(COUNT(DISTINCT t.id), 0) as trocas_realizadas,
                        COALESCE(COUNT(DISTINCT fr.id), 0) as interacoes_concluidas,
                        o.nome as operador_nome
                    FROM aplicacao a
                    LEFT JOIN trocas t ON t.usuario_id = a.id AND t.deleted_at IS NULL
                    LEFT JOIN feedback_respostas fr ON fr.usuario_id = a.id AND fr.status = 'concluido'
                    LEFT JOIN operadores o ON o.id = a.operador_id
                    WHERE a.excluido_em IS NULL
                    GROUP BY a.id, a.nome, a.apelido, a.email, o.nome
                    ORDER BY trocas_realizadas DESC, interacoes_concluidas DESC, a.id ASC
                    LIMIT :limit OFFSET :offset";

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':limit', $porPagina, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $totalPaginas = (int)ceil($total / $porPagina);

            return [
                'dados' => $dados,
                'total' => $total,
                'pagina' => $pagina,
                'total_paginas' => $totalPaginas,
                'por_pagina' => $porPagina
            ];
        } catch (Exception $e) {
            error_log('Erro ao buscar engajamento: ' . $e->getMessage());
            return [
                'dados' => [],
                'total' => 0,
                'pagina' => 1,
                'total_paginas' => 0,
                'por_pagina' => $porPagina
            ];
        }
    }

    /**
     * Exibe a página principal do dashboard
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        $estatisticas = $this->buscarEstatisticas();
        $graficos = $this->buscarDadosGraficos();
        
        $queryParams = $request->getQueryParams();
        $paginaEngajamento = (int)($queryParams['pagina_engajamento'] ?? 1);
        $engajamento = $this->buscarEngajamentoUtilizadores($paginaEngajamento, 5);

        // Adicionar aulas assistidas às estatísticas
        $estatisticas['aulas_assistidas_horas'] = $graficos['aulas_assistidas_horas'];

        // Buscar dados para gráfico pequeno de utilizadores ativos (últimos 7 dias)
        $estatisticas['utilizadores_ativos_7dias'] = $this->buscarUtilizadoresAtivos7Dias();
        
        // Buscar dados para gráfico pequeno de economia (últimos 7 dias)
        $estatisticas['economia_7dias'] = $this->buscarEconomia7Dias();

        return $this->render($response, 'index.twig', [
            'title' => 'Dashboard - Carris',
            'estatisticas' => $estatisticas,
            'graficos' => $graficos,
            'engajamento' => $engajamento
        ]);
    }

    /**
     * Busca utilizadores ativos dos últimos 7 dias para o gráfico pequeno
     */
    private function buscarUtilizadoresAtivos7Dias(): array
    {
        try {
            // Verificar quais tabelas existem
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM feedback_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM quiz_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            
            if (empty($tabelas)) {
                // Se nenhuma tabela existir, retornar array vazio
                return array_fill(0, 7, 0);
            }
            
            // Buscar utilizadores ativos por dia (últimos 7 dias)
            $sql = "SELECT 
                        DATE(created_at) as data,
                        COUNT(DISTINCT usuario_id) as total
                    FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                    GROUP BY DATE(created_at)
                    ORDER BY data ASC";
            
            $stmt = $this->pdo->query($sql);
            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Criar array com 7 dias (preencher com 0 se não houver dados)
            $utilizadoresPorDia = array_fill(0, 7, 0);
            
            // Preencher com os dados reais
            foreach ($dados as $item) {
                $data = new DateTime($item['data']);
                $hoje = new DateTime();
                $hoje->setTime(0, 0, 0);
                $data->setTime(0, 0, 0);
                $diferenca = $hoje->diff($data)->days;
                
                // Se a diferença for de 0 a 6 dias, adicionar ao array
                if ($diferenca >= 0 && $diferenca < 7) {
                    $indice = 6 - $diferenca; // Mais recente no final
                    if ($indice >= 0 && $indice < 7) {
                        $utilizadoresPorDia[$indice] = (int)$item['total'];
                    }
                }
            }
            
            return $utilizadoresPorDia;
        } catch (Exception $e) {
            error_log('Erro ao buscar utilizadores ativos 7 dias: ' . $e->getMessage());
            // Retornar array com valores padrão
            return array_fill(0, 7, 0);
        }
    }

    /**
     * Busca economia dos últimos 7 dias para o gráfico pequeno
     */
    private function buscarEconomia7Dias(): array
    {
        try {
            // Buscar economia total por dia (últimos 7 dias)
            $sql = "SELECT 
                        DATE(created_at) as data,
                        COALESCE(SUM(valor_final), 0) as total_economia
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')
                    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                    GROUP BY DATE(created_at)
                    ORDER BY data ASC";
            
            $stmt = $this->pdo->query($sql);
            $dados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Criar array com 7 dias (preencher com 0 se não houver dados)
            $economiaPorDia = array_fill(0, 7, 0);
            
            // Preencher com os dados reais
            foreach ($dados as $item) {
                $data = new DateTime($item['data']);
                $hoje = new DateTime();
                $hoje->setTime(0, 0, 0);
                $data->setTime(0, 0, 0);
                $diferenca = $hoje->diff($data)->days;
                
                // Se a diferença for de 0 a 6 dias, adicionar ao array
                if ($diferenca >= 0 && $diferenca < 7) {
                    $indice = 6 - $diferenca; // Mais recente no final
                    if ($indice >= 0 && $indice < 7) {
                        $economiaPorDia[$indice] = (float)$item['total_economia'];
                    }
                }
            }
            
            return $economiaPorDia;
        } catch (Exception $e) {
            error_log('Erro ao buscar economia 7 dias: ' . $e->getMessage());
            // Retornar array com valores padrão
            return array_fill(0, 7, 0);
        }
    }

    /**
     * Retorna dados do gráfico por período (AJAX)
     */
    public function graficos($request, $response, $args)
    {
        $queryParams = $request->getQueryParams();
        $periodo = $queryParams['periodo'] ?? 'anual';
        
        try {
            $dados = [];
            
            switch ($periodo) {
                case 'semanal':
                    $dados = $this->buscarDadosSemanal();
                    $dados['estatisticas'] = $this->buscarEstatisticasPorPeriodo('semanal');
                    break;
                case 'mensal':
                    $dados = $this->buscarDadosMensal();
                    $dados['estatisticas'] = $this->buscarEstatisticasPorPeriodo('mensal');
                    break;
                case 'todos':
                    $dados = $this->buscarDadosTodos();
                    $dados['estatisticas'] = $this->buscarEstatisticasPorPeriodo('todos');
                    break;
                case 'anual':
                default:
                    $dados = $this->buscarDadosAnual();
                    $dados['estatisticas'] = $this->buscarEstatisticasPorPeriodo('anual');
                    break;
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'dados' => $dados
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao buscar dados do gráfico: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar dados'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca dados semanais (últimos 7 dias)
     */
    private function buscarDadosSemanal(): array
    {
        $resultado = [];
        
        // Trocas Iniciadas - últimos 7 dias
        try {
            $sql = "SELECT 
                        DATE(created_at) as data,
                        COUNT(*) as total
                    FROM trocas 
                    WHERE deleted_at IS NULL
                    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                    GROUP BY DATE(created_at)
                    ORDER BY data ASC";
            $stmt = $this->pdo->query($sql);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $trocasPorDia = array_fill(0, 7, 0);
            $diasSemana = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
            
            foreach ($trocas as $troca) {
                $data = new DateTime($troca['data']);
                $hoje = new DateTime();
                $diferenca = $hoje->diff($data)->days;
                if ($diferenca >= 0 && $diferenca < 7) {
                    $indice = 6 - $diferenca;
                    if ($indice >= 0 && $indice < 7) {
                        $trocasPorDia[$indice] = (int)$troca['total'];
                    }
                }
            }
            $resultado['trocas_iniciadas'] = $trocasPorDia;
            $resultado['labels'] = $diasSemana;
        } catch (Exception $e) {
            error_log('Erro ao buscar trocas semanais: ' . $e->getMessage());
            $resultado['trocas_iniciadas'] = array_fill(0, 7, 0);
            $resultado['labels'] = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
        }

        // Utilizadores Cadastrados - últimos 7 dias
        try {
            $sql = "SELECT 
                        DATE(criado_em) as data,
                        COUNT(*) as total
                    FROM aplicacao 
                    WHERE excluido_em IS NULL
                    AND criado_em >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                    GROUP BY DATE(criado_em)
                    ORDER BY data ASC";
            $stmt = $this->pdo->query($sql);
            $cadastrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $cadastradosPorDia = array_fill(0, 7, 0);
            foreach ($cadastrados as $cad) {
                $data = new DateTime($cad['data']);
                $hoje = new DateTime();
                $diferenca = $hoje->diff($data)->days;
                if ($diferenca >= 0 && $diferenca < 7) {
                    $indice = 6 - $diferenca;
                    if ($indice >= 0 && $indice < 7) {
                        $cadastradosPorDia[$indice] = (int)$cad['total'];
                    }
                }
            }
            $resultado['utilizadores_cadastrados'] = $cadastradosPorDia;
        } catch (Exception $e) {
            error_log('Erro ao buscar cadastrados semanais: ' . $e->getMessage());
            $resultado['utilizadores_cadastrados'] = array_fill(0, 7, 0);
        }

        // Utilizadores Ativos - últimos 7 dias
        try {
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM feedback_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM quiz_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            }
            
            if (!empty($tabelas)) {
                $sql = "SELECT 
                            DATE(created_at) as data,
                            COUNT(DISTINCT usuario_id) as total
                        FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                        GROUP BY DATE(created_at)
                        ORDER BY data ASC";
                $stmt = $this->pdo->query($sql);
                $ativos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $ativosPorDia = array_fill(0, 7, 0);
                foreach ($ativos as $ativo) {
                    $data = new DateTime($ativo['data']);
                    $hoje = new DateTime();
                    $diferenca = $hoje->diff($data)->days;
                    if ($diferenca >= 0 && $diferenca < 7) {
                        $indice = 6 - $diferenca;
                        if ($indice >= 0 && $indice < 7) {
                            $ativosPorDia[$indice] = (int)$ativo['total'];
                        }
                    }
                }
                $resultado['utilizadores_ativos_mes'] = $ativosPorDia;
            } else {
                $resultado['utilizadores_ativos_mes'] = array_fill(0, 7, 0);
            }
        } catch (Exception $e) {
            error_log('Erro ao buscar ativos semanais: ' . $e->getMessage());
            $resultado['utilizadores_ativos_mes'] = array_fill(0, 7, 0);
        }

        return $resultado;
    }

    /**
     * Busca dados mensais (últimos 12 meses)
     */
    private function buscarDadosMensal(): array
    {
        $resultado = [];
        $meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dec'];
        
        // Trocas Iniciadas - últimos 12 meses
        try {
            $sql = "SELECT 
                        MONTH(created_at) as mes,
                        YEAR(created_at) as ano,
                        COUNT(*) as total
                    FROM trocas 
                    WHERE deleted_at IS NULL
                    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                    GROUP BY YEAR(created_at), MONTH(created_at)
                    ORDER BY ano ASC, mes ASC";
            $stmt = $this->pdo->query($sql);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $trocasPorMes = array_fill(0, 12, 0);
            $hoje = new DateTime();
            for ($i = 0; $i < 12; $i++) {
                $dataRef = clone $hoje;
                $dataRef->modify("-" . (11 - $i) . " months");
                
                foreach ($trocas as $troca) {
                    if ((int)$troca['ano'] == (int)$dataRef->format('Y') && (int)$troca['mes'] == (int)$dataRef->format('n')) {
                        $trocasPorMes[$i] = (int)$troca['total'];
                        break;
                    }
                }
            }
            $resultado['trocas_iniciadas'] = $trocasPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar trocas mensais: ' . $e->getMessage());
            $resultado['trocas_iniciadas'] = array_fill(0, 12, 0);
        }

        // Utilizadores Cadastrados - últimos 12 meses
        try {
            $sql = "SELECT 
                        MONTH(criado_em) as mes,
                        YEAR(criado_em) as ano,
                        COUNT(*) as total
                    FROM aplicacao 
                    WHERE excluido_em IS NULL
                    AND criado_em >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                    GROUP BY YEAR(criado_em), MONTH(criado_em)
                    ORDER BY ano ASC, mes ASC";
            $stmt = $this->pdo->query($sql);
            $cadastrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $cadastradosPorMes = array_fill(0, 12, 0);
            $hoje = new DateTime();
            for ($i = 0; $i < 12; $i++) {
                $dataRef = clone $hoje;
                $dataRef->modify("-" . (11 - $i) . " months");
                
                foreach ($cadastrados as $cad) {
                    if ((int)$cad['ano'] == (int)$dataRef->format('Y') && (int)$cad['mes'] == (int)$dataRef->format('n')) {
                        $cadastradosPorMes[$i] = (int)$cad['total'];
                        break;
                    }
                }
            }
            $resultado['utilizadores_cadastrados'] = $cadastradosPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar cadastrados mensais: ' . $e->getMessage());
            $resultado['utilizadores_cadastrados'] = array_fill(0, 12, 0);
        }

        // Utilizadores Ativos - últimos 12 meses
        try {
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
            }
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM feedback_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
            }
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM quiz_respostas WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
            }
            
            if (!empty($tabelas)) {
                $sql = "SELECT 
                            MONTH(created_at) as mes,
                            YEAR(created_at) as ano,
                            COUNT(DISTINCT usuario_id) as total
                        FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                        GROUP BY YEAR(created_at), MONTH(created_at)
                        ORDER BY ano ASC, mes ASC";
                $stmt = $this->pdo->query($sql);
                $ativos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $ativosPorMes = array_fill(0, 12, 0);
                $hoje = new DateTime();
                for ($i = 0; $i < 12; $i++) {
                    $dataRef = clone $hoje;
                    $dataRef->modify("-" . (11 - $i) . " months");
                    
                    foreach ($ativos as $ativo) {
                        if ((int)$ativo['ano'] == (int)$dataRef->format('Y') && (int)$ativo['mes'] == (int)$dataRef->format('n')) {
                            $ativosPorMes[$i] = (int)$ativo['total'];
                            break;
                        }
                    }
                }
                $resultado['utilizadores_ativos_mes'] = $ativosPorMes;
            } else {
                $resultado['utilizadores_ativos_mes'] = array_fill(0, 12, 0);
            }
        } catch (Exception $e) {
            error_log('Erro ao buscar ativos mensais: ' . $e->getMessage());
            $resultado['utilizadores_ativos_mes'] = array_fill(0, 12, 0);
        }

        $resultado['labels'] = $meses;

        return $resultado;
    }

    /**
     * Busca dados anuais (ano atual por mês)
     */
    private function buscarDadosAnual(): array
    {
        // Reutilizar lógica do método buscarDadosGraficos
        $dados = [];
        $anoAtual = (int)date('Y');
        
        // Trocas
        try {
            $sql = "SELECT MONTH(created_at) as mes, COUNT(*) as total
                    FROM trocas WHERE deleted_at IS NULL AND YEAR(created_at) = :ano
                    GROUP BY MONTH(created_at) ORDER BY mes ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['ano' => $anoAtual]);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $trocasPorMes = array_fill(0, 12, 0);
            foreach ($trocas as $troca) {
                $mes = (int)$troca['mes'] - 1;
                if ($mes >= 0 && $mes < 12) {
                    $trocasPorMes[$mes] = (int)$troca['total'];
                }
            }
            $dados['trocas_iniciadas'] = $trocasPorMes;
        } catch (Exception $e) {
            $dados['trocas_iniciadas'] = array_fill(0, 12, 0);
        }

        // Utilizadores Cadastrados - ano atual
        try {
            $anoAtual = (int)date('Y');
            $sql = "SELECT 
                        MONTH(criado_em) as mes,
                        COUNT(*) as total
                    FROM aplicacao 
                    WHERE excluido_em IS NULL
                    AND YEAR(criado_em) = :ano
                    GROUP BY MONTH(criado_em)
                    ORDER BY mes ASC";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['ano' => $anoAtual]);
            $cadastrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $cadastradosPorMes = array_fill(0, 12, 0);
            foreach ($cadastrados as $cad) {
                $mes = (int)$cad['mes'] - 1;
                if ($mes >= 0 && $mes < 12) {
                    $cadastradosPorMes[$mes] = (int)$cad['total'];
                }
            }
            $dados['utilizadores_cadastrados'] = $cadastradosPorMes;
        } catch (Exception $e) {
            error_log('Erro ao buscar cadastrados anuais: ' . $e->getMessage());
            $dados['utilizadores_cadastrados'] = array_fill(0, 12, 0);
        }

        // Utilizadores Ativos - ano atual
        try {
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL";
            }
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM feedback_respostas";
            }
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM quiz_respostas";
            }
            
            if (!empty($tabelas)) {
                $anoAtual = (int)date('Y');
                $sql = "SELECT 
                            MONTH(created_at) as mes,
                            COUNT(DISTINCT usuario_id) as total
                        FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                        WHERE YEAR(created_at) = :ano
                        GROUP BY MONTH(created_at)
                        ORDER BY mes ASC";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute(['ano' => $anoAtual]);
                $ativos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $ativosPorMes = array_fill(0, 12, 0);
                foreach ($ativos as $ativo) {
                    $mes = (int)$ativo['mes'] - 1;
                    if ($mes >= 0 && $mes < 12) {
                        $ativosPorMes[$mes] = (int)$ativo['total'];
                    }
                }
                $dados['utilizadores_ativos_mes'] = $ativosPorMes;
            } else {
                $dados['utilizadores_ativos_mes'] = array_fill(0, 12, 0);
            }
        } catch (Exception $e) {
            error_log('Erro ao buscar ativos anuais: ' . $e->getMessage());
            $dados['utilizadores_ativos_mes'] = array_fill(0, 12, 0);
        }

        $dados['labels'] = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dec'];

        return $dados;
    }

    /**
     * Busca dados de todos os períodos (agrupado por ano)
     */
    private function buscarDadosTodos(): array
    {
        $resultado = [];
        
        try {
            $sql = "SELECT DISTINCT YEAR(created_at) as ano FROM trocas WHERE deleted_at IS NULL ORDER BY ano ASC";
            $stmt = $this->pdo->query($sql);
            $anos = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($anos)) {
                $anos = [(int)date('Y')];
            }
            
            $sql = "SELECT YEAR(created_at) as ano, COUNT(*) as total
                    FROM trocas WHERE deleted_at IS NULL
                    GROUP BY YEAR(created_at) ORDER BY ano ASC";
            $stmt = $this->pdo->query($sql);
            $trocas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $trocasPorAno = [];
            $labelsAnos = [];
            foreach ($anos as $ano) {
                $labelsAnos[] = (string)$ano;
                $total = 0;
                foreach ($trocas as $troca) {
                    if ((int)$troca['ano'] == $ano) {
                        $total = (int)$troca['total'];
                        break;
                    }
                }
                $trocasPorAno[] = $total;
            }
            $resultado['trocas_iniciadas'] = $trocasPorAno;
            $resultado['labels'] = $labelsAnos;
        } catch (Exception $e) {
            $resultado['trocas_iniciadas'] = [0];
            $resultado['labels'] = [(string)date('Y')];
        }

        // Utilizadores Cadastrados - por ano
        try {
            $sql = "SELECT DISTINCT YEAR(criado_em) as ano FROM aplicacao WHERE excluido_em IS NULL ORDER BY ano ASC";
            $stmt = $this->pdo->query($sql);
            $anos = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (empty($anos)) {
                $anos = [(int)date('Y')];
            }
            
            $sql = "SELECT 
                        YEAR(criado_em) as ano,
                        COUNT(*) as total
                    FROM aplicacao 
                    WHERE excluido_em IS NULL
                    GROUP BY YEAR(criado_em)
                    ORDER BY ano ASC";
            $stmt = $this->pdo->query($sql);
            $cadastrados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $cadastradosPorAno = [];
            foreach ($anos as $ano) {
                $total = 0;
                foreach ($cadastrados as $cad) {
                    if ((int)$cad['ano'] == $ano) {
                        $total = (int)$cad['total'];
                        break;
                    }
                }
                $cadastradosPorAno[] = $total;
            }
            $resultado['utilizadores_cadastrados'] = $cadastradosPorAno;
        } catch (Exception $e) {
            error_log('Erro ao buscar cadastrados todos: ' . $e->getMessage());
            $resultado['utilizadores_cadastrados'] = array_fill(0, count($resultado['labels']), 0);
        }

        // Utilizadores Ativos - por ano
        try {
            $tabelas = [];
            $checkTrocas = $this->pdo->query("SHOW TABLES LIKE 'trocas'");
            if ($checkTrocas->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM trocas WHERE deleted_at IS NULL AND usuario_id IS NOT NULL";
            }
            $checkFeedback = $this->pdo->query("SHOW TABLES LIKE 'feedback_respostas'");
            if ($checkFeedback->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM feedback_respostas";
            }
            $checkQuiz = $this->pdo->query("SHOW TABLES LIKE 'quiz_respostas'");
            if ($checkQuiz->rowCount() > 0) {
                $tabelas[] = "SELECT usuario_id, created_at FROM quiz_respostas";
            }
            
            if (!empty($tabelas)) {
                $sql = "SELECT DISTINCT YEAR(created_at) as ano FROM (" . implode(" UNION ", $tabelas) . ") as atividades ORDER BY ano ASC";
                $stmt = $this->pdo->query($sql);
                $anos = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                if (empty($anos)) {
                    $anos = [(int)date('Y')];
                }
                
                $sql = "SELECT 
                            YEAR(created_at) as ano,
                            COUNT(DISTINCT usuario_id) as total
                        FROM (" . implode(" UNION ", $tabelas) . ") as atividades
                        GROUP BY YEAR(created_at)
                        ORDER BY ano ASC";
                $stmt = $this->pdo->query($sql);
                $ativos = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $ativosPorAno = [];
                foreach ($anos as $ano) {
                    $total = 0;
                    foreach ($ativos as $ativo) {
                        if ((int)$ativo['ano'] == $ano) {
                            $total = (int)$ativo['total'];
                            break;
                        }
                    }
                    $ativosPorAno[] = $total;
                }
                $resultado['utilizadores_ativos_mes'] = $ativosPorAno;
            } else {
                $resultado['utilizadores_ativos_mes'] = array_fill(0, count($resultado['labels']), 0);
            }
        } catch (Exception $e) {
            error_log('Erro ao buscar ativos todos: ' . $e->getMessage());
            $resultado['utilizadores_ativos_mes'] = array_fill(0, count($resultado['labels']), 0);
        }

        return $resultado;
    }

    /**
     * Busca estatísticas do footer por período
     */
    private function buscarEstatisticasPorPeriodo(string $periodo): array
    {
        $stats = [];
        
        // Recompensas Disponíveis - não depende de período (sempre total)
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM recompensas 
                    WHERE excluido = 0 
                    AND status = 'publicado' 
                    AND (quantidade_estoque > 0 OR quantidade_estoque = -1)";
            $stmt = $this->pdo->query($sql);
            $stats['recompensas_disponiveis'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
        } catch (Exception $e) {
            $stats['recompensas_disponiveis'] = 0;
        }
        
        // Trocas Realizadas - filtrar por período
        try {
            $sql = "SELECT COUNT(*) as total 
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')";
            
            // Adicionar filtro de data conforme período
            switch ($periodo) {
                case 'semanal':
                    $sql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                    break;
                case 'mensal':
                    $sql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
                    break;
                case 'anual':
                    $sql .= " AND YEAR(created_at) = YEAR(CURDATE())";
                    break;
                case 'todos':
                    // Sem filtro adicional
                    break;
            }
            
            $stmt = $this->pdo->query($sql);
            $stats['trocas_realizadas'] = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];
        } catch (Exception $e) {
            $stats['trocas_realizadas'] = 0;
        }
        
        // Economia Real - filtrar por período
        try {
            $sql = "SELECT COALESCE(SUM(valor_final), 0) as total_economia 
                    FROM trocas 
                    WHERE deleted_at IS NULL 
                    AND status IN ('retirada', 'disponivel', 'confirmada')";
            
            // Adicionar filtro de data conforme período
            switch ($periodo) {
                case 'semanal':
                    $sql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                    break;
                case 'mensal':
                    $sql .= " AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
                    break;
                case 'anual':
                    $sql .= " AND YEAR(created_at) = YEAR(CURDATE())";
                    break;
                case 'todos':
                    // Sem filtro adicional
                    break;
            }
            
            $stmt = $this->pdo->query($sql);
            $economia = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['economia_real'] = (float)($economia['total_economia'] ?? 0);
        } catch (Exception $e) {
            $stats['economia_real'] = 0;
        }
        
        // Aulas Assistidas - filtrar por período
        try {
            $sql = "SELECT COALESCE(SUM(tempo_assistido), 0) / 3600 as total_horas
                    FROM formacao_aula_progresso 
                    WHERE assistida = 1";
            
            // Adicionar filtro de data conforme período
            switch ($periodo) {
                case 'semanal':
                    $sql .= " AND updated_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                    break;
                case 'mensal':
                    $sql .= " AND updated_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
                    break;
                case 'anual':
                    $sql .= " AND YEAR(updated_at) = YEAR(CURDATE())";
                    break;
                case 'todos':
                    // Sem filtro adicional
                    break;
            }
            
            $stmt = $this->pdo->query($sql);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $stats['aulas_assistidas_horas'] = round((float)($result['total_horas'] ?? 0), 0);
        } catch (Exception $e) {
            $stats['aulas_assistidas_horas'] = 0;
        }
        
        return $stats;
    }

    /**
     * Exibe a página alternativa do dashboard
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function dashboard($request, $response, $args)
    {
        return $this->render($response, 'dashboard.twig', [
            'title' => 'Dashboard - Carris'
        ]);
    }
}

