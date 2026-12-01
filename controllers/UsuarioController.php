<?php
/**
 * Controller para API de Usuários
 * Compatível com PHP 8.1
 */

require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../config/database.php';

class UsuarioController
{
    /**
     * Lista usuários da mesma operadora do usuário autenticado
     * GET /api/usuarios
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            // Obter dados do usuário autenticado
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            if (empty($usuarioId) || empty($usuarioTipo)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Token inválido ou usuário não autenticado'
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withStatus(401)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar operador(es) do usuário
            $operadoresIds = array();
            
            if ($usuarioTipo === 'cliente') {
                $clienteModel = new Cliente();
                $cliente = $clienteModel->buscarPorId($usuarioId);
                
                if ($cliente) {
                    // Verificar operador_id primeiro
                    if (!empty($cliente['operador_id'])) {
                        $operadoresIds[] = (int)$cliente['operador_id'];
                    }
                    
                    // Verificar campo operadores (JSON) se existir
                    if (!empty($cliente['operadores_ids']) && is_array($cliente['operadores_ids'])) {
                        $operadoresIds = array_merge($operadoresIds, array_map('intval', $cliente['operadores_ids']));
                    }
                    
                    // Remover duplicatas
                    $operadoresIds = array_unique($operadoresIds);
                }
            } else {
                // funcionario
                $funcionarioModel = new Funcionario();
                $funcionario = $funcionarioModel->buscarPorId($usuarioId);
                
                if ($funcionario && isset($funcionario['operadores_ids']) && is_array($funcionario['operadores_ids'])) {
                    $operadoresIds = array_map('intval', $funcionario['operadores_ids']);
                }
            }
            
            if (empty($operadoresIds)) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'usuarios' => []
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Buscar usuários da mesma operadora
            // A view vw_aplicacao_lista usa apenas operador_id, então vamos filtrar pelo mesmo campo
            $pdo = getDatabase();
            
            // Criar placeholders para os IDs de operadores
            $placeholders = implode(',', array_fill(0, count($operadoresIds), '?'));
            $params = array_merge([$usuarioId], array_map('intval', $operadoresIds));
            
            // Query simples: filtrar apenas por operador_id que está na lista de operadores do usuário
            // Excluir o próprio usuário
            // Mesma lógica usada na view vw_aplicacao_lista
            $sql = "SELECT 
                        a.id,
                        CONCAT(a.nome, ' ', a.apelido) AS nome,
                        a.email
                    FROM aplicacao a
                    WHERE a.excluido_em IS NULL
                        AND a.status = 'ativo'
                        AND a.id != ?
                        AND a.operador_id IN ($placeholders)
                    ORDER BY a.nome ASC, a.apelido ASC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Formatar resultado
            $usuariosFiltrados = array();
            foreach ($usuarios as $usuario) {
                $usuariosFiltrados[] = [
                    'id' => (int)$usuario['id'],
                    'nome' => trim($usuario['nome']),
                    'email' => $usuario['email']
                ];
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'usuarios' => $usuariosFiltrados
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao listar usuários: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao listar usuários'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}

