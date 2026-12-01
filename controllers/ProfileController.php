<?php
/**
 * Controller de Perfil do Usuário
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Transacao.php';
require_once __DIR__ . '/../models/Troca.php';

class ProfileController extends BaseController
{
    /**
     * Exibe a página de perfil do usuário
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        return $this->render($response, 'profile.twig', [
            'title' => 'Perfil - Carris'
        ]);
    }

    /**
     * Atualiza dados do perfil do usuário
     * POST /dashboard/api/profile/atualizar
     */
    public function atualizarPerfil($request, $response, $args)
    {
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        
        if (!$usuarioId) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Não autenticado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(401)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $dados = [];
        if (!empty($_POST)) {
            $dados = $_POST;
        } elseif ($request->getParsedBody()) {
            $dados = $request->getParsedBody();
        } else {
            $body = (string)$request->getBody();
            $json = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
                $dados = $json;
            }
        }
        
        if (empty($dados)) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Nenhum dado recebido'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        $clienteModel = new Cliente();
        $clienteAtual = $clienteModel->buscarPorId($usuarioId);
        
        if (!$clienteAtual) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Usuário não encontrado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        // Permitir apenas alterar: nome, apelido, email, senha
        $dadosPermitidos = [];
        
        if (isset($dados['nome'])) {
            $dadosPermitidos['nome'] = trim($dados['nome']);
        }
        
        if (isset($dados['apelido'])) {
            $dadosPermitidos['apelido'] = trim($dados['apelido']);
        }
        
        if (isset($dados['email'])) {
            $novoEmail = trim($dados['email']);
            
            // Validar email
            if (!filter_var($novoEmail, FILTER_VALIDATE_EMAIL)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Email inválido'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Verificar se email já existe (exceto o próprio)
            if ($novoEmail !== $clienteAtual['email']) {
                $pdo = getDatabase();
                $stmt = $pdo->prepare("SELECT id FROM aplicacao WHERE email = :email AND id != :id AND excluido_em IS NULL");
                $stmt->execute(['email' => $novoEmail, 'id' => $usuarioId]);
                if ($stmt->fetch()) {
                    $response->getBody()->write(json_encode([
                        'success' => false,
                        'message' => 'Este email já está cadastrado'
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
                }
            }
            
            $dadosPermitidos['email'] = $novoEmail;
        }
        
        if (!empty($dados['senha'])) {
            if (strlen($dados['senha']) < 6) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'A senha deve ter no mínimo 6 caracteres'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar confirmação de senha
            if (!empty($dados['confirmar_senha']) && $dados['senha'] !== $dados['confirmar_senha']) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'As senhas não coincidem'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $dadosPermitidos['senha'] = $dados['senha'];
        }
        
        if (empty($dadosPermitidos)) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Nenhum campo válido para atualizar'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        // Manter campos que não podem ser alterados pelo usuário
        $dadosPermitidos['operador_id'] = $clienteAtual['operador_id'];
        $dadosPermitidos['permissao_id'] = $clienteAtual['permissao_id'];
        $dadosPermitidos['status'] = $clienteAtual['status'];
        
        $sucesso = $clienteModel->atualizar($usuarioId, $dadosPermitidos);
        
        if ($sucesso) {
            // Atualizar sessão
            $usuario = $clienteModel->buscarPorId($usuarioId);
            if ($usuario) {
                $_SESSION['usuario_nome'] = $usuario['nome'];
                $_SESSION['usuario_apelido'] = $usuario['apelido'];
                $_SESSION['usuario_email'] = $usuario['email'];
            }
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Perfil atualizado com sucesso'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        
        return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar perfil'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Visualiza pontos e saldo do usuário
     * GET /dashboard/api/profile/pontos
     */
    public function visualizarPontos($request, $response, $args)
    {
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        
        if (!$usuarioId) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Não autenticado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(401)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $clienteModel = new Cliente();
            $usuario = $clienteModel->buscarPorId($usuarioId);
            
            if (!$usuario) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Usuário não encontrado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $transacaoModel = new Transacao();
            $resumo = $transacaoModel->calcularResumo($usuarioId);
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'data' => [
                        'pontuacao' => (int)($usuario['pontuacao'] ?? 0),
                        'diamante' => (int)($usuario['diamante'] ?? 0),
                        'estrela' => (int)($usuario['estrela'] ?? 0),
                        'nivel' => (int)($usuario['nivel'] ?? 1),
                        'resumo' => $resumo
                    ]
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
        } catch (Exception $e) {
            error_log('Erro ao buscar pontos: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar pontos'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Histórico de trocas do próprio usuário
     * GET /dashboard/api/profile/trocas
     */
    public function historicoTrocas($request, $response, $args)
    {
        $usuarioId = $_SESSION['usuario_id'] ?? null;
        
        if (!$usuarioId) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Não autenticado'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(401)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $trocaModel = new Troca();
            $queryParams = $request->getQueryParams();
            $pagina = (int)($queryParams['pagina'] ?? 1);
            $porPagina = (int)($queryParams['por_pagina'] ?? 20);
            
            // Filtrar apenas trocas do usuário
            $filtros = ['usuario_id' => $usuarioId];
            if (!empty($queryParams['status'])) {
                $filtros['status'] = $queryParams['status'];
            }
            
            $resultado = $trocaModel->listar($filtros, $pagina, $porPagina);
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->getBody()->write(json_encode([
                    'success' => true,
                    'data' => $resultado
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
        } catch (Exception $e) {
            error_log('Erro ao buscar histórico de trocas: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar histórico de trocas'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

