<?php
/**
 * Middleware de Autenticação
 * Protege rotas que requerem autenticação
 */

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../models/Cliente.php';

class AuthMiddleware
{
    /**
     * Rotas públicas que não precisam de autenticação
     */
    private array $rotasPublicas = [
        '/login',
        '/logout',
        '/debug',
        '/doc_api'
    ];
    
    /**
     * Prefixos de rotas públicas (além dos prefixos de API)
     */
    private array $prefixosPublicosAdicionais = [
        '/doc_api',
        '/jogos'
    ];

    /**
     * Prefixos de rotas públicas (APIs podem ser públicas)
     */
    private array $prefixosPublicos = [
        '/api/'
    ];

    /**
     * Invoca o middleware
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param callable $next
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function __invoke($request, $response, $next)
    {
        $uri = $request->getUri()->getPath();

        // Verificar se a rota é pública
        if ($this->isRotaPublica($uri)) {
            return $next($request, $response);
        }

        // Verificar se o usuário está autenticado na sessão
        if ($this->isAutenticado()) {
            return $next($request, $response);
        }

        // Tentar autenticação via cookie "Lembrar-me"
        if ($this->tentarAutenticacaoPorCookie($request)) {
            return $next($request, $response);
        }

        // Se não estiver autenticado, redirecionar para login
        // Salvar a URL atual para redirecionar após login
        $_SESSION['redirect_after_login'] = $uri;
        
        return $response->withRedirect('/login');
    }

    /**
     * Verifica se a rota é pública
     * 
     * @param string $uri
     * @return bool
     */
    private function isRotaPublica(string $uri): bool
    {
        // Verificar rotas exatas
        if (in_array($uri, $this->rotasPublicas, true)) {
            return true;
        }

        // Verificar prefixos de API
        foreach ($this->prefixosPublicos as $prefixo) {
            if (strpos($uri, $prefixo) === 0) {
                return true;
            }
        }
        
        // Verificar prefixos públicos adicionais (como /doc_api)
        foreach ($this->prefixosPublicosAdicionais as $prefixo) {
            if (strpos($uri, $prefixo) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica se o usuário está autenticado na sessão
     * 
     * @return bool
     */
    private function isAutenticado(): bool
    {
        return isset($_SESSION['usuario_logado']) && 
               $_SESSION['usuario_logado'] === true && 
               isset($_SESSION['usuario_id']) && 
               isset($_SESSION['usuario_email']);
    }

    /**
     * Tenta autenticar o usuário via cookie "Lembrar-me"
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @return bool
     */
    private function tentarAutenticacaoPorCookie($request): bool
    {
        $cookies = $request->getCookieParams();
        
        if (!isset($cookies['lembrar_email']) || !isset($cookies['lembrar_token'])) {
            return false;
        }

        $email = $cookies['lembrar_email'];
        $token = $cookies['lembrar_token'];

        return $this->validarTokenLembrarMe($email, $token);
    }

    /**
     * Valida o token de "Lembrar-me" e faz login automático
     * 
     * @param string $email
     * @param string $token
     * @return bool
     */
    private function validarTokenLembrarMe(string $email, string $token): bool
    {
        try {
            // Chave secreta (deve ser a mesma usada no AuthController)
            $secret = (string) app_env('REMEMBER_ME_SECRET', '');
            
            // Decodificar token
            $decoded = base64_decode($token);
            if ($decoded === false) {
                return false;
            }
            
            $parts = explode('|', $decoded);
            if (count($parts) !== 5) {
                return false;
            }
            
            list($tokenEmail, $usuarioId, $tipo, $timestamp, $hash) = $parts;
            
            // Verificar se o email corresponde
            if ($tokenEmail !== $email) {
                return false;
            }
            
            // Verificar se o token não expirou (30 dias)
            if ((time() - (int)$timestamp) > (30 * 24 * 60 * 60)) {
                return false;
            }
            
            // Validar hash
            $data = $tokenEmail . '|' . $usuarioId . '|' . $tipo . '|' . $timestamp;
            $expectedHash = hash_hmac('sha256', $data, $secret);
            
            if (!hash_equals($expectedHash, $hash)) {
                return false;
            }
            
            // Buscar usuário no banco
            if ($tipo === 'funcionario') {
                $funcionarioModel = new Funcionario();
                $usuario = $funcionarioModel->buscarPorEmail($email);
            } else {
                $clienteModel = new Cliente();
                $usuario = $clienteModel->buscarPorEmail($email);
            }
            
            // Verificar se usuário existe e está ativo
            if ($usuario === false || $usuario['status'] !== 'ativo' || $usuario['id'] != $usuarioId) {
                return false;
            }
            
            // Criar sessão do usuário
            $_SESSION['usuario_logado'] = true;
            $_SESSION['usuario_id'] = $usuario['id'];
            $_SESSION['usuario_nome'] = $usuario['nome'];
            $_SESSION['usuario_apelido'] = $usuario['apelido'];
            $_SESSION['usuario_email'] = $usuario['email'];
            $_SESSION['usuario_tipo'] = $tipo;
            $_SESSION['usuario_permissao'] = $usuario['permissao_slug'];
            $_SESSION['usuario_permissao_nome'] = $usuario['permissao_nome'];
            
            // Se for funcionário, adicionar informações dos operadores
            if ($tipo === 'funcionario') {
                $_SESSION['operadores_ids'] = $usuario['operadores_ids'] ?? [];
                $_SESSION['operadores_nomes'] = $usuario['operadores_nomes'] ?? 'Todas';
                $_SESSION['operadores_codigos'] = $usuario['operadores_codigos'] ?? '';
            }
            
            // Se for cliente, adicionar informações do operador
            if ($tipo === 'cliente') {
                $_SESSION['operador_id'] = $usuario['operador_id'];
                $_SESSION['operador_nome'] = $usuario['operador_nome'];
                $_SESSION['operador_codigo'] = $usuario['operador_codigo'];
            }
            
            return true;
            
        } catch (Exception $e) {
            error_log('Erro no middleware ao validar token lembrar-me: ' . $e->getMessage());
            return false;
        }
    }
}

