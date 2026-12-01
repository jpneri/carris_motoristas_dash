<?php
/**
 * Controller de Autenticação da API REST
 * Compatível com PHP 5.6
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/ApiToken.php';
require_once __DIR__ . '/../helpers/JwtHelper.php';

class ApiAuthController extends ApiBaseController
{
    /**
     * Login na API (gera token JWT)
     * POST /api/auth/login
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function login($request, $response, $args)
    {
        $dados = $request->getParsedBody();
        
        $email = isset($dados['email']) ? $dados['email'] : '';
        $senha = isset($dados['senha']) ? $dados['senha'] : '';

        // Validação
        if (empty($email) || empty($senha)) {
            return $this->respostaErro($response, 'Email e senha são obrigatórios', 400);
        }

        try {
            // Buscar usuário
            $funcionarioModel = new Funcionario();
            $usuario = $funcionarioModel->buscarPorEmail($email);
            $tipo = 'funcionario';
            $model = $funcionarioModel;

            if ($usuario === false) {
                $clienteModel = new Cliente();
                $usuario = $clienteModel->buscarPorEmail($email);
                $tipo = 'cliente';
                $model = $clienteModel;
            }

            // Verificar se usuário existe
            if ($usuario === false) {
                return $this->respostaErro($response, 'Credenciais inválidas', 401);
            }

            // Verificar senha
            if (!$model->verificarSenha($senha, $usuario['senha_hash'])) {
                return $this->respostaErro($response, 'Credenciais inválidas', 401);
            }

            // Verificar se está ativo
            if ($usuario['status'] !== 'ativo') {
                return $this->respostaErro($response, 'Conta inativa', 403);
            }

            // Verificar se já existe um token válido para este usuário
            $apiTokenModel = new ApiToken();

            // Buscar token diretamente na tabela (mais simples e direto)
            $tokenExistente = $apiTokenModel->buscarTokenPorUsuario($usuario['id'], $tipo);

            if ($tokenExistente !== false && !empty($tokenExistente['token_jwt'])) {
                // Verificar se não está na blacklist
                $tokenHash = $tokenExistente['token_hash'];
                if (!$apiTokenModel->isAccessTokenBlacklisted($tokenHash)) {
                    // Token válido encontrado - retornar o mesmo
                    $accessToken = $tokenExistente['token_jwt'];
                    error_log('Login: Retornando token existente para usuário ID: ' . $usuario['id']);
                } else {
                    // Token está na blacklist - remover e gerar novo
                    $apiTokenModel->removerAccessToken($usuario['id'], $tipo);
                    $tokenExistente = false; // Forçar criação de novo token
                }
            }

            if ($tokenExistente === false || empty($tokenExistente['token_jwt'])) {
                // Gerar novo token apenas se não existir um válido
                error_log('Login: Gerando novo token para usuário ID: ' . $usuario['id']);
                
                $payload = array(
                    'usuario_id' => $usuario['id'],
                    'usuario_tipo' => $tipo,
                    'email' => $usuario['email'],
                    'nome' => $usuario['nome'],
                    'apelido' => isset($usuario['apelido']) ? $usuario['apelido'] : '',
                    'permissao' => isset($usuario['permissao_slug']) ? $usuario['permissao_slug'] : null
                );

                $accessToken = JwtHelper::gerarToken($payload);
                
                // Salvar o novo token (método simplificado que só insere se não existir)
                $tokenHash = JwtHelper::hashAccessToken($accessToken);
                $config = require __DIR__ . '/../config/jwt.php';
                $expiresAt = new DateTime();
                $expiresAt->setTimestamp(time() + $config['expiration']);
                
                // Verificar novamente antes de salvar (double-check para evitar race condition)
                $tokenExistenteCheck = $apiTokenModel->buscarTokenPorUsuario($usuario['id'], $tipo);
                if ($tokenExistenteCheck === false || empty($tokenExistenteCheck['token_jwt'])) {
                    // Só salvar se realmente não existe
                    $resultado = $apiTokenModel->inserirAccessToken(
                        $usuario['id'],
                        $tipo,
                        $accessToken,
                        $tokenHash,
                        $expiresAt
                    );
                    
                    if ($resultado === false) {
                        // Token foi criado por outra requisição - buscar novamente
                        $tokenExistenteCheck = $apiTokenModel->buscarTokenPorUsuario($usuario['id'], $tipo);
                        if ($tokenExistenteCheck !== false && !empty($tokenExistenteCheck['token_jwt'])) {
                            $accessToken = $tokenExistenteCheck['token_jwt'];
                            error_log('Login: Token foi criado por outra requisição, usando o existente. Usuário ID: ' . $usuario['id']);
                        }
                    }
                } else {
                    // Token foi criado por outra requisição - usar o existente
                    $accessToken = $tokenExistenteCheck['token_jwt'];
                    error_log('Login: Token foi criado por outra requisição, usando o existente. Usuário ID: ' . $usuario['id']);
                }
            }

            $config = require __DIR__ . '/../config/jwt.php';

            // Retornar apenas access token
            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => array(
                    'access_token' => $accessToken,
                    'token_type' => 'Bearer',
                    'expires_in' => $config['expiration'],
                    'usuario' => array(
                        'id' => $usuario['id'],
                        'email' => $usuario['email'],
                        'nome' => $usuario['nome'],
                        'apelido' => isset($usuario['apelido']) ? $usuario['apelido'] : '',
                        'tipo' => $tipo,
                        'permissao' => isset($usuario['permissao_slug']) ? $usuario['permissao_slug'] : null
                    )
                )
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro no login da API: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao processar login', 500);
        }
    }

    /**
     * Refresh token (obsoleto - não usar refresh tokens)
     * POST /api/auth/refresh
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function refresh($request, $response, $args)
    {
        return $this->respostaErro($response, 'Endpoint obsoleto. Use apenas o access token. Faça login novamente se necessário.', 410);
    }

    /**
     * Logout (revoga access token)
     * POST /api/auth/logout
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function logout($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        
        // Obter access token do header
        $authHeader = $request->getHeaderLine('Authorization');
        $accessToken = '';
        if (!empty($authHeader) && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            $accessToken = $matches[1];
        }

        if (empty($accessToken)) {
            return $this->respostaErro($response, 'Access token não encontrado', 400);
        }

        try {
            $apiTokenModel = new ApiToken();
            $tokenHash = JwtHelper::hashAccessToken($accessToken);
            $expTimestamp = JwtHelper::extrairExpiracao($accessToken);
            
            if ($expTimestamp === false) {
                return $this->respostaErro($response, 'Erro ao processar token', 400);
            }
            
            $expiresAt = new DateTime();
            $expiresAt->setTimestamp($expTimestamp);
            
            $resultado = $apiTokenModel->adicionarAccessTokenBlacklist(
                $tokenHash,
                $usuarioId,
                $usuarioTipo,
                $expiresAt
            );
            
            if ($resultado === false) {
                return $this->respostaErro($response, 'Erro ao processar logout', 500);
            }
            
            // Remover o access token da tabela de tokens ativos
            $apiTokenModel->removerAccessToken($usuarioId, $usuarioTipo);
            
            // Revogar todos os refresh tokens do usuário (se existirem)
            $apiTokenModel->revogarTodosTokens($usuarioId, $usuarioTipo);

            $response->getBody()->write(json_encode(array(
                'success' => true,
                'message' => 'Logout realizado com sucesso. Token invalidado.'
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro no logout: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao processar logout', 500);
        }
    }

    /**
     * Retorna informações do usuário autenticado
     * GET /api/auth/me
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function me($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        try {
            if ($usuarioTipo === 'funcionario') {
                $model = new Funcionario();
            } else {
                $model = new Cliente();
            }

            $usuario = $model->buscarPorId($usuarioId);
            
            if ($usuario === false) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            // Remover dados sensíveis
            unset($usuario['senha_hash']);

            $response->getBody()->write(json_encode(array(
                'success' => true,
                'data' => $usuario
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            
        } catch (Exception $e) {
            error_log('Erro ao buscar dados do usuário: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao buscar dados do usuário', 500);
        }
    }


    /**
     * Valida se o access token está válido e não foi revogado
     * GET /api/auth/validate
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function validate($request, $response, $args)
    {
        // Se chegou aqui, o middleware já validou o token
        // Apenas retornar os dados do usuário
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');

        $response->getBody()->write(json_encode(array(
            'success' => true,
            'message' => 'Token válido',
            'data' => array(
                'usuario_id' => $usuarioId,
                'usuario_tipo' => $usuarioTipo
            )
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Atualiza gamificação do usuário (pontos, moedas e nível)
     * PUT /api/auth/gamificacao
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarGamificacao($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $dados = $request->getParsedBody();

        // Apenas clientes podem ter gamificação
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Gamificação disponível apenas para clientes', 403);
        }

        try {
            $model = new Cliente();
            
            // Validar que o usuário existe
            $usuario = $model->buscarPorId($usuarioId);
            if ($usuario === false) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            // Preparar dados de gamificação
            $dadosGamificacao = array();
            $dadosTransacao = array();

            // Pontuação (pode ser positivo para adicionar ou negativo para remover)
            if (isset($dados['pontuacao'])) {
                $dadosGamificacao['pontuacao'] = (int)$dados['pontuacao'];
            }

            // Diamante (pode ser positivo para adicionar ou negativo para remover)
            if (isset($dados['diamante'])) {
                $dadosGamificacao['diamante'] = (int)$dados['diamante'];
            }

            // Estrela (pode ser positivo para adicionar ou negativo para remover)
            if (isset($dados['estrela'])) {
                $dadosGamificacao['estrela'] = (int)$dados['estrela'];
            }

            // Compatibilidade com nomes antigos (deprecated)
            if (isset($dados['moedas_amarelas'])) {
                $dadosGamificacao['diamante'] = (int)$dados['moedas_amarelas'];
            }

            if (isset($dados['moedas_prata'])) {
                $dadosGamificacao['estrela'] = (int)$dados['moedas_prata'];
            }

            // Nível (valor absoluto, não relativo)
            if (isset($dados['nivel'])) {
                $dadosGamificacao['nivel'] = (int)$dados['nivel'];
            }

            // Dados opcionais para transação
            if (isset($dados['categoria'])) {
                $dadosTransacao['categoria'] = trim($dados['categoria']);
            }
            if (isset($dados['titulo'])) {
                $dadosTransacao['titulo'] = trim($dados['titulo']);
            }
            if (isset($dados['descricao'])) {
                $dadosTransacao['descricao'] = trim($dados['descricao']);
            }
            if (isset($dados['referencia'])) {
                $dadosTransacao['referencia'] = is_array($dados['referencia']) ? $dados['referencia'] : json_decode($dados['referencia'], true);
            }

            // Verificar se há pelo menos um campo para atualizar
            if (empty($dadosGamificacao)) {
                return $this->respostaErro($response, 'Nenhum campo de gamificação fornecido. Use: pontuacao, diamante, estrela ou nivel', 400);
            }

            // Atualizar gamificação (cria transações automaticamente)
            $resultado = $model->atualizarGamificacao($usuarioId, $dadosGamificacao, $dadosTransacao);

            if ($resultado === false) {
                return $this->respostaErro($response, 'Erro ao atualizar gamificação', 500);
            }

            // Buscar dados atualizados do usuário
            $usuarioAtualizado = $model->buscarPorId($usuarioId);
            unset($usuarioAtualizado['senha_hash']);

            $response->getBody()->write(json_encode(array(
                'success' => true,
                'message' => 'Gamificação atualizada com sucesso',
                'data' => $usuarioAtualizado
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao atualizar gamificação: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao atualizar gamificação', 500);
        }
    }

    /**
     * Atualiza informações do dispositivo do usuário
     * PUT /api/auth/dispositivo
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarDispositivo($request, $response, $args)
    {
        $usuarioId = $request->getAttribute('usuario_id');
        $usuarioTipo = $request->getAttribute('usuario_tipo');
        $dados = $request->getParsedBody();

        // Apenas clientes podem ter dispositivos
        if ($usuarioTipo !== 'cliente') {
            return $this->respostaErro($response, 'Dispositivos disponíveis apenas para clientes', 403);
        }

        try {
            $model = new Cliente();
            
            // Validar que o usuário existe
            $usuario = $model->buscarPorId($usuarioId);
            if ($usuario === false) {
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }

            // Validar campos obrigatórios
            if (empty($dados['device_uuid'])) {
                return $this->respostaErro($response, 'device_uuid é obrigatório', 400);
            }

            if (empty($dados['device_type'])) {
                return $this->respostaErro($response, 'device_type é obrigatório (android ou ios)', 400);
            }

            // Validar device_type
            $deviceType = strtolower(trim($dados['device_type']));
            if (!in_array($deviceType, ['android', 'ios'])) {
                return $this->respostaErro($response, 'device_type deve ser "android" ou "ios"', 400);
            }

            // Preparar dados
            $dadosDispositivo = array(
                'device_uuid' => trim($dados['device_uuid']),
                'device_type' => $deviceType
            );

            // Campos opcionais
            if (isset($dados['push_token'])) {
                $dadosDispositivo['push_token'] = trim($dados['push_token']);
            }

            if (isset($dados['device_os_version'])) {
                $dadosDispositivo['device_os_version'] = trim($dados['device_os_version']);
            }

            // Atualizar dispositivo (sempre atualiza, nunca cria novo - um usuário = um dispositivo)
            $resultado = $model->atualizarDispositivo($usuarioId, $dadosDispositivo);

            if ($resultado === false) {
                return $this->respostaErro($response, 'Erro ao atualizar dispositivo', 500);
            }

            // Buscar dados atualizados do usuário
            $usuarioAtualizado = $model->buscarPorId($usuarioId);
            unset($usuarioAtualizado['senha_hash']);

            $response->getBody()->write(json_encode(array(
                'success' => true,
                'message' => 'Dispositivo atualizado com sucesso',
                'data' => $usuarioAtualizado
            ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (Exception $e) {
            error_log('Erro ao atualizar dispositivo: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao atualizar dispositivo', 500);
        }
    }
}

