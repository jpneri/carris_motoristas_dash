<?php
/**
 * Controller de Autenticação
 * Gerencia login e logout do sistema baseado no banco de dados
 */

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../models/Cliente.php';

class AuthController extends BaseController
{
    /**
     * Exibe o formulário de login
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function exibirLogin($request, $response, $args)
    {
        // Se já estiver logado e a sessão for válida, redirecionar para dashboard
        if (isset($_SESSION['usuario_logado']) && 
            $_SESSION['usuario_logado'] === true && 
            isset($_SESSION['usuario_id']) && 
            isset($_SESSION['usuario_email'])) {
            return $response->withRedirect('/');
        }
        
        // Se houver dados de sessão incompletos, limpar
        if (isset($_SESSION['usuario_logado']) && 
            (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_email']))) {
            $_SESSION = [];
        }

        // Verificar cookie de "Lembrar-me"
        $cookies = $request->getCookieParams();
        
        // Verificar se foi logout manual recente (evita login automático imediato após logout)
        $logoutManual = isset($cookies['logout_manual']) && $cookies['logout_manual'] === '1';
        
        // Só fazer login automático se não foi logout manual e os cookies existem
        if (!$logoutManual && isset($cookies['lembrar_email']) && isset($cookies['lembrar_token'])) {
            $email = $cookies['lembrar_email'];
            $token = $cookies['lembrar_token'];
            
            // Validar token e fazer login automático
            if ($this->validarTokenLembrarMe($email, $token)) {
                return $response->withRedirect('/');
            }
        }

        $dados = [
            'title' => 'Login - Carris',
            'erro' => $_SESSION['erro_login'] ?? null,
            'sucesso' => $_SESSION['sucesso'] ?? null,
            'email_anterior' => $_SESSION['email_anterior'] ?? '',
            'lembrar_email' => $cookies['lembrar_email'] ?? '',
            'lembrar_checked' => isset($cookies['lembrar_checked']) && $cookies['lembrar_checked'] === '1'
        ];

        // Limpar mensagens após exibir
        unset($_SESSION['erro_login']);
        unset($_SESSION['sucesso']);
        unset($_SESSION['email_anterior']);

        return $this->render($response, 'login.twig', $dados);
    }

    /**
     * Processa o login
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function processarLogin($request, $response, $args)
    {
        // IMPORTANTE: Limpar qualquer sessão anterior antes de validar novas credenciais
        // Isso previne que sessões antigas sejam mantidas se houver erro na validação
        $_SESSION = [];
        
        $dados = $request->getParsedBody();
        $email = trim($dados['email'] ?? '');
        $senha = $dados['senha'] ?? '';
        $lembrar = isset($dados['lembrar']) && $dados['lembrar'] === 'on';

        // Validação básica - Email
        if (empty($email)) {
            $_SESSION['erro_login'] = 'Por favor, informe seu email.';
            return $response->withRedirect('/login');
        }

        // Validação de formato de email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['erro_login'] = 'Por favor, informe um email válido.';
            $_SESSION['email_anterior'] = $email;
            return $response->withRedirect('/login');
        }

        // Validação básica - Senha
        if (empty($senha)) {
            $_SESSION['erro_login'] = 'Por favor, informe sua senha.';
            $_SESSION['email_anterior'] = $email;
            return $response->withRedirect('/login');
        }

        try {
            // Primeiro, tentar buscar como funcionário
            $funcionarioModel = new Funcionario();
            $usuario = $funcionarioModel->buscarPorEmail($email);
            $tipo = 'funcionario';
            $model = $funcionarioModel;

            // Se não encontrou como funcionário, tentar como cliente
            if ($usuario === false) {
                $clienteModel = new Cliente();
                $usuario = $clienteModel->buscarPorEmail($email);
                $tipo = 'cliente';
                $model = $clienteModel;
            }

            // Verificar se o email existe
            if ($usuario === false) {
                error_log('Login: Email não encontrado - ' . $email);
                $_SESSION['erro_login'] = 'Email não encontrado. Verifique se o email está correto.';
                $_SESSION['email_anterior'] = $email;
                return $response->withRedirect('/login');
            }

            // Debug: Verificar se senha_hash existe e não está vazio
            if (empty($usuario['senha_hash'])) {
                error_log('Login: senha_hash vazio para email - ' . $email);
                $_SESSION['erro_login'] = 'Erro ao processar login. Conta sem senha configurada.';
                $_SESSION['email_anterior'] = $email;
                return $response->withRedirect('/login');
            }

            // Verificar se a senha está correta
            $senhaValida = $model->verificarSenha($senha, $usuario['senha_hash']);
            
            // Se a senha estiver incorreta, limpar sessão e retornar erro
            if (!$senhaValida) {
                // Garantir que a sessão está completamente limpa
                $_SESSION = [];
                
                // Debug: Se password_verify falhar, verificar se pode ser hash antigo ou texto plano
                $senhaTextoPlano = ($senha === $usuario['senha_hash']);
                $senhaMD5 = (md5($senha) === $usuario['senha_hash']);
                $senhaSHA1 = (sha1($senha) === $usuario['senha_hash']);
                
                error_log('Login: Senha incorreta para email - ' . $email);
                error_log('  Tipo: ' . $tipo);
                error_log('  Hash length: ' . strlen($usuario['senha_hash']));
                error_log('  Hash starts with: ' . substr($usuario['senha_hash'], 0, 10));
                error_log('  É texto plano: ' . ($senhaTextoPlano ? 'SIM' : 'NÃO'));
                error_log('  É MD5: ' . ($senhaMD5 ? 'SIM' : 'NÃO'));
                error_log('  É SHA1: ' . ($senhaSHA1 ? 'SIM' : 'NÃO'));
                
                $_SESSION['erro_login'] = 'Senha incorreta. Tente novamente.';
                $_SESSION['email_anterior'] = $email;
                return $response->withRedirect('/login');
            }

            // Verificar se o usuário está ativo
            if ($usuario['status'] !== 'ativo') {
                // Garantir que a sessão está limpa
                $_SESSION = [];
                $_SESSION['erro_login'] = 'Sua conta está inativa. Entre em contato com o administrador.';
                $_SESSION['email_anterior'] = $email;
                return $response->withRedirect('/login');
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

            // Se "Lembrar-me" estiver marcado, criar cookie
            if ($lembrar) {
                $token = $this->gerarTokenLembrarMe($email, $usuario['id'], $tipo);
                $expires = time() + (30 * 24 * 60 * 60); // 30 dias
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_email=' . urlencode($email) . '; Path=/; Expires=' . gmdate('D, d-M-Y H:i:s T', $expires) . '; HttpOnly; SameSite=Lax');
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_token=' . urlencode($token) . '; Path=/; Expires=' . gmdate('D, d-M-Y H:i:s T', $expires) . '; HttpOnly; SameSite=Lax');
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_checked=1; Path=/; Expires=' . gmdate('D, d-M-Y H:i:s T', $expires) . '; SameSite=Lax');
            } else {
                // Remover cookies se não estiver marcado
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_email=; Path=/; Expires=Thu, 01 Jan 1970 00:00:00 GMT; HttpOnly; SameSite=Lax');
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_token=; Path=/; Expires=Thu, 01 Jan 1970 00:00:00 GMT; HttpOnly; SameSite=Lax');
                $response = $response->withAddedHeader('Set-Cookie', 'lembrar_checked=; Path=/; Expires=Thu, 01 Jan 1970 00:00:00 GMT; SameSite=Lax');
            }

            // Redirecionar para URL salva ou dashboard
            $redirectUrl = $_SESSION['redirect_after_login'] ?? '/';
            unset($_SESSION['redirect_after_login']);
            
            return $response->withRedirect($redirectUrl);

        } catch (PDOException $e) {
            // Garantir que a sessão está limpa em caso de erro
            $_SESSION = [];
            error_log('Erro no login: ' . $e->getMessage());
            $_SESSION['erro_login'] = 'Erro ao processar login. Tente novamente mais tarde.';
            $_SESSION['email_anterior'] = $email;
            return $response->withRedirect('/login');
        } catch (Exception $e) {
            // Garantir que a sessão está limpa em caso de erro
            $_SESSION = [];
            error_log('Erro inesperado no login: ' . $e->getMessage());
            $_SESSION['erro_login'] = 'Erro ao processar login. Tente novamente mais tarde.';
            $_SESSION['email_anterior'] = $email;
            return $response->withRedirect('/login');
        }
    }

    /**
     * Processa o logout
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function logout($request, $response, $args)
    {
        // Destruir todas as variáveis de sessão
        $_SESSION = [];
        
        // Destruir a sessão completamente
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        
        // NÃO remover cookies de "Lembrar-me" no logout
        // Os cookies só devem ser removidos quando o usuário desmarcar o checkbox e fazer login novamente
        // Isso permite que o checkbox continue marcado quando o usuário voltar
        
        // Criar cookie temporário para indicar logout manual (expira em 2 minutos)
        // Isso previne login automático imediato após logout, mas permite login automático depois
        $expires = time() + (2 * 60); // 2 minutos
        $response = $response->withAddedHeader('Set-Cookie', 'logout_manual=1; Path=/; Expires=' . gmdate('D, d-M-Y H:i:s T', $expires) . '; SameSite=Lax');
        
        // Iniciar nova sessão para mensagem de sucesso
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        $_SESSION['sucesso'] = 'Logout realizado com sucesso!';
        return $response->withRedirect('/login');
    }

    /**
     * Gera um token seguro para "Lembrar-me"
     * 
     * @param string $email
     * @param int $usuarioId
     * @param string $tipo
     * @return string
     */
    private function gerarTokenLembrarMe(string $email, int $usuarioId, string $tipo): string
    {
        // Chave secreta do cookie "lembrar-me" (defina REMEMBER_ME_SECRET no ambiente)
        $secret = (string) app_env('REMEMBER_ME_SECRET', '');
        
        // Criar token com email, id, tipo e timestamp
        $data = $email . '|' . $usuarioId . '|' . $tipo . '|' . time();
        $token = hash_hmac('sha256', $data, $secret);
        
        return base64_encode($data . '|' . $token);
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
            // Chave secreta (deve ser a mesma usada para gerar)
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
                $model = $funcionarioModel;
            } else {
                $clienteModel = new Cliente();
                $usuario = $clienteModel->buscarPorEmail($email);
                $model = $clienteModel;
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
            error_log('Erro ao validar token lembrar-me: ' . $e->getMessage());
            return false;
        }
    }
}
