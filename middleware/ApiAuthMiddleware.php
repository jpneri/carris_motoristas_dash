<?php
/**
 * Middleware de Autenticação para API REST
 * Compatível com PHP 5.6
 */

require_once __DIR__ . '/../helpers/JwtHelper.php';
require_once __DIR__ . '/../models/ApiToken.php';

class ApiAuthMiddleware
{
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
        // Verificar se é uma requisição OPTIONS (CORS preflight)
        if ($request->getMethod() === 'OPTIONS') {
            return $next($request, $response);
        }

        // Obter token do header Authorization
        $authHeader = $request->getHeaderLine('Authorization');
        
        if (empty($authHeader)) {
            return $this->respostaErro($response, 'Token de autenticação não fornecido', 401);
        }

        // Extrair token (formato: "Bearer {token}")
        $matches = array();
        if (!preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            return $this->respostaErro($response, 'Formato de token inválido', 401);
        }

        $token = $matches[1];

        // Validar token
        $payload = JwtHelper::validarToken($token);
        
        if ($payload === false) {
            return $this->respostaErro($response, 'Token inválido ou expirado', 401);
        }

        // Verificar se o token está na blacklist (revogado)
        $apiTokenModel = new ApiToken();
        $tokenHash = JwtHelper::hashAccessToken($token);
        
        if ($apiTokenModel->isAccessTokenBlacklisted($tokenHash)) {
            return $this->respostaErro($response, 'Token inválido ou foi revogado. Faça login novamente.', 401);
        }

        // Verificar se o token está na tabela de tokens ativos
        // Se não estiver, significa que foi removido (ex: dados limpos) e não deve ser aceito
        if (!$apiTokenModel->isAccessTokenAtivo($tokenHash)) {
            return $this->respostaErro($response, 'Token inválido ou não encontrado. Faça login novamente.', 401);
        }

        // Adicionar dados do usuário à requisição
        $request = $request->withAttribute('usuario_id', $payload['usuario_id']);
        $request = $request->withAttribute('usuario_tipo', $payload['usuario_tipo']);
        $request = $request->withAttribute('usuario_email', $payload['email']);
        if (isset($payload['permissao'])) {
            $request = $request->withAttribute('usuario_permissao', $payload['permissao']);
        }

        return $next($request, $response);
    }

    /**
     * Retorna resposta de erro padronizada
     * 
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param string $mensagem
     * @param int $statusCode
     * @return \Psr\Http\Message\ResponseInterface
     */
    private function respostaErro($response, $mensagem, $statusCode = 401)
    {
        $response->getBody()->write(json_encode(array(
            'success' => false,
            'message' => $mensagem,
            'error' => 'UNAUTHORIZED'
        )));
        
        return $response
            ->withStatus($statusCode)
            ->withHeader('Content-Type', 'application/json');
    }
}

