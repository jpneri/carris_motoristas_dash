<?php
/**
 * Controller de Moedas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../models/Moeda.php';
require_once __DIR__ . '/../config/database.php';

class MoedaController extends BaseController
{
    /**
     * Exibe a página de moedas
     */
    public function index($request, $response, $args)
    {
        $moedaModel = new Moeda();
        
        $estatisticasPrata = $moedaModel->buscarEstatisticasPrata();
        $estatisticasOuro = $moedaModel->buscarEstatisticasOuro();
        
        return $this->render($response, 'moeda.twig', [
            'title' => 'Moedas - Carris',
            'estatisticas_prata' => $estatisticasPrata,
            'estatisticas_ouro' => $estatisticasOuro
        ]);
    }
}

