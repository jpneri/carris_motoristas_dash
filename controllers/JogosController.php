<?php
/**
 * Controller dos Jogos (rotas públicas)
 * Tetris e Cobra — estrutura preparada para implementação futura
 */

class JogosController extends BaseController
{
    /**
     * Hub dos jogos
     */
    public function index($request, $response, $args)
    {
        return $this->render($response, 'jogos/index.twig', [
            'title' => 'Jogos',
            'jogos' => [
                [
                    'nome' => 'Tetris',
                    'slug' => 'tetris',
                    'url' => '/jogos/tetris',
                    'descricao' => 'Encaixe as peças e limpe linhas.',
                ],
                [
                    'nome' => 'Cobra',
                    'slug' => 'cobra',
                    'url' => '/jogos/cobra',
                    'descricao' => 'Guie a cobra e não bata nas paredes.',
                ],
            ],
        ]);
    }

    /**
     * Página do Tetris (placeholder)
     */
    public function tetris($request, $response, $args)
    {
        return $this->render($response, 'jogos/tetris.twig', [
            'title' => 'Tetris',
            'jogo' => 'tetris',
        ]);
    }

    /**
     * Página da Cobra (placeholder)
     */
    public function cobra($request, $response, $args)
    {
        return $this->render($response, 'jogos/cobra.twig', [
            'title' => 'Cobra',
            'jogo' => 'cobra',
        ]);
    }
}
