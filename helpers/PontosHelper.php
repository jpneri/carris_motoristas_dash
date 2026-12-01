<?php
/**
 * Helper para aplicação automática de pontos e criação de transações
 * Compatível com PHP 5.6+
 */

require_once __DIR__ . '/../models/Cliente.php';
require_once __DIR__ . '/../models/Transacao.php';

class PontosHelper
{
    /**
     * Aplica pontos automaticamente ao usuário e cria transações
     * 
     * @param int $usuarioId ID do usuário (cliente)
     * @param string $usuarioTipo Tipo do usuário ('cliente' ou 'funcionario')
     * @param array $pontos Array com 'diamante', 'estrela', 'pontuacao' (opcionais)
     * @param array $dadosTransacao Dados para transação: categoria, titulo, descricao, referencia
     * @return bool True se aplicado com sucesso, false caso contrário
     */
    public static function aplicarPontos($usuarioId, $usuarioTipo, $pontos, $dadosTransacao)
    {
        // Apenas clientes podem receber pontos
        if ($usuarioTipo !== 'cliente') {
            return false;
        }
        
        // Verificar se há pontos para aplicar
        if (empty($pontos) || (!isset($pontos['diamante']) && !isset($pontos['estrela']) && !isset($pontos['pontuacao']))) {
            return false;
        }
        
        try {
            $clienteModel = new Cliente();
            
            // Preparar dados de gamificação
            $dadosGamificacao = array();
            if (isset($pontos['diamante']) && $pontos['diamante'] > 0) {
                $dadosGamificacao['diamante'] = (int)$pontos['diamante'];
            }
            if (isset($pontos['estrela']) && $pontos['estrela'] > 0) {
                $dadosGamificacao['estrela'] = (int)$pontos['estrela'];
            }
            if (isset($pontos['pontuacao']) && $pontos['pontuacao'] > 0) {
                $dadosGamificacao['pontuacao'] = (int)$pontos['pontuacao'];
            }
            
            // Se não há pontos para aplicar, retornar
            if (empty($dadosGamificacao)) {
                return false;
            }
            
            // Aplicar pontos e criar transações automaticamente
            $resultado = $clienteModel->atualizarGamificacao($usuarioId, $dadosGamificacao, $dadosTransacao);
            
            if ($resultado) {
                error_log("✅ Pontos aplicados automaticamente para usuário {$usuarioId}: " . json_encode($dadosGamificacao));
                
                // Criar notificação automática quando pontos são creditados
                self::criarNotificacaoPontos($usuarioId, $pontos, $dadosTransacao);
            } else {
                error_log("⚠️ Erro ao aplicar pontos para usuário {$usuarioId}");
            }
            
            return $resultado;
            
        } catch (Exception $e) {
            error_log('⚠️ Erro ao aplicar pontos: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Debita pontos do usuário e cria transação de gasto
     * 
     * @param int $usuarioId ID do usuário (cliente)
     * @param string $usuarioTipo Tipo do usuário ('cliente' ou 'funcionario')
     * @param array $pontos Array com 'diamante', 'estrela' (valores negativos)
     * @param array $dadosTransacao Dados para transação: categoria, titulo, descricao, referencia
     * @return bool True se debitado com sucesso, false caso contrário
     */
    public static function debitarPontos($usuarioId, $usuarioTipo, $pontos, $dadosTransacao)
    {
        // Apenas clientes podem ter pontos debitados
        if ($usuarioTipo !== 'cliente') {
            return false;
        }
        
        // Verificar se há pontos para debitar
        if (empty($pontos) || (!isset($pontos['diamante']) && !isset($pontos['estrela']))) {
            return false;
        }
        
        try {
            $clienteModel = new Cliente();
            
            // Preparar dados de gamificação (valores negativos)
            $dadosGamificacao = array();
            if (isset($pontos['diamante']) && $pontos['diamante'] > 0) {
                $dadosGamificacao['diamante'] = -(int)$pontos['diamante']; // Negativo para debitar
            }
            if (isset($pontos['estrela']) && $pontos['estrela'] > 0) {
                $dadosGamificacao['estrela'] = -(int)$pontos['estrela']; // Negativo para debitar
            }
            
            // Se não há pontos para debitar, retornar
            if (empty($dadosGamificacao)) {
                return false;
            }
            
            // Debitar pontos e criar transações automaticamente
            $resultado = $clienteModel->atualizarGamificacao($usuarioId, $dadosGamificacao, $dadosTransacao);
            
            if ($resultado) {
                error_log("✅ Pontos debitados automaticamente para usuário {$usuarioId}: " . json_encode($dadosGamificacao));
            } else {
                error_log("⚠️ Erro ao debitar pontos para usuário {$usuarioId}");
            }
            
            return $resultado;
            
        } catch (Exception $e) {
            error_log('⚠️ Erro ao debitar pontos: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Cria notificação automática quando pontos são creditados
     * 
     * @param int $usuarioId ID do usuário
     * @param array $pontos Array com pontos creditados
     * @param array $dadosTransacao Dados da transação para usar na notificação
     * @return void
     */
    private static function criarNotificacaoPontos($usuarioId, $pontos, $dadosTransacao)
    {
        try {
            require_once __DIR__ . '/../models/Notificacao.php';
            require_once __DIR__ . '/../models/Cliente.php';
            
            // Buscar dados do cliente (precisa do operador_id)
            $clienteModel = new Cliente();
            $cliente = $clienteModel->buscarPorId($usuarioId);
            
            if (!$cliente || !isset($cliente['operador_id']) || empty($cliente['operador_id'])) {
                // Se não tem operador, não cria notificação
                return;
            }
            
            $operadorId = (int)$cliente['operador_id'];
            
            // Separar pontos (XP) de moedas (diamantes e estrelas)
            $pontosXP = 0;
            $diamantes = 0;
            $estrelas = 0;
            
            if (isset($pontos['pontuacao']) && $pontos['pontuacao'] > 0) {
                $pontosXP = (int)$pontos['pontuacao'];
            }
            if (isset($pontos['diamante']) && $pontos['diamante'] > 0) {
                $diamantes = (int)$pontos['diamante'];
            }
            if (isset($pontos['estrela']) && $pontos['estrela'] > 0) {
                $estrelas = (int)$pontos['estrela'];
            }
            
            // Se não há nada para notificar, retornar
            if ($pontosXP == 0 && $diamantes == 0 && $estrelas == 0) {
                return;
            }
            
            // Montar mensagem personalizada baseada na categoria
            $categoria = isset($dadosTransacao['categoria']) ? strtolower($dadosTransacao['categoria']) : 'sistema';
            
            // Montar partes da mensagem
            $partesMensagem = array();
            
            if ($pontosXP > 0) {
                $partesMensagem[] = $pontosXP . ' ponto' . ($pontosXP > 1 ? 's' : '');
            }
            if ($diamantes > 0) {
                $partesMensagem[] = $diamantes . ' diamante' . ($diamantes > 1 ? 's' : '');
            }
            if ($estrelas > 0) {
                $partesMensagem[] = $estrelas . ' estrela' . ($estrelas > 1 ? 's' : '');
            }
            
            // Montar mensagem completa
            $mensagemRecebido = 'Você recebeu ' . implode(', ', $partesMensagem) . '!';
            
            // Adicionar mensagem de incentivo baseada na categoria
            if ($categoria === 'feedback') {
                $mensagem = $mensagemRecebido . ' Continue enviando feedbacks!';
            } elseif ($categoria === 'quiz') {
                $mensagem = $mensagemRecebido . ' Continue respondendo quizzes!';
            } elseif ($categoria === 'desafio') {
                $mensagem = $mensagemRecebido . ' Continue participando de desafios!';
            } elseif ($categoria === 'formacao') {
                $mensagem = $mensagemRecebido . ' Continue estudando!';
            } else {
                // Mensagem genérica para outras categorias
                $mensagem = $mensagemRecebido;
                if (!empty($dadosTransacao['descricao'])) {
                    $mensagem .= ' ' . $dadosTransacao['descricao'];
                }
            }
            
            // Determinar ícone baseado na categoria
            $icone = 'star'; // padrão
            $categoria = isset($dadosTransacao['categoria']) ? strtolower($dadosTransacao['categoria']) : 'sistema';
            
            if ($categoria === 'quiz') {
                $icone = 'quiz';
            } elseif ($categoria === 'desafio') {
                $icone = 'challenge';
            } elseif ($categoria === 'feedback') {
                $icone = 'feedback';
            } elseif ($categoria === 'formacao') {
                $icone = 'education';
            }
            
            // Criar notificação
            $notificacaoModel = new Notificacao();
            $notificacaoModel->criar($usuarioId, $operadorId, array(
                'titulo' => isset($dadosTransacao['titulo']) ? $dadosTransacao['titulo'] : 'Pontos Recebidos',
                'mensagem' => $mensagem,
                'tipo' => $categoria,
                'icone' => $icone,
                'prioridade' => 'media'
            ));
            
            error_log("✅ Notificação criada para usuário {$usuarioId}: {$mensagem}");

            // Motor multi-canal (em paralelo, nao quebra o fluxo legado).
            // Nao usamos a matriz/eventos catalogados aqui para evitar duplicar
            // notificacao in_app, ja que o legado acima criou registro em `notificacoes`.
            // Apenas publicamos o evento de auditoria no motor sem canais novos.
            try {
                require_once __DIR__ . '/NotificacaoHelper.php';
                NotificacaoHelper::publicarEvento('content.concluido', array(
                    'entidade_tipo' => $categoria,
                    'entidade_id' => isset($dadosTransacao['referencia']) ? (int)$dadosTransacao['referencia'] : null,
                    'operador_id' => $operadorId,
                    'titulo' => $dadosTransacao['titulo'] ?? 'Pontos Recebidos',
                    'mensagem' => $mensagem,
                    'override_canais' => array(), // sem canais ativos para evitar duplicar in-app
                    'dedup_key' => 'pontos:' . $usuarioId . ':' . ($dadosTransacao['categoria'] ?? '') . ':' . ($dadosTransacao['referencia'] ?? '') . ':' . date('Y-m-d-H'),
                ), array($usuarioId));
            } catch (\Throwable $e) {
                error_log('NotificacaoHelper content.concluido: ' . $e->getMessage());
            }

        } catch (Exception $e) {
            error_log('⚠️ Erro ao criar notificação de pontos: ' . $e->getMessage());
            // Não interrompe o fluxo se falhar
        }
    }
}
