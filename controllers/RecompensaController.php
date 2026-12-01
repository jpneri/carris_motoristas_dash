<?php
/**
 * Controller de Recompensas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/Recompensa.php';
require_once __DIR__ . '/../models/CategoriaRecompensa.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/UrlHelper.php';

class RecompensaController extends BaseController
{
    /**
     * Exibe a página de recompensas
     */
    public function index($request, $response, $args)
    {
        $recompensaModel = new Recompensa();
        
        // Obter parâmetros de filtro e paginação
        $queryParams = $request->getQueryParams();
        $pagina = (int)($queryParams['pagina'] ?? 1);
        $porPagina = (int)($queryParams['por_pagina'] ?? 10);
        
        $filtros = [
            'nome' => $queryParams['nome'] ?? '',
            'tipo' => $queryParams['tipo'] ?? '',
            'categoria_id' => $queryParams['categoria_id'] ?? '',
            'status' => $queryParams['status'] ?? '',
            'data_criacao' => $queryParams['data_criacao'] ?? ''
        ];
        
        // Converter data de dd/mm/yyyy para yyyy-mm-dd se necessário
        if (!empty($filtros['data_criacao'])) {
            $dataConvertida = $this->converterDataParaBanco($filtros['data_criacao']);
            if ($dataConvertida) {
                $filtros['data_criacao'] = $dataConvertida;
            }
        }
        
        // Remover filtros vazios
        $filtros = array_filter($filtros, function($value) {
            return $value !== '';
        });
        
        // Filtrar por operadora se for Admin Operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            if (!empty($operadoresIds)) {
                $filtros['operadores_ids'] = $operadoresIds;
            }
        }
        
        $resultado = $recompensaModel->listar($filtros, $pagina, $porPagina);
        
        // Filtrar operadores_configurados para admin-operador (só pode ver seus próprios operadores)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        // Buscar categorias ativas
        require_once __DIR__ . '/../models/CategoriaRecompensa.php';
        $categoriaModel = new CategoriaRecompensa();
        $categorias = $categoriaModel->listarAtivas();
        
        // Reverter data para exibição no filtro (yyyy-mm-dd -> dd/mm/yyyy)
        $filtrosExibicao = $filtros;
        if (!empty($filtrosExibicao['data_criacao'])) {
            $filtrosExibicao['data_criacao'] = $this->converterDataParaExibicao($filtrosExibicao['data_criacao']);
        }
        
        return $this->render($response, 'recompensa.twig', [
            'title' => 'Recompensas - Carris',
            'recompensas' => $resultado['dados'],
            'operadores_configurados' => $operadoresConfigurados,
            'categorias' => $categorias,
            'paginacao' => [
                'total' => $resultado['total'],
                'pagina' => $resultado['pagina'],
                'total_paginas' => $resultado['total_paginas'],
                'por_pagina' => $resultado['por_pagina']
            ],
            'filtros' => $filtrosExibicao
        ]);
    }

    /**
     * Exibe a página de detalhes da recompensa
     */
    public function detail($request, $response, $args)
    {
        $id = (int)($args['id'] ?? 0);
        
        if ($id <= 0) {
            // Redirecionar para listagem se ID inválido
            return $response->withHeader('Location', '/recompensa')->withStatus(302);
        }
        
        $recompensaModel = new Recompensa();
        $recompensa = $recompensaModel->buscarPorId($id);
        
        if (!$recompensa) {
            // Redirecionar para listagem se recompensa não encontrada
            return $response->withHeader('Location', '/recompensa')->withStatus(302);
        }
        
        // Validação: OPERADOR ADMIN só pode ver recompensas dos seus próprios operadores
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            if (!PermissionMiddleware::podeGerenciarRecompensa($id)) {
                // Redirecionar para listagem se não tiver permissão
                return $response->withHeader('Location', '/recompensa')->withStatus(302);
            }
        }
        
        // Buscar estatísticas de trocas
        $pdo = getDatabase();
        
        // Estatísticas de trocas
        $sqlEstatisticas = "SELECT 
            COUNT(*) as total_trocas,
            SUM(CASE WHEN status = 'confirmada' THEN 1 ELSE 0 END) as confirmadas,
            SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END) as pendentes,
            SUM(CASE WHEN status = 'disponivel' THEN 1 ELSE 0 END) as disponiveis
            FROM trocas 
            WHERE recompensa_id = :id AND deleted_at IS NULL";
        
        $stmtEstatisticas = $pdo->prepare($sqlEstatisticas);
        $stmtEstatisticas->execute([':id' => $id]);
        $estatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);
        
        // Calcular dias ativo e dias para expirar
        $diasAtivo = 0;
        $diasParaExpirar = 0;
        $statusAtivo = 'inativo';
        
        if ($recompensa['criado_em']) {
            $dataCriacao = new DateTime($recompensa['criado_em']);
            $hoje = new DateTime();
            $diasAtivo = $hoje->diff($dataCriacao)->days;
        }
        
        if ($recompensa['data_expiracao']) {
            $dataExpiracao = new DateTime($recompensa['data_expiracao']);
            $hoje = new DateTime();
            $diasParaExpirar = $hoje->diff($dataExpiracao)->days;
            
            if ($dataExpiracao > $hoje) {
                $statusAtivo = 'ativo';
            } else {
                $statusAtivo = 'expirado';
            }
        }
        
        // Buscar operadores para exibição
        $operadoresNomes = [];
        if (!empty($recompensa['operadores_ids']) && is_array($recompensa['operadores_ids'])) {
            $placeholders = implode(',', array_fill(0, count($recompensa['operadores_ids']), '?'));
            $sqlOperadores = "SELECT id, nome FROM operadores WHERE id IN ($placeholders) AND ativo = 1";
            $stmtOperadores = $pdo->prepare($sqlOperadores);
            $stmtOperadores->execute($recompensa['operadores_ids']);
            $operadores = $stmtOperadores->fetchAll(PDO::FETCH_ASSOC);
            $operadoresNomes = array_column($operadores, 'nome');
        }
        
        // Filtrar operadores_configurados para admin-operador (só pode ver seus próprios operadores)
        $operadoresConfigurados = $this->getOperadoresConfigurados();
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
            $operadoresIds = $_SESSION['operadores_ids'] ?? [];
            $operadoresConfigurados = array_filter($operadoresConfigurados, function($operador) use ($operadoresIds) {
                return in_array((int)$operador['id'], $operadoresIds);
            });
            $operadoresConfigurados = array_values($operadoresConfigurados);
        }
        
        // Buscar categorias ativas para o formulário de edição
        require_once __DIR__ . '/../models/CategoriaRecompensa.php';
        $categoriaModel = new CategoriaRecompensa();
        $categorias = $categoriaModel->listarAtivas();
        
        return $this->render($response, 'recompensa_detail.twig', [
            'title' => 'Detalhes da Recompensa - Carris',
            'recompensa' => $recompensa,
            'estatisticas' => $estatisticas ?: [
                'total_trocas' => 0,
                'confirmadas' => 0,
                'pendentes' => 0,
                'disponiveis' => 0
            ],
            'dias_ativo' => $diasAtivo,
            'dias_para_expirar' => $diasParaExpirar,
            'status_ativo' => $statusAtivo,
            'operadores_nomes' => $operadoresNomes,
            'operadores_configurados' => $operadoresConfigurados,
            'categorias' => $categorias
        ]);
    }

    /**
     * Cria uma nova recompensa (POST)
     */
    public function store($request, $response, $args)
    {
        try {
            // Tentar pegar dados de múltiplas fontes
            $dados = [];
            
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Processar upload de imagem como arquivo
            $imagemCaminho = null;
            $uploadedFiles = $request->getUploadedFiles();
            
            if (!empty($uploadedFiles['imagem'])) {
                try {
                    $imagemCaminho = $this->processarUploadImagem($uploadedFiles['imagem']);
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Validação de campos obrigatórios
            $camposObrigatorios = [
                'nome', 'tipo', 'categoria_id', 'descricao', 'instrucoes',
                'quantidade_estoque', 'valor_real', 'prazo_retirada_dias',
                'custo_recompensa', 'moeda_tipo', 'data_expiracao'
            ];
            
            $camposVazios = [];
            foreach ($camposObrigatorios as $campo) {
                if (!isset($dados[$campo]) || ($dados[$campo] !== '0' && $dados[$campo] !== 0 && empty($dados[$campo]))) {
                    $camposVazios[] = $campo;
                }
            }
            
            if (!empty($camposVazios)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Campos obrigatórios não preenchidos: ' . implode(', ', $camposVazios)
                ]));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar formato de data
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido. Use dd/mm/yyyy'
                    ], JSON_UNESCAPED_UNICODE));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Processar operadores
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(explode(',', $dados['operadores']), 'is_numeric'));
                } elseif (is_array($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                }
            }
            
            // Validação: OPERADOR ADMIN só pode criar recompensa para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                
                // Validar todos os operadores fornecidos
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode criar recompensa para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $recompensaModel = new Recompensa();
            $id = $recompensaModel->criar([
                'nome' => trim($dados['nome']),
                'tipo' => $dados['tipo'],
                'categoria_id' => (int)$dados['categoria_id'],
                'descricao' => trim($dados['descricao']),
                'instrucoes' => trim($dados['instrucoes']),
                'imagem_caminho' => $imagemCaminho,
                'quantidade_estoque' => (int)$dados['quantidade_estoque'],
                'valor_real' => (float)$dados['valor_real'],
                'moeda_valor' => $dados['moeda_valor'] ?? 'EUR',
                'prazo_retirada_dias' => (int)$dados['prazo_retirada_dias'],
                'custo_recompensa' => (int)$dados['custo_recompensa'],
                'moeda_tipo' => $dados['moeda_tipo'],
                'data_expiracao' => $dados['data_expiracao'],
                'status' => 'rascunho', // Status padrão sempre rascunho
                'operadores' => $operadores
            ]);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Recompensa criada com sucesso',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (PDOException $e) {
            error_log('Erro SQL ao criar recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro no banco de dados ao criar recompensa'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao criar recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao criar recompensa: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca uma recompensa por ID (GET/JSON)
     */
    public function show($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            $recompensaModel = new Recompensa();
            $recompensa = $recompensaModel->buscarPorId($id);
            
            if (!$recompensa) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $recompensa
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar recompensa'
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma recompensa existente (POST)
     */
    public function update($request, $response, $args)
    {
        try {
            $id = (int)$args['id'];
            
            $dados = [];
            if (!empty($_POST)) {
                $dados = $_POST;
            } elseif ($request->getParsedBody()) {
                $parsedBody = $request->getParsedBody();
                if (is_array($parsedBody) && !empty($parsedBody)) {
                    $dados = $parsedBody;
                }
            }
            
            if (empty($dados)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhum dado recebido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $recompensaModel = new Recompensa();
            
            // Buscar recompensa atual
            $recompensaAtual = $recompensaModel->buscarPorId($id);
            if (!$recompensaAtual) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Processar nova imagem se houver
            $uploadedFiles = $request->getUploadedFiles();
            if (!empty($uploadedFiles['imagem'])) {
                try {
                    // Deletar imagem antiga se existir
                    if (!empty($recompensaAtual['imagem_caminho'])) {
                        $this->deletarImagem($recompensaAtual['imagem_caminho']);
                    }
                    
                    $dados['imagem_caminho'] = $this->processarUploadImagem($uploadedFiles['imagem']);
                } catch (Exception $e) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Erro ao processar imagem: ' . $e->getMessage()
                    ]));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Validar data se fornecida
            if (!empty($dados['data_expiracao'])) {
                $dataExpiracao = $this->validarData($dados['data_expiracao']);
                if (!$dataExpiracao) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Formato de data inválido'
                    ], JSON_UNESCAPED_UNICODE));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                $dados['data_expiracao'] = $dataExpiracao;
            }
            
            // Processar operadores
            $operadores = [];
            if (isset($dados['operadores'])) {
                if (is_string($dados['operadores']) && trim($dados['operadores']) !== '') {
                    $operadores = array_map('intval', array_filter(explode(',', $dados['operadores']), 'is_numeric'));
                } elseif (is_array($dados['operadores'])) {
                    $operadores = array_map('intval', array_filter($dados['operadores'], 'is_numeric'));
                }
            }
            
            // Validação: OPERADOR ADMIN só pode editar recompensa para seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                // Verificar se pode gerenciar esta recompensa
                if (!PermissionMiddleware::podeGerenciarRecompensa($id)) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para editar esta recompensa'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
                
                // Validar todos os operadores fornecidos
                $operadoresIds = $_SESSION['operadores_ids'] ?? [];
                foreach ($operadores as $operadorId) {
                    if (!in_array($operadorId, $operadoresIds)) {
                        $response->getBody()->write(json_encode([
                            'success' => false,
                            'message' => 'Você só pode editar recompensa para seus próprios operadores'
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                        return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
            
            $dados['operadores'] = $operadores;
            
            // Atualizar recompensa
            $sucesso = $recompensaModel->atualizar($id, $dados);
            
            if (!$sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar recompensa'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Recompensa atualizada com sucesso'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao atualizar recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar recompensa: ' . $e->getMessage()
            ]));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Exclui uma recompensa (DELETE/POST)
     */
    public function delete($request, $response, $args)
    {
        try {
            $id = (int)($args['id'] ?? 0);
            
            if ($id <= 0) {
                error_log('ID inválido para exclusão: ' . $id);
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'ID inválido'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('Tentando excluir recompensa ID: ' . $id);
            
            $recompensaModel = new Recompensa();
            
            // Buscar recompensa antes de excluir para verificar se existe e deletar imagem
            $recompensa = $recompensaModel->buscarPorId($id);
            if (!$recompensa) {
                error_log('Recompensa não encontrada para exclusão: ' . $id);
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('Recompensa encontrada. Nome: ' . ($recompensa['nome'] ?? 'N/A'));
            
            // Validação: OPERADOR ADMIN só pode excluir recompensas dos seus próprios operadores
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            if (PermissionMiddleware::isAdminOperador() && !PermissionMiddleware::isSuperAdmin()) {
                if (!PermissionMiddleware::podeGerenciarRecompensa($id)) {
                    error_log('Tentativa de exclusão não autorizada - Recompensa ID: ' . $id);
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Você não tem permissão para excluir esta recompensa'
                    ], JSON_UNESCAPED_UNICODE));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Deletar imagem do sistema de arquivos se existir
            if (!empty($recompensa['imagem_caminho'])) {
                $this->deletarImagem($recompensa['imagem_caminho']);
            }
            
            // Fazer soft delete
            $sucesso = $recompensaModel->excluir($id);
            
            error_log('Resultado da exclusão: ' . ($sucesso ? 'SUCESSO' : 'FALHA'));
            
            if (!$sucesso) {
                error_log('Falha ao excluir recompensa ID: ' . $id);
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao excluir recompensa'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('Recompensa excluída com sucesso ID: ' . $id);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'message' => 'Recompensa excluída com sucesso'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao excluir recompensa: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao excluir recompensa: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Valida e converte formato de data
     */
    private function validarData(string $data): string|false
    {
        $data = trim($data);
        
        // Formato dd/mm/yyyy
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $matches)) {
            $dia = (int)$matches[1];
            $mes = (int)$matches[2];
            $ano = (int)$matches[3];
            
            if (checkdate($mes, $dia, $ano)) {
                return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
            }
        }
        
        // Formato yyyy-mm-dd
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $matches)) {
            $ano = (int)$matches[1];
            $mes = (int)$matches[2];
            $dia = (int)$matches[3];
            
            if (checkdate($mes, $dia, $ano)) {
                return $data;
            }
        }
        
        return false;
    }

    /**
     * Processa upload de imagem e salva como arquivo
     * Retorna o caminho relativo da imagem
     */
    private function processarUploadImagem($uploadedFile)
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            throw new Exception('Erro no upload do arquivo');
        }
        
        // Validar tipo de arquivo
        $tiposPermitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $tipoArquivo = $uploadedFile->getClientMediaType();
        
        if (!in_array($tipoArquivo, $tiposPermitidos)) {
            throw new Exception('Tipo de arquivo não permitido. Use: JPEG, PNG, GIF ou WEBP');
        }
        
        // Validar tamanho (max 5MB)
        if ($uploadedFile->getSize() > 5 * 1024 * 1024) {
            throw new Exception('Imagem muito grande. Tamanho máximo: 5MB');
        }
        
        // Criar diretório se não existir
        $uploadDir = __DIR__ . '/../assets/images/recompensas/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Gerar nome único SEMPRE como .jpg
        $nomeArquivo = uniqid('recompensa_', true) . '.jpg';
        $caminhoCompleto = $uploadDir . $nomeArquivo;
        
        // Mover arquivo temporário primeiro
        $caminhoTemp = $uploadDir . uniqid('temp_', true);
        $uploadedFile->moveTo($caminhoTemp);
        
        // Converter para JPG se necessário
        require_once __DIR__ . '/../helpers/ImageHelper.php';
        try {
            ImageHelper::converterParaJPG($caminhoTemp, $caminhoCompleto, 90);
        } catch (Exception $e) {
            // Se falhar, tentar usar o arquivo original
            if (file_exists($caminhoTemp)) {
                unlink($caminhoTemp);
            }
            throw new Exception('Erro ao processar imagem: ' . $e->getMessage());
        }
        
        // Retornar caminho relativo
        return 'assets/images/recompensas/' . $nomeArquivo;
    }

    /**
     * Deleta uma imagem do servidor
     * 
     * @param string $caminhoImagem Caminho relativo da imagem
     * @return bool
     */
    private function deletarImagem(string $caminhoImagem): bool
    {
        if (empty($caminhoImagem)) {
            return false;
        }
        
        // Construir caminho completo
        $caminhoCompleto = __DIR__ . '/../' . $caminhoImagem;
        
        // Verificar se arquivo existe e deletar
        if (file_exists($caminhoCompleto) && is_file($caminhoCompleto)) {
            try {
                return unlink($caminhoCompleto);
            } catch (Exception $e) {
                error_log('Erro ao deletar imagem: ' . $e->getMessage());
                return false;
            }
        }
        
        return false;
    }

    /**
     * Processa upload de imagem e retorna BLOB (DEPRECATED - manter apenas para compatibilidade)
     * @deprecated Use processarUploadImagem() ao invés deste método
     */
    private function processarUploadImagemBlob($uploadedFile): array
    {
        if ($uploadedFile->getError() !== UPLOAD_ERR_OK) {
            throw new Exception('Erro no upload do arquivo');
        }
        
        // Validar tipo de arquivo
        $tiposPermitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $tipoArquivo = $uploadedFile->getClientMediaType();
        
        if (!in_array($tipoArquivo, $tiposPermitidos)) {
            throw new Exception('Tipo de arquivo não permitido. Use: JPEG, PNG, GIF ou WEBP');
        }
        
        // Validar tamanho (max 5MB)
        if ($uploadedFile->getSize() > 5 * 1024 * 1024) {
            throw new Exception('Imagem muito grande. Tamanho máximo: 5MB');
        }
        
        // Ler conteúdo do arquivo
        $stream = $uploadedFile->getStream();
        $blob = $stream->getContents();
        
        return [
            'blob' => $blob,
            'mime_type' => $tipoArquivo
        ];
    }

    /**
     * Converte data de dd/mm/yyyy para yyyy-mm-dd
     */
    private function converterDataParaBanco(string $data): string|false
    {
        $data = trim($data);
        
        // Se já está em formato yyyy-mm-dd, retorna
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return $data;
        }
        
        // Converter de dd/mm/yyyy para yyyy-mm-dd
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $data, $matches)) {
            $dia = (int)$matches[1];
            $mes = (int)$matches[2];
            $ano = (int)$matches[3];
            
            if (checkdate($mes, $dia, $ano)) {
                return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
            }
        }
        
        return false;
    }

    /**
     * Converte data de yyyy-mm-dd para dd/mm/yyyy
     */
    private function converterDataParaExibicao(string $data): string
    {
        $data = trim($data);
        
        // Se está em formato yyyy-mm-dd, converte
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $matches)) {
            return sprintf('%02d/%02d/%04d', $matches[3], $matches[2], $matches[1]);
        }
        
        // Retorna como está se não conseguir converter
        return $data;
    }

    /**
     * Exporta recompensas em formato TXT
     * A exportação respeita os filtros aplicados na listagem
     */
    public function exportar($request, $response, $args)
    {
        try {
            $recompensaModel = new Recompensa();
            
            // Obter filtros da query string (mesmos filtros da listagem)
            $queryParams = $request->getQueryParams();
            
            $filtros = [
                'nome' => $queryParams['nome'] ?? '',
                'tipo' => $queryParams['tipo'] ?? '',
                'categoria_id' => $queryParams['categoria_id'] ?? '',
                'status' => $queryParams['status'] ?? '',
                'data_criacao' => $queryParams['data_criacao'] ?? ''
            ];
            
            // Converter data de dd/mm/yyyy para yyyy-mm-dd se necessário
            if (!empty($filtros['data_criacao'])) {
                $dataConvertida = $this->converterDataParaBanco($filtros['data_criacao']);
                if ($dataConvertida) {
                    $filtros['data_criacao'] = $dataConvertida;
                }
            }
            
            // Remover filtros vazios
            $filtros = array_filter($filtros, function($value) {
                return $value !== '';
            });
            
            // Buscar todas as recompensas filtradas (sem paginação para exportação)
            $resultado = $recompensaModel->listar($filtros, 1, 10000);
            $recompensas = $resultado['dados'];
            
            // Montar conteúdo do arquivo TXT
            $conteudo = "LISTAGEM DE RECOMPENSAS\n";
            $conteudo .= str_repeat("=", 80) . "\n";
            $conteudo .= "Data de Exportação: " . date('d/m/Y H:i:s') . "\n";
            $conteudo .= "Total de Recompensas: " . count($recompensas) . "\n";
            
            // Informações sobre filtros aplicados
            if (!empty($filtros)) {
                $conteudo .= "\nFiltros Aplicados:\n";
                $conteudo .= str_repeat("-", 80) . "\n";
                if (!empty($filtros['nome'])) {
                    $conteudo .= "Nome: " . $filtros['nome'] . "\n";
                }
                if (!empty($filtros['tipo'])) {
                    $conteudo .= "Tipo: " . ucfirst($filtros['tipo']) . "\n";
                }
                if (!empty($filtros['categoria_id'])) {
                    // Buscar nome da categoria
                    $pdo = getDatabase();
                    $sqlCat = "SELECT nome FROM categorias_recompensas WHERE id = :id";
                    $stmtCat = $pdo->prepare($sqlCat);
                    $stmtCat->execute([':id' => $filtros['categoria_id']]);
                    $categoria = $stmtCat->fetch(PDO::FETCH_ASSOC);
                    $conteudo .= "Categoria: " . ($categoria['nome'] ?? 'N/A') . "\n";
                }
                if (!empty($filtros['status'])) {
                    $conteudo .= "Status: " . ucfirst($filtros['status']) . "\n";
                }
                if (!empty($filtros['data_criacao'])) {
                    $conteudo .= "Data de Criação: " . $this->converterDataParaExibicao($filtros['data_criacao']) . "\n";
                }
            }
            
            $conteudo .= str_repeat("=", 80) . "\n\n";
            
            if (empty($recompensas)) {
                $conteudo .= "Nenhuma recompensa encontrada com os filtros aplicados.\n";
            } else {
                foreach ($recompensas as $index => $recompensa) {
                    $conteudo .= "RECOMPENSA #" . ($index + 1) . "\n";
                    $conteudo .= str_repeat("-", 80) . "\n";
                    $conteudo .= "ID: " . $recompensa['id'] . "\n";
                    $conteudo .= "Nome: " . ($recompensa['nome'] ?? 'N/A') . "\n";
                    $conteudo .= "Tipo: " . ucfirst($recompensa['tipo'] ?? 'N/A') . "\n";
                    $conteudo .= "Categoria: " . ($recompensa['categoria_nome'] ?? 'Sem categoria') . "\n";
                    $conteudo .= "Status: " . ucfirst($recompensa['status'] ?? 'N/A') . "\n";
                    $conteudo .= "Estoque: " . ($recompensa['quantidade_estoque'] ?? 0) . "\n";
                    $conteudo .= "Custo: " . ($recompensa['custo_recompensa'] ?? 0) . " ";
                    
                    if ($recompensa['moeda_tipo'] == 'ouro') {
                        $conteudo .= "Pontos Ouro\n";
                    } elseif ($recompensa['moeda_tipo'] == 'prata') {
                        $conteudo .= "Pontos Prata\n";
                    } else {
                        $conteudo .= "Pontos Ouro-Prata\n";
                    }
                    
                    $conteudo .= "Valor Real: " . number_format($recompensa['valor_real'] ?? 0, 2, ',', '.') . " " . ($recompensa['moeda_valor'] ?? 'EUR') . "\n";
                    
                    if (!empty($recompensa['data_expiracao'])) {
                        $dataExp = new DateTime($recompensa['data_expiracao']);
                        $conteudo .= "Data de Expiração: " . $dataExp->format('d/m/Y') . "\n";
                    }
                    
                    $conteudo .= "Prazo para Retirada: " . ($recompensa['prazo_retirada_dias'] ?? 0) . " dias\n";
                    
                    if (!empty($recompensa['operadores_nomes'])) {
                        $conteudo .= "Operadores: " . $recompensa['operadores_nomes'] . "\n";
                    }
                    
                    if (!empty($recompensa['descricao'])) {
                        $conteudo .= "Descrição: " . strip_tags($recompensa['descricao']) . "\n";
                    }
                    
                    if (!empty($recompensa['instrucoes'])) {
                        $conteudo .= "Instruções: " . strip_tags($recompensa['instrucoes']) . "\n";
                    }
                    
                    if (!empty($recompensa['criado_em'])) {
                        $dataCriacao = new DateTime($recompensa['criado_em']);
                        $conteudo .= "Criado em: " . $dataCriacao->format('d/m/Y H:i:s') . "\n";
                    }
                    
                    $conteudo .= "\n";
                }
            }
            
            $conteudo .= str_repeat("=", 80) . "\n";
            $conteudo .= "Fim da Listagem\n";
            
            // Nome do arquivo
            $nomeArquivo = 'recompensas_' . date('Y-m-d_His') . '.txt';
            
            // Adicionar BOM para UTF-8
            $conteudoCompleto = "\xEF\xBB\xBF" . $conteudo;
            
            // Retornar arquivo para download
            $response->getBody()->write($conteudoCompleto);
            return $response
                ->withHeader('Content-Type', 'text/plain; charset=utf-8')
                ->withHeader('Content-Disposition', 'attachment; filename="' . $nomeArquivo . '"')
                ->withHeader('Content-Length', strlen($conteudoCompleto));
                
        } catch (Exception $e) {
            error_log('Erro ao exportar recompensas: ' . $e->getMessage());
            $response->getBody()->write('Erro ao exportar recompensas: ' . $e->getMessage());
            return $response->withStatus(500)->withHeader('Content-Type', 'text/plain; charset=utf-8');
        }
    }

    // ============================================
    // MÉTODOS DA API EXTERNA
    // ============================================

    /**
     * Lista categorias de recompensas disponíveis para o operador do usuário
     * GET /api/recompensa/categorias
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listarCategorias($request, $response, $args)
    {
        try {
            
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Buscar operador(es) do usuário
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $pdo = getDatabase();
            
            // Construir query de categorias
            if (!empty($operadoresIds)) {
                $placeholders = [];
                $params = [];
                foreach ($operadoresIds as $index => $operadorId) {
                    $placeholder = ':operador_cat_' . $index;
                    $placeholders[] = $placeholder;
                    $params[$placeholder] = $operadorId;
                }
                
                $sql = "SELECT 
                            c.id,
                            c.nome,
                            c.tipo,
                            COUNT(DISTINCT r.id) as total_produtos
                        FROM categorias_recompensas c
                        INNER JOIN recompensas r ON r.categoria_id = c.id 
                            AND r.status = 'publicado' 
                            AND r.excluido = 0
                        INNER JOIN recompensas_operadores ro ON ro.recompensa_id = r.id
                        WHERE c.situacao = 'ativo' 
                            AND c.excluido = 0
                            AND ro.operador_id IN (" . implode(',', $placeholders) . ")
                        GROUP BY c.id, c.nome, c.tipo
                        HAVING total_produtos > 0
                        ORDER BY c.nome ASC";
            } else {
                $params = [];
                $sql = "SELECT 
                            c.id,
                            c.nome,
                            c.tipo,
                            COUNT(DISTINCT r.id) as total_produtos
                        FROM categorias_recompensas c
                        LEFT JOIN recompensas r ON r.categoria_id = c.id 
                            AND r.status = 'publicado' 
                            AND r.excluido = 0
                        WHERE c.situacao = 'ativo' 
                            AND c.excluido = 0
                        GROUP BY c.id, c.nome, c.tipo
                        HAVING total_produtos > 0
                        ORDER BY c.nome ASC";
            }
            
            $stmt = $pdo->prepare($sql);
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->execute();
            $categoriasRaw = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Formatar categorias
            $categorias = array();
            foreach ($categoriasRaw as $cat) {
                // Gerar slug a partir do nome
                $slug = strtolower(trim($cat['nome']));
                $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
                $slug = trim($slug, '-');
                
                // Mapear tipo para tipo_moeda
                // Por padrão, categorias usam ouro
                $tipoMoeda = 'ouro'; // padrão
                if ($cat['tipo'] === 'experiencia') {
                    $tipoMoeda = 'prata'; // Se for experiência, usar prata
                }
                
                $categorias[] = array(
                    'id' => (int)$cat['id'],
                    'nome' => $cat['nome'],
                    'slug' => $slug,
                    'tipo_moeda' => $tipoMoeda,
                    'total_produtos' => (int)$cat['total_produtos'],
                    'ordem' => (int)$cat['id'] // Usar ID como ordem por enquanto
                );
            }
            
            // Filtros especiais fixos
            $filtrosEspeciais = array(
                array(
                    'id' => 'expirando',
                    'nome' => 'Expirando',
                    'tipo' => 'filtro_temporal',
                    'descricao' => 'Produtos próximos a expirar'
                ),
                array(
                    'id' => 'desconto',
                    'nome' => 'Desconto',
                    'tipo' => 'filtro_promocional',
                    'descricao' => 'Produtos com desconto'
                ),
                array(
                    'id' => 'recomendados',
                    'nome' => 'Recomendados',
                    'tipo' => 'filtro_recomendacao',
                    'descricao' => 'Produtos recomendados para você'
                )
            );
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => array(
                    'categorias' => $categorias,
                    'filtros_especiais' => $filtrosEspeciais
                ),
                'message' => 'Categorias carregadas com sucesso'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar categorias de recompensas: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao listar categorias: ' . $e->getMessage()
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista recompensas disponíveis para o operador do usuário
     * GET /api/recompensa
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listar($request, $response, $args)
    {
        try {
            
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Buscar operador(es) do usuário
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            // Obter parâmetros de query
            $queryParams = $request->getQueryParams();
            $categoriaId = isset($queryParams['categoria_id']) ? (int)$queryParams['categoria_id'] : null;
            $filtro = isset($queryParams['filtro']) ? trim($queryParams['filtro']) : null;
            
            // Filtrar por operadores e status publicado
            $filtros = array(
                'status' => 'publicado',
                'operadores_ids' => $operadoresIds
            );
            
            if ($categoriaId) {
                $filtros['categoria_id'] = $categoriaId;
            }
            
            $recompensaModel = new Recompensa();
            $resultado = $recompensaModel->listarParaApi($filtros, 1, 1000); // Buscar todas (sem paginação por enquanto)
            
            // Formatar produtos conforme documentação
            $produtos = array();
            $hoje = new DateTime();
            
            foreach ($resultado['dados'] as $recompensa) {
                // Gerar slug
                $slug = strtolower(trim($recompensa['nome']));
                $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
                $slug = trim($slug, '-');
                
                // Calcular prazo e dias restantes
                $tipoPrazo = null;
                $prazoTrocar = null;
                $diasRestantes = null;
                
                if (!empty($recompensa['data_expiracao'])) {
                    try {
                        $dataExpiracao = new DateTime($recompensa['data_expiracao']);
                        $diasRestantes = $hoje->diff($dataExpiracao)->days;
                        
                        if ($dataExpiracao > $hoje) {
                            $prazoTrocar = $dataExpiracao->format('Y-m-d');
                            $tipoPrazo = $diasRestantes . ' dias para trocar';
                        } else {
                            $diasRestantes = 0;
                        }
                    } catch (Exception $e) {
                        // Ignorar erro de data
                    }
                }
                
                // Processar pontos (custo_recompensa)
                $valorAtual = (int)$recompensa['custo_recompensa'];
                $valorOriginal = null;
                $temDesconto = false;
                $percentualDesconto = null;
                
                // Verificar se há desconto (por enquanto, assumir que não há campo de desconto na tabela)
                // Se houver campo desconto ou valor_original na tabela, usar aqui
                
                // Mapear moeda_tipo corretamente
                // ouro no banco = ouro na API
                // prata no banco = prata na API
                $tipoMoeda = 'ouro'; // padrão (ouro)
                if ($recompensa['moeda_tipo'] === 'prata') {
                    $tipoMoeda = 'prata';
                } elseif ($recompensa['moeda_tipo'] === 'ouro-prata') {
                    $tipoMoeda = 'ouro-prata';
                }
                
                // Gerar imagem_url (usar caminho direto ou base64 se disponível)
                $imagemUrl = null;
                if (!empty($recompensa['imagem_caminho'])) {
                    // Converter caminho relativo para URL completa usando o helper
                    $imagemUrl = UrlHelper::construirUrlCompleta($request, $recompensa['imagem_caminho']);
                } elseif (isset($recompensa['imagem_base64']) && !empty($recompensa['imagem_base64'])) {
                    // Fallback para base64 (compatibilidade)
                    $mimeType = $recompensa['imagem_mime_type'] ?? 'image/png';
                    $imagemUrl = 'data:' . $mimeType . ';base64,' . $recompensa['imagem_base64'];
                }
                
                // Tags
                $tags = array();
                if (strtoupper($recompensa['tipo']) === 'PRODUTO') {
                    $tags[] = 'PRODUTO';
                }
                if ($diasRestantes !== null && $diasRestantes > 0 && $diasRestantes <= 7) {
                    $tags[] = 'EXPIRANDO';
                }
                if ($temDesconto) {
                    $tags[] = 'DESCONTO';
                }
                
                // Aplicar filtros especiais
                if ($filtro === 'expirando' && ($diasRestantes === null || $diasRestantes > 7)) {
                    continue; // Pular se não estiver expirando
                }
                if ($filtro === 'desconto' && !$temDesconto) {
                    continue; // Pular se não tiver desconto
                }
                if ($filtro === 'recomendados') {
                    // Por enquanto, não há campo recomendado, então não filtrar
                    // Se houver campo recomendado na tabela, usar aqui
                }
                
                $produtos[] = array(
                    'id' => (int)$recompensa['id'],
                    'titulo' => $recompensa['nome'],
                    'slug' => $slug,
                    'tipo_prazo' => $tipoPrazo,
                    'prazo_trocar' => $prazoTrocar,
                    'dias_restantes' => $diasRestantes,
                    'categoria_id' => $recompensa['categoria_id'] ? (int)$recompensa['categoria_id'] : null,
                    'categoria_nome' => $recompensa['categoria_nome'] ?? null,
                    'categoria_slug' => $recompensa['categoria_nome'] ? strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($recompensa['categoria_nome']))) : null,
                    'pontos' => array(
                        'valor_atual' => $valorAtual,
                        'valor_original' => $valorOriginal,
                        'tipo_moeda' => $tipoMoeda,
                        'tem_desconto' => $temDesconto,
                        'percentual_desconto' => $percentualDesconto
                    ),
                    'imagem_url' => $imagemUrl,
                    'recomendado' => false, // Por enquanto sempre false
                    'destaque' => false, // Por enquanto sempre false
                    'estoque' => array(
                        'disponivel' => (int)$recompensa['quantidade_estoque'] > 0,
                        'quantidade' => (int)$recompensa['quantidade_estoque'],
                        'quantidade_minima' => 1
                    ),
                    'status' => $recompensa['status'],
                    'tags' => $tags,
                    'instrucoes' => isset($recompensa['instrucoes']) && trim($recompensa['instrucoes']) !== '' ? $recompensa['instrucoes'] : null,
                    'created_at' => $recompensa['criado_em'] ?? null,
                    'updated_at' => $recompensa['atualizado_em'] ?? null
                );
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => array(
                    'produtos' => $produtos
                ),
                'message' => 'Recompensas carregadas com sucesso'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar recompensas: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao listar recompensas: ' . $e->getMessage()
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Retorna detalhes completos de uma recompensa
     * GET /api/recompensa/{id}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function detalhes($request, $response, $args)
    {
        try {
            $id = isset($args['id']) ? (int)$args['id'] : 0;
            
            if ($id <= 0) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'ID inválido'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Buscar operador(es) do usuário
            $operadoresIds = array();
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                if ($cliente && isset($cliente['operador_id'])) {
                    $operadoresIds = array((int)$cliente['operador_id']);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            $recompensaModel = new Recompensa();
            $recompensa = $recompensaModel->buscarPorId($id);
            
            if (!$recompensa) {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Recompensa não encontrada'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se está publicada
            if ($recompensa['status'] !== 'publicado') {
                $response->getBody()->write(json_encode(array(
                    'success' => false,
                    'message' => 'Recompensa não está disponível'
                ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se está disponível para o operador do usuário
            if (!empty($operadoresIds) && !empty($recompensa['operadores_ids'])) {
                $temAcesso = false;
                foreach ($operadoresIds as $operadorId) {
                    if (in_array($operadorId, $recompensa['operadores_ids'])) {
                        $temAcesso = true;
                        break;
                    }
                }
                if (!$temAcesso) {
                    $response->getBody()->write(json_encode(array(
                        'success' => false,
                        'message' => 'Esta recompensa não está disponível para seu operador'
                    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            // Formatar produto conforme documentação
            $hoje = new DateTime();
            
            // Gerar slug
            $slug = strtolower(trim($recompensa['nome']));
            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
            $slug = trim($slug, '-');
            
            // Calcular prazo e dias restantes
            $tipoPrazo = null;
            $prazoTrocar = null;
            $diasRestantes = null;
            
            if (!empty($recompensa['data_expiracao'])) {
                try {
                    $dataExpiracao = new DateTime($recompensa['data_expiracao']);
                    $diasRestantes = $hoje->diff($dataExpiracao)->days;
                    
                    if ($dataExpiracao > $hoje) {
                        $prazoTrocar = $dataExpiracao->format('Y-m-d');
                        $tipoPrazo = $diasRestantes . ' dias para trocar';
                    } else {
                        $diasRestantes = 0;
                    }
                } catch (Exception $e) {
                    // Ignorar erro de data
                }
            }
            
            // Processar pontos
            $valorAtual = (int)$recompensa['custo_recompensa'];
            $valorOriginal = null;
            $temDesconto = false;
            $percentualDesconto = null;
            
            // Mapear moeda_tipo corretamente
            // ouro no banco = ouro na API
            // prata no banco = prata na API
            $tipoMoeda = 'ouro'; // padrão (ouro)
            if ($recompensa['moeda_tipo'] === 'prata') {
                $tipoMoeda = 'prata';
            } elseif ($recompensa['moeda_tipo'] === 'ouro-prata') {
                $tipoMoeda = 'ouro-prata';
            }
            
            // Gerar imagem_url (usar caminho direto ou base64 se disponível)
            $imagemUrl = null;
            if (!empty($recompensa['imagem_caminho'])) {
                // Converter caminho relativo para URL completa usando o helper
                $imagemUrl = UrlHelper::construirUrlCompleta($request, $recompensa['imagem_caminho']);
            } elseif (!empty($recompensa['imagem_base64'])) {
                // Fallback para base64 (compatibilidade)
                $mimeType = $recompensa['imagem_mime_type'] ?? 'image/png';
                $imagemUrl = 'data:' . $mimeType . ';base64,' . $recompensa['imagem_base64'];
            }
            
            // Tags
            $tags = array();
            if (strtoupper($recompensa['tipo']) === 'PRODUTO') {
                $tags[] = 'PRODUTO';
            }
            if ($diasRestantes !== null && $diasRestantes > 0 && $diasRestantes <= 7) {
                $tags[] = 'EXPIRANDO';
            }
            
            // Processar local_retirada (se houver campo na tabela)
            $localRetirada = null;
            // Por enquanto null, se houver campos de local_retirada na tabela, processar aqui
            
            // Processar informacoes_adicionais (se houver campo na tabela)
            $informacoesAdicionais = array();
            // Por enquanto vazio, se houver campo JSON na tabela, processar aqui
            
            // Processar termos_uso (se houver campo na tabela)
            $termosUso = null;
            // Por enquanto null, se houver campo termos_uso na tabela, processar aqui
            
            $produto = array(
                'id' => (int)$recompensa['id'],
                'titulo' => $recompensa['nome'],
                'slug' => $slug,
                'tipo_prazo' => $tipoPrazo,
                'prazo_trocar' => $prazoTrocar,
                'dias_restantes' => $diasRestantes,
                'categoria_id' => $recompensa['categoria_id'] ? (int)$recompensa['categoria_id'] : null,
                'categoria_nome' => $recompensa['categoria_nome'] ?? null,
                'categoria_slug' => $recompensa['categoria_nome'] ? strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($recompensa['categoria_nome']))) : null,
                'pontos' => array(
                    'valor_atual' => $valorAtual,
                    'valor_original' => $valorOriginal,
                    'tipo_moeda' => $tipoMoeda,
                    'tem_desconto' => $temDesconto,
                    'percentual_desconto' => $percentualDesconto
                ),
                'imagem_url' => $imagemUrl,
                'recomendado' => false,
                'destaque' => false,
                'estoque' => array(
                    'disponivel' => (int)$recompensa['quantidade_estoque'] > 0,
                    'quantidade' => (int)$recompensa['quantidade_estoque'],
                    'quantidade_minima' => 1
                ),
                'status' => $recompensa['status'],
                'tags' => $tags,
                'descricao' => $recompensa['descricao'] ?? null,
                'instrucoes' => $recompensa['instrucoes'] ?? null,
                'informacoes_adicionais' => $informacoesAdicionais,
                'local_retirada' => $localRetirada,
                'termos_uso' => $termosUso,
                'created_at' => $recompensa['criado_em'] ?? null,
                'updated_at' => $recompensa['atualizado_em'] ?? null
            );
            
            // Buscar produtos relacionados (mesma categoria)
            $produtosRelacionados = array();
            if (!empty($recompensa['categoria_id'])) {
                $filtrosRelacionados = array(
                    'categoria_id' => $recompensa['categoria_id'],
                    'status' => 'publicado',
                    'operadores_ids' => $operadoresIds
                );
                $resultadoRelacionados = $recompensaModel->listarParaApi($filtrosRelacionados, 1, 5);
                
                foreach ($resultadoRelacionados['dados'] as $rel) {
                    // Não incluir o próprio produto
                    if ($rel['id'] == $id) {
                        continue;
                    }
                    
                    // Mapear moeda_tipo corretamente
                    // ouro no banco = ouro na API
                    // prata no banco = prata na API
                    $tipoMoedaRel = 'ouro'; // padrão (ouro)
                    if ($rel['moeda_tipo'] === 'prata') {
                        $tipoMoedaRel = 'prata';
                    } elseif ($rel['moeda_tipo'] === 'ouro-prata') {
                        $tipoMoedaRel = 'ouro-prata';
                    }
                    
                    // Gerar imagem_url
                    $imagemUrlRel = null;
                    if (!empty($rel['imagem_caminho'])) {
                        // Converter caminho relativo para URL completa usando o helper
                        $imagemUrlRel = UrlHelper::construirUrlCompleta($request, $rel['imagem_caminho']);
                    } elseif (isset($rel['imagem_base64']) && !empty($rel['imagem_base64'])) {
                        $mimeTypeRel = $rel['imagem_mime_type'] ?? 'image/png';
                        $imagemUrlRel = 'data:' . $mimeTypeRel . ';base64,' . $rel['imagem_base64'];
                    }
                    
                    $produtosRelacionados[] = array(
                        'id' => (int)$rel['id'],
                        'titulo' => $rel['nome'],
                        'pontos' => array(
                            'valor_atual' => (int)$rel['custo_recompensa'],
                            'tipo_moeda' => $tipoMoedaRel
                        ),
                        'imagem_url' => $imagemUrlRel
                    );
                }
            }
            
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => array(
                    'produto' => $produto,
                    'produtos_relacionados' => $produtosRelacionados
                ),
                'message' => 'Detalhes do produto carregados com sucesso'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar detalhes da recompensa: ' . $e->getMessage());
            $response->getBody()->write(json_encode(array(
                'success' => false,
                'message' => 'Erro ao buscar detalhes: ' . $e->getMessage()
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

