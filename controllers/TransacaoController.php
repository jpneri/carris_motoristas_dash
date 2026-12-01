<?php
/**
 * Controller de Transações de Moedas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/Transacao.php';
require_once __DIR__ . '/../models/Cliente.php';

class TransacaoController extends ApiBaseController
{
    /**
     * Lista transações do usuário autenticado
     * GET /api/transacoes
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function list($request, $response, $args)
    {
        try {
            $usuarioId = $request->getAttribute('usuario_id');
            $usuarioTipo = $request->getAttribute('usuario_tipo');
            
            // Validar se os atributos foram definidos
            if ($usuarioId === null || $usuarioTipo === null) {
                error_log("❌ ERRO: Atributos de usuário não definidos no request");
                return $this->respostaErro($response, 'Erro de autenticação', 401);
            }

            // Log de início da requisição
            error_log("═══════════════════════════════════════════");
            error_log("📱 BUSCANDO DADOS DOS PONTOS (TRANSAÇÕES)");
            error_log("═══════════════════════════════════════════");
            error_log("📤 REQUISIÇÃO RECEBIDA");
            error_log("═══════════════════════════════════════════");
            error_log("🌐 Endpoint: " . $request->getUri()->getPath());
            error_log("📋 Método: " . $request->getMethod());
            error_log("👤 Usuário ID: " . $usuarioId);
            error_log("👤 Tipo de Usuário: " . $usuarioTipo);

            // Obter parâmetros de query
            $queryParams = $request->getQueryParams();
            error_log("📋 Parâmetros de Query:");
            foreach ($queryParams as $key => $value) {
                error_log("   - {$key}: {$value}");
            }
            if (empty($queryParams)) {
                error_log("   - (nenhum parâmetro)");
            }

            // Apenas clientes podem ter transações
            if ($usuarioTipo !== 'cliente') {
                error_log("❌ ERRO: Transações disponíveis apenas para clientes");
                error_log("═══════════════════════════════════════════");
                return $this->respostaErro($response, 'Transações disponíveis apenas para clientes', 403);
            }
            $transacaoModel = new Transacao();
            $clienteModel = new Cliente();
            
            error_log("🔍 Buscando dados do usuário...");
            // Buscar dados do usuário para obter UUID
            $usuario = $clienteModel->buscarPorId($usuarioId);
            if ($usuario === false) {
                error_log("❌ ERRO: Usuário não encontrado");
                error_log("═══════════════════════════════════════════");
                return $this->respostaErro($response, 'Usuário não encontrado', 404);
            }
            error_log("✅ Usuário encontrado: " . ($usuario['nome'] ?? 'N/A'));

            $pagina = isset($queryParams['pagina']) ? max(1, (int)$queryParams['pagina']) : 1;
            $porPagina = isset($queryParams['por_pagina']) ? max(1, min(100, (int)$queryParams['por_pagina'])) : 20;

            // Filtros opcionais
            $filtros = array();
            if (isset($queryParams['tipo']) && in_array(strtolower($queryParams['tipo']), ['ganho', 'gasto'])) {
                $filtros['tipo'] = strtolower($queryParams['tipo']);
            }
            if (isset($queryParams['categoria'])) {
                $filtros['categoria'] = trim($queryParams['categoria']);
            }
            if (isset($queryParams['moeda']) && in_array(strtolower($queryParams['moeda']), ['diamante', 'estrela'])) {
                $filtros['moeda'] = strtolower($queryParams['moeda']);
            }
            if (isset($queryParams['status']) && in_array(strtolower($queryParams['status']), ['pendente', 'confirmado', 'cancelado'])) {
                $filtros['status'] = strtolower($queryParams['status']);
            }

            error_log("🔍 Filtros aplicados:");
            if (empty($filtros)) {
                error_log("   - (nenhum filtro)");
            } else {
                foreach ($filtros as $key => $value) {
                    error_log("   - {$key}: {$value}");
                }
            }
            error_log("📄 Paginação: página {$pagina}, {$porPagina} por página");

            // Buscar transações
            error_log("🔍 Buscando transações...");
            $resultado = $transacaoModel->listar($usuarioId, $filtros, $pagina, $porPagina);
            error_log("✅ Transações encontradas: " . (isset($resultado['dados']) ? count($resultado['dados']) : 0));
            
            // Calcular resumo
            error_log("🔍 Calculando resumo...");
            try {
                $resumo = $transacaoModel->calcularResumo($usuarioId);
                error_log("✅ Resumo calculado");
            } catch (Exception $e) {
                error_log("❌ ERRO ao calcular resumo: " . $e->getMessage());
                // Se houver erro, usar valores padrão
                $resumo = [
                    'total_ganhos' => ['diamante' => 0, 'estrela' => 0],
                    'total_gastos' => ['diamante' => 0, 'estrela' => 0]
                ];
            }

            // Calcular saldo atual
            error_log("🔍 Calculando saldo atual...");
            $saldoAtual = array(
                'diamante' => isset($usuario['diamante']) ? (int)$usuario['diamante'] : 0,
                'estrela' => isset($usuario['estrela']) ? (int)$usuario['estrela'] : 0,
                'pontuacao_total' => isset($usuario['pontuacao']) ? (int)$usuario['pontuacao'] : 0
            );
            error_log("✅ Saldo atual calculado");

            // Formatar transações para o formato esperado
            $transacoesFormatadas = array();
            if (isset($resultado['dados']) && is_array($resultado['dados'])) {
                foreach ($resultado['dados'] as $trans) {
                    $transacoesFormatadas[] = array(
                        'id' => 'tx_' . str_pad($trans['id'], 3, '0', STR_PAD_LEFT),
                        'tipo' => $trans['tipo'] ?? '',
                        'categoria' => $trans['categoria'] ?? '',
                        'titulo' => $trans['titulo'] ?? '',
                        'descricao' => $trans['descricao'] ?? null,
                        'valor' => isset($trans['valor']) ? (int)$trans['valor'] : 0,
                        'moeda' => $trans['moeda'] ?? '',
                        'data' => $trans['data'] ?? '',
                        'data_formatada' => $trans['data_formatada'] ?? '',
                        'referencia' => $trans['referencia'] ?? null,
                        'status' => $trans['status'] ?? 'confirmado'
                    );
                }
            }

            // Preparar resposta no formato especificado
            $resposta = array(
                'success' => true,
                'data' => array(
                    'usuario_uuid' => isset($usuario['device_uuid']) ? $usuario['device_uuid'] : '',
                    'saldo_atual' => $saldoAtual,
                    'resumo' => array(
                        'total_ganhos' => array(
                            'diamante' => $resumo['total_ganhos']['diamante'],
                            'estrela' => $resumo['total_ganhos']['estrela']
                        ),
                        'total_gastos' => array(
                            'diamante' => $resumo['total_gastos']['diamante'],
                            'estrela' => $resumo['total_gastos']['estrela']
                        )
                    ),
                    'transacoes' => $transacoesFormatadas,
                    'paginacao' => array(
                        'total' => isset($resultado['total']) ? $resultado['total'] : 0,
                        'por_pagina' => isset($resultado['por_pagina']) ? $resultado['por_pagina'] : $porPagina,
                        'pagina_atual' => isset($resultado['pagina']) ? $resultado['pagina'] : $pagina,
                        'total_paginas' => isset($resultado['total_paginas']) ? $resultado['total_paginas'] : 0
                    )
                )
            );

            // Log da resposta
            error_log("📥 RESPOSTA ENVIADA");
            error_log("═══════════════════════════════════════════");
            error_log("✅ Status: 200 OK");
            error_log("📊 Dados retornados:");
            error_log("   - Usuário UUID: " . (isset($usuario['device_uuid']) ? $usuario['device_uuid'] : '(não definido)'));
            error_log("   - Saldo Atual:");
            error_log("     • Diamante: " . $saldoAtual['diamante']);
            error_log("     • Estrela: " . $saldoAtual['estrela']);
            error_log("     • Pontuação Total: " . $saldoAtual['pontuacao_total']);
            error_log("   - Resumo:");
            error_log("     • Total Ganhos - Diamante: " . $resumo['total_ganhos']['diamante']);
            error_log("     • Total Ganhos - Estrela: " . $resumo['total_ganhos']['estrela']);
            error_log("     • Total Gastos - Diamante: " . $resumo['total_gastos']['diamante']);
            error_log("     • Total Gastos - Estrela: " . $resumo['total_gastos']['estrela']);
            error_log("   - Transações encontradas: " . count($transacoesFormatadas));
            error_log("   - Paginação:");
            error_log("     • Total: " . (isset($resultado['total']) ? $resultado['total'] : 0));
            error_log("     • Página Atual: " . (isset($resultado['pagina']) ? $resultado['pagina'] : $pagina));
            error_log("     • Por Página: " . (isset($resultado['por_pagina']) ? $resultado['por_pagina'] : $porPagina));
            error_log("     • Total de Páginas: " . (isset($resultado['total_paginas']) ? $resultado['total_paginas'] : 0));
            error_log("📄 Response Body (JSON):");
            $responseJson = json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            error_log($responseJson);
            error_log("═══════════════════════════════════════════");

            $response->getBody()->write(json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $response->withHeader('Content-Type', 'application/json; charset=utf-8');

        } catch (PDOException $e) {
            error_log("❌ ERRO DE BANCO DE DADOS");
            error_log("═══════════════════════════════════════════");
            error_log("Erro SQL: " . $e->getMessage());
            error_log("Código: " . $e->getCode());
            error_log("Stack Trace: " . $e->getTraceAsString());
            error_log("═══════════════════════════════════════════");
            return $this->respostaErro($response, 'Erro ao acessar banco de dados', 500);
        } catch (Exception $e) {
            error_log("❌ ERRO AO PROCESSAR REQUISIÇÃO");
            error_log("═══════════════════════════════════════════");
            error_log("Tipo: " . get_class($e));
            error_log("Erro: " . $e->getMessage());
            error_log("Arquivo: " . $e->getFile() . ":" . $e->getLine());
            error_log("Stack Trace: " . $e->getTraceAsString());
            error_log("═══════════════════════════════════════════");
            return $this->respostaErro($response, 'Erro ao listar transações: ' . $e->getMessage(), 500);
        } catch (Throwable $e) {
            error_log("❌ ERRO FATAL");
            error_log("═══════════════════════════════════════════");
            error_log("Tipo: " . get_class($e));
            error_log("Erro: " . $e->getMessage());
            error_log("Arquivo: " . $e->getFile() . ":" . $e->getLine());
            error_log("Stack Trace: " . $e->getTraceAsString());
            error_log("═══════════════════════════════════════════");
            return $this->respostaErro($response, 'Erro fatal ao processar requisição', 500);
        }
    }
}

