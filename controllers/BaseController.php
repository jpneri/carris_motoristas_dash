<?php
/**
 * Classe Base para Controllers
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/OperadorConfig.php';

class BaseController
{
    public $view; // Será injetado pelo container

    /**
     * Renderiza um template Twig
     * 
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param string $template Nome do template (ex: 'index.twig')
     * @param array $dados Dados para passar ao template
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function render($response, $template, $dados = [])
    {
        // Adicionar variáveis da sessão aos dados do template
        $dados['usuario_nome'] = $_SESSION['usuario_nome'] ?? '';
        $dados['usuario_email'] = $_SESSION['usuario_email'] ?? '';
        $dados['usuario_apelido'] = $_SESSION['usuario_apelido'] ?? '';
        $dados['usuario_logado'] = $_SESSION['usuario_logado'] ?? false;
        $dados['usuario_permissao'] = $_SESSION['usuario_permissao'] ?? '';
        $dados['usuario_permissao_nome'] = $_SESSION['usuario_permissao_nome'] ?? '';
        $dados['usuario_tipo'] = $_SESSION['usuario_tipo'] ?? '';
        $dados['usuario_id'] = $_SESSION['usuario_id'] ?? '';
        $dados['usuario_operadores_ids'] = $_SESSION['operadores_ids'] ?? [];

        if (!array_key_exists('operadores_configurados', $dados)) {
            $dados['operadores_configurados'] = $this->getOperadoresConfigurados();
        }
        
        return $this->view->render($response, $template, $dados);
    }

    /**
     * Retorna os operadores configurados com base nas áreas definidas
     * 
     * @return array
     */
    protected function getOperadoresConfigurados(): array
    {
        try {
            $operadorConfigModel = new OperadorConfig();
            return $operadorConfigModel->listarOperadoresConfigurados();
        } catch (Exception $e) {
            error_log('[BaseController] getOperadoresConfigurados: ' . $e->getMessage());
            return [];
        }
    }
}

