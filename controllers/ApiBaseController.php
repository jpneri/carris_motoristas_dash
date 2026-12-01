<?php
/**
 * Classe Base para Controllers de API
 * Compatível com PHP 5.6
 */

class ApiBaseController
{
    /**
     * Retorna resposta JSON de sucesso
     * 
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param mixed $data
     * @param string|null $message
     * @param int $statusCode
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function respostaSucesso($response, $data = null, $message = null, $statusCode = 200)
    {
        $body = array('success' => true);
        
        if ($message !== null) {
            $body['message'] = $message;
        }
        
        if ($data !== null) {
            $body['data'] = $data;
        }
        
        $response->getBody()->write(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response
            ->withStatus($statusCode)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Retorna resposta JSON de erro
     * 
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param string $message
     * @param int $statusCode
     * @param array|null $errors
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function respostaErro($response, $message, $statusCode = 400, $errors = null)
    {
        $body = array(
            'success' => false,
            'message' => $message
        );
        
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        
        $response->getBody()->write(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response
            ->withStatus($statusCode)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Retorna resposta JSON paginada
     * 
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $data
     * @param int $total
     * @param int $pagina
     * @param int $porPagina
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function respostaPaginada($response, $data, $total, $pagina, $porPagina)
    {
        $response->getBody()->write(json_encode(array(
            'success' => true,
            'data' => $data,
            'pagination' => array(
                'total' => $total,
                'page' => $pagina,
                'per_page' => $porPagina,
                'total_pages' => ceil($total / $porPagina)
            )
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    /**
     * Valida dados obrigatórios
     * 
     * @param array $dados
     * @param array $camposObrigatorios
     * @return array Array de erros (vazio se não houver erros)
     */
    protected function validarCamposObrigatorios($dados, $camposObrigatorios)
    {
        $erros = array();
        
        foreach ($camposObrigatorios as $campo) {
            if (!isset($dados[$campo]) || empty($dados[$campo])) {
                $erros[$campo] = "O campo {$campo} é obrigatório";
            }
        }
        
        return $erros;
    }
}

