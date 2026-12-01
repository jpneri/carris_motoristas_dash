<?php
/**
 * Controller de Home
 * Compatível com PHP 8.2
 */

class HomeController extends BaseController
{
    /**
     * Exibe a página home
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param \Psr\Http\Message\ResponseInterface $response
     * @param array $args
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function index($request, $response, $args)
    {
        return $this->render($response, 'home.twig', [
            'title' => 'Home - Carris'
        ]);
    }
}

