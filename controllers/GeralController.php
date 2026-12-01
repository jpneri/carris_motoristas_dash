<?php
/**
 * Controller de Operadoras
 * Compatível com PHP 8.2
 */

class GeralController extends BaseController
{
    /**
     * Exibe a página de operadoras
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        return $this->render($response, 'geral.twig', [
            'title' => 'Operadoras - Carris'
        ]);
    }
}

