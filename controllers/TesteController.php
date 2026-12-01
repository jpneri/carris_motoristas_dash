<?php
/**
 * Controller de Teste
 * Compatível com PHP 8.2
 */

class TesteController extends BaseController
{
    /**
     * Exibe a página de teste
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        return $this->render($response, 'teste.twig', [
            'title' => 'Página de Teste',
            'message' => 'Esta é uma página de teste do sistema MVC!',
            'data' => [
                'framework' => 'Slim Framework',
                'template' => 'Twig',
                'css' => 'Bootstrap',
                'php_version' => phpversion()
            ]
        ]);
    }
}

