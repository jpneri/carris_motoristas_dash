<?php
/**
 * Controller de Configurações
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/XpGainRule.php';
require_once __DIR__ . '/../models/MoedaConfig.php';
require_once __DIR__ . '/../models/OperadorConfig.php';
require_once __DIR__ . '/../models/Moeda.php';
require_once __DIR__ . '/../models/NotificacaoTemplate.php';

class ConfiguracaoController extends BaseController
{
    /**
     * Exibe a página de configurações
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        // Verificar permissões
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        // Bloquear acesso para admin-operador
        if (PermissionMiddleware::isAdminOperador()) {
            return $response->withRedirect('/');
        }
        
        // Apenas Super Admin pode acessar
        if (!PermissionMiddleware::isSuperAdmin()) {
            return $response->withRedirect('/');
        }
        
        $xpGainRuleModel = new XpGainRule();
        $regrasXP = $xpGainRuleModel->buscarTodas();
        
        // Mapear nomes das atividades para chaves
        $mapeamentoNomes = [
            'Envio de Feedback' => 'feedback',
            'Envio de Quiz' => 'quiz',
            'Conclusão de Desafio' => 'desafio',
            'Conclusão de Desafio em Grupo' => 'desafio_grupo',
            'Conclusão de Módulo' => 'modulo',
            'Conclusão da Formação' => 'formacao'
        ];
        
        // Organizar regras por chave mapeada para facilitar acesso no template
        $regrasOrganizadas = [];
        foreach ($regrasXP as $regra) {
            $chave = $mapeamentoNomes[$regra['activity_name']] ?? strtolower(str_replace(' ', '_', $regra['activity_name']));
            $regrasOrganizadas[$chave] = $regra;
        }
        
        // Buscar configurações de moedas
        $moedaConfigModel = new MoedaConfig();
        $moedaOuro = $moedaConfigModel->buscarPorTipo('ouro');
        $moedaPrata = $moedaConfigModel->buscarPorTipo('prata');
        
        // Buscar configurações de operadores
        $operadorConfigModel = new OperadorConfig();
        $operadoresConfig = $operadorConfigModel->buscar();
        
        // Buscar estatísticas de moedas
        $moedaModel = new Moeda();
        $estatisticasOuro = $moedaModel->buscarEstatisticasOuro();
        $estatisticasPrata = $moedaModel->buscarEstatisticasPrata();

        $tplView = self::prepararTemplatesNotificacaoParaView();

        return $this->render($response, 'configuracao.twig', [
            'title' => 'Configurações - Carris',
            'regras_xp' => $regrasOrganizadas,
            'moeda_ouro' => $moedaOuro,
            'moeda_prata' => $moedaPrata,
            'operadores_config' => $operadoresConfig,
            'estatisticas_ouro' => $estatisticasOuro,
            'estatisticas_prata' => $estatisticasPrata,
            'templates_notificacao_areas' => $tplView['areas'],
            'templates_notificacao_catalogo_json' => $tplView['catalogo_json'],
            'templates_notificacao_total' => $tplView['total'],
            'templates_notificacao_form_opcoes' => NotificacaoTemplate::opcoesFormularioAdmin(),
            'templates_notificacao_meta_chaves_json' => json_encode(
                self::metaChavesTemplatesParaJs(),
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ),
        ]);
    }

    /**
     * Metadados por chave para preencher área/evento no formulário (JSON para JS).
     *
     * @return array<string, array{area_titulo: string, evento_rotulo: string}>
     */
    private static function metaChavesTemplatesParaJs(): array
    {
        $out = [];
        foreach (NotificacaoTemplate::chavesPermitidasParaCrud() as $k) {
            $meta = self::metadataAreaTemplate($k);
            $out[$k] = [
                'area_titulo' => $meta['titulo'],
                'evento_rotulo' => NotificacaoTemplate::descricaoChaveEvento($k),
            ];
        }
        return $out;
    }

    /**
     * Dedup por (chave, canal, locale) mantendo a maior versão — é o registo que o motor usa na prática.
     *
     * @return array{areas: array<int, array<string, mixed>>, catalogo_json: string, total: int}
     */
    private static function prepararTemplatesNotificacaoParaView(): array
    {
        $default = ['areas' => [], 'catalogo_json' => '{}', 'total' => 0];
        try {
            $model = new NotificacaoTemplate();
            $todas = $model->listar([]);
        } catch (\Throwable $e) {
            error_log('ConfiguracaoController: templates notificacao — ' . $e->getMessage());
            return $default;
        }

        $dedup = [];
        foreach ($todas as $row) {
            $k = ($row['chave'] ?? '') . '|' . ($row['canal'] ?? '') . '|' . ($row['locale'] ?? '');
            $versao = (int)($row['versao'] ?? 0);
            if (!isset($dedup[$k]) || $versao > (int)($dedup[$k]['versao'] ?? 0)) {
                $dedup[$k] = $row;
            }
        }
        $lista = array_values($dedup);
        usort($lista, function ($a, $b) {
            $c = strcmp((string)($a['chave'] ?? ''), (string)($b['chave'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            return strcmp((string)($a['canal'] ?? ''), (string)($b['canal'] ?? ''));
        });

        $catalogo = [];
        foreach ($lista as &$r) {
            $id = (int)($r['id'] ?? 0);
            $r['canal_label'] = NotificacaoTemplate::rotuloCanal((string)($r['canal'] ?? ''));
            $assunto = (string)($r['assunto_template'] ?? '');
            $r['assunto_previa'] = $assunto !== '' ? (mb_strlen($assunto) > 70 ? mb_substr($assunto, 0, 70) . '…' : $assunto) : '—';
            $r['ativo_label'] = !empty($r['ativo']) ? 'Ativo' : 'Inativo';
            $vars = !empty($r['variaveis_json']) ? json_decode((string)$r['variaveis_json'], true) : null;
            $r['variaveis_texto'] = is_array($vars) ? implode(', ', $vars) : '';
            $meta = self::metadataAreaTemplate((string)($r['chave'] ?? ''));
            $r['area_id'] = $meta['id'];
            $r['area_titulo'] = $meta['titulo'];
            $r['evento_descricao'] = NotificacaoTemplate::descricaoChaveEvento((string)($r['chave'] ?? ''));

            if ($id > 0) {
                $catalogo[$id] = [
                    'id' => $id,
                    'chave' => $r['chave'] ?? '',
                    'canal' => $r['canal'] ?? '',
                    'canal_label' => $r['canal_label'],
                    'locale' => $r['locale'] ?? 'pt-PT',
                    'versao' => (int)($r['versao'] ?? 1),
                    'assunto_template' => $r['assunto_template'] ?? '',
                    'corpo_template' => $r['corpo_template'] ?? '',
                    'variaveis_json' => $r['variaveis_json'] ?? null,
                    'ativo' => !empty($r['ativo']),
                    'area_titulo' => $meta['titulo'],
                    'evento_descricao' => $r['evento_descricao'],
                ];
            }
        }
        unset($r);

        $ordemAreas = ['content', 'formacao', 'desafio_grupo', 'recompensa', 'troca', 'wallet', 'user', 'dashboard', 'outros'];
        $grupos = [];
        foreach ($ordemAreas as $aid) {
            $meta = self::metadataAreaPorId($aid);
            $grupos[$aid] = [
                'id' => $aid,
                'titulo' => $meta['titulo'],
                'descricao' => $meta['descricao'],
                'templates' => [],
            ];
        }
        foreach ($lista as $row) {
            $aid = $row['area_id'] ?? 'outros';
            if (!isset($grupos[$aid])) {
                $aid = 'outros';
            }
            $grupos[$aid]['templates'][] = $row;
        }
        $areas = array_values(array_filter($grupos, fn ($g) => !empty($g['templates'])));

        return [
            'areas' => $areas,
            'catalogo_json' => json_encode($catalogo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
            'total' => count($lista),
        ];
    }

    /** @return array{id: string, titulo: string, descricao: string} */
    private static function metadataAreaTemplate(string $chave): array
    {
        $prefix = explode('.', $chave, 2)[0] ?? '';
        $conhecidos = ['content', 'formacao', 'desafio_grupo', 'recompensa', 'troca', 'wallet', 'user', 'dashboard'];
        $areaId = ($prefix !== '' && in_array($prefix, $conhecidos, true)) ? $prefix : 'outros';
        return self::metadataAreaPorId($areaId);
    }

    /** @return array{id: string, titulo: string, descricao: string} */
    private static function metadataAreaPorId(string $id): array
    {
        $map = [
            'content' => ['titulo' => 'Conteúdo e interações', 'descricao' => 'Feedback, quiz, desafio, formação publicada e alertas de expiração de conteúdo.'],
            'formacao' => ['titulo' => 'Formação', 'descricao' => 'Inscrições pendentes e formação publicada (modelos com prefixo formacao.).'],
            'desafio_grupo' => ['titulo' => 'Desafios em grupo', 'descricao' => 'Convites, pedidos de entrada, equipa cheia e fluxos de grupo.'],
            'recompensa' => ['titulo' => 'Recompensas e loja', 'descricao' => 'Novidades, escassez e promoções na loja.'],
            'troca' => ['titulo' => 'Trocas', 'descricao' => 'Confirmação, disponível para retirada, presente automático e lembretes de prazo.'],
            'wallet' => ['titulo' => 'Carteira / moedas', 'descricao' => 'Moedas a expirar e saldo expirado.'],
            'user' => ['titulo' => 'Conta e segurança', 'descricao' => 'Aprovação de conta, senha e lembretes de ativação.'],
            'dashboard' => ['titulo' => 'Dashboard e campanhas', 'descricao' => 'Broadcast aos colaboradores e campanhas segmentadas.'],
            'outros' => ['titulo' => 'Outros', 'descricao' => 'Modelos que não se enquadram nas áreas acima.'],
        ];
        $m = $map[$id] ?? $map['outros'];
        return ['id' => $id, 'titulo' => $m['titulo'], 'descricao' => $m['descricao']];
    }

    /**
     * Busca todas as regras de XP (API)
     * GET /dashboard/api/xp-gain-rules
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listarRegrasXP($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $xpGainRuleModel = new XpGainRule();
            $regras = $xpGainRuleModel->buscarTodas();
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $regras
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao listar regras de XP: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar regras de XP'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza as regras de XP
     * POST /dashboard/api/xp-gain-rules/update
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarRegrasXP($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            error_log('[ConfiguracaoController] atualizarRegrasXP: Iniciando atualização de regras de XP');
            
            $body = (string)$request->getBody();
            error_log('[ConfiguracaoController] atualizarRegrasXP: Body recebido: ' . substr($body, 0, 500));
            
            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log('[ConfiguracaoController] atualizarRegrasXP: Erro ao decodificar JSON: ' . json_last_error_msg());
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos: ' . json_last_error_msg()
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (empty($data['regras'])) {
                error_log('[ConfiguracaoController] atualizarRegrasXP: Array de regras vazio');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Nenhuma regra fornecida para atualizar'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('[ConfiguracaoController] atualizarRegrasXP: Regras recebidas: ' . json_encode($data['regras']));
            
            $xpGainRuleModel = new XpGainRule();
            $sucesso = $xpGainRuleModel->atualizarMultiplas($data['regras']);
            
            if ($sucesso) {
                error_log('[ConfiguracaoController] atualizarRegrasXP: Regras atualizadas com sucesso');
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Regras de XP atualizadas com sucesso'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            } else {
                error_log('[ConfiguracaoController] atualizarRegrasXP: Falha ao atualizar regras');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar regras de XP no banco de dados'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        } catch (Exception $e) {
            error_log('[ConfiguracaoController] atualizarRegrasXP: Exceção capturada: ' . $e->getMessage());
            error_log('[ConfiguracaoController] atualizarRegrasXP: Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar regras de XP: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca configuração de moeda por tipo
     * GET /dashboard/api/moeda-config/{tipo}
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function buscarMoedaConfig($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $tipo = $args['tipo'] ?? '';
            
            if (!in_array($tipo, ['ouro', 'prata'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Tipo de moeda inválido'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $moedaConfigModel = new MoedaConfig();
            $config = $moedaConfigModel->buscarPorTipo($tipo);
            
            if (!$config) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Configuração não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $config
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao buscar configuração de moeda: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar configuração de moeda'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza configuração de moeda
     * POST /dashboard/api/moeda-config/{tipo}/update
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarMoedaConfig($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $tipo = $args['tipo'] ?? '';
            
            if (!in_array($tipo, ['ouro', 'prata'])) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Tipo de moeda inválido'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $body = (string)$request->getBody();
            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $moedaConfigModel = new MoedaConfig();
            $sucesso = $moedaConfigModel->atualizar($tipo, $data);
            
            if ($sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Configuração de moeda atualizada com sucesso'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            } else {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar configuração de moeda'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        } catch (Exception $e) {
            error_log('Erro ao atualizar configuração de moeda: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar configuração de moeda: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Busca configuração de operadores
     * GET /dashboard/api/operador-config
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function buscarOperadorConfig($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            $operadorConfigModel = new OperadorConfig();
            $config = $operadorConfigModel->buscar();
            
            if (!$config) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Configuração não encontrada'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $config
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao buscar configuração de operadores: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar configuração de operadores'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza configuração de operadores
     * POST /dashboard/api/operador-config/update
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarOperadorConfig($request, $response, $args)
    {
        // Bloquear acesso para admin-operador
        require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
        
        if (PermissionMiddleware::isAdminOperador()) {
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Acesso negado'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
        
        try {
            error_log('[ConfiguracaoController] atualizarOperadorConfig: Iniciando atualização de configuração de operadores');
            
            $body = (string)$request->getBody();
            error_log('[ConfiguracaoController] atualizarOperadorConfig: Body recebido: ' . substr($body, 0, 500));
            
            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                error_log('[ConfiguracaoController] atualizarOperadorConfig: Erro ao decodificar JSON: ' . json_last_error_msg());
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos: ' . json_last_error_msg()
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            // Validar campos obrigatórios
            if (empty($data['area1']) || empty($data['area2']) || empty($data['area3']) || empty($data['area4'])) {
                error_log('[ConfiguracaoController] atualizarOperadorConfig: Campos obrigatórios faltando');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Todos os campos são obrigatórios'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            error_log('[ConfiguracaoController] atualizarOperadorConfig: Dados recebidos: ' . json_encode($data));
            
            $operadorConfigModel = new OperadorConfig();
            $sucesso = $operadorConfigModel->atualizar($data);
            
            if ($sucesso) {
                error_log('[ConfiguracaoController] atualizarOperadorConfig: Configuração atualizada com sucesso');
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Configuração de operadores atualizada com sucesso'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            } else {
                error_log('[ConfiguracaoController] atualizarOperadorConfig: Falha ao atualizar configuração');
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Erro ao atualizar configuração de operadores no banco de dados'
                ], JSON_UNESCAPED_UNICODE));
                
                return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        } catch (Exception $e) {
            error_log('[ConfiguracaoController] atualizarOperadorConfig: Exceção capturada: ' . $e->getMessage());
            error_log('[ConfiguracaoController] atualizarOperadorConfig: Stack trace: ' . $e->getTraceAsString());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar configuração de operadores: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista todos os textos padrões
     * GET /dashboard/api/textos-padroes
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listarTextosPadroes($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Bloquear acesso para admin-operador
            if (PermissionMiddleware::isAdminOperador()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (!PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Apenas Super Administradores podem acessar esta funcionalidade.'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../models/TextoPadrao.php';
            $textoModel = new TextoPadrao();
            
            $queryParams = $request->getQueryParams();
            $tipo = $queryParams['tipo'] ?? null;
            
            $textos = $textoModel->listarTodos($tipo);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $textos
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao listar textos padrões: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar textos padrões'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza um texto padrão
     * POST /dashboard/api/textos-padroes/{chave}/update
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarTextoPadrao($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Bloquear acesso para admin-operador
            if (PermissionMiddleware::isAdminOperador()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (!PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Apenas Super Administradores podem acessar esta funcionalidade.'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $chave = $args['chave'] ?? '';
            $body = (string)$request->getBody();
            $data = json_decode($body, true);
            
            if (empty($chave) || empty($data)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../models/TextoPadrao.php';
            $textoModel = new TextoPadrao();
            $sucesso = $textoModel->atualizar($chave, $data);
            
            if ($sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Texto padrão atualizado com sucesso'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar texto padrão'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao atualizar texto padrão: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar texto padrão: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Lista todas as configurações de notificações
     * GET /dashboard/api/configuracoes-notificacoes
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function listarConfiguracoesNotificacoes($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Bloquear acesso para admin-operador
            if (PermissionMiddleware::isAdminOperador()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (!PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Apenas Super Administradores podem acessar esta funcionalidade.'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../models/ConfiguracaoNotificacao.php';
            $configModel = new ConfiguracaoNotificacao();
            
            $queryParams = $request->getQueryParams();
            $apenasAtivas = isset($queryParams['apenas_ativas']) && $queryParams['apenas_ativas'] === 'true';
            
            $configuracoes = $configModel->listarTodas($apenasAtivas);
            
            $response->getBody()->write(json_encode([
                'success' => true,
                'data' => $configuracoes
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao listar configurações de notificações: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao buscar configurações de notificações'
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }

    /**
     * Atualiza uma configuração de notificação
     * POST /dashboard/api/configuracoes-notificacoes/{tipo}/update
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function atualizarConfiguracaoNotificacao($request, $response, $args)
    {
        try {
            require_once __DIR__ . '/../middleware/PermissionMiddleware.php';
            
            // Bloquear acesso para admin-operador
            if (PermissionMiddleware::isAdminOperador()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            if (!PermissionMiddleware::isSuperAdmin()) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Acesso negado. Apenas Super Administradores podem acessar esta funcionalidade.'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(403)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $tipo = $args['tipo'] ?? '';
            $body = (string)$request->getBody();
            $data = json_decode($body, true);
            
            if (empty($tipo) || empty($data)) {
                $response->getBody()->write(json_encode([
                    'success' => false,
                    'message' => 'Dados inválidos'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            require_once __DIR__ . '/../models/ConfiguracaoNotificacao.php';
            $configModel = new ConfiguracaoNotificacao();
            $sucesso = $configModel->atualizar($tipo, $data);
            
            if ($sucesso) {
                $response->getBody()->write(json_encode([
                    'success' => true,
                    'message' => 'Configuração de notificação atualizada com sucesso'
                ], JSON_UNESCAPED_UNICODE));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
            
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar configuração de notificação'
            ], JSON_UNESCAPED_UNICODE));
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        } catch (Exception $e) {
            error_log('Erro ao atualizar configuração de notificação: ' . $e->getMessage());
            $response->getBody()->write(json_encode([
                'success' => false,
                'message' => 'Erro ao atualizar configuração de notificação: ' . $e->getMessage()
            ], JSON_UNESCAPED_UNICODE));
            
            return $response->withStatus(500)->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    }
}
