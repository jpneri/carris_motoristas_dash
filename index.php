<?php
/**
 * Ponto de Entrada da Aplicação
 * Carrega o bootstrap e configura as rotas
 */

// Configurar encoding UTF-8
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
mb_regex_encoding('UTF-8');

// Definir locale para UTF-8
setlocale(LC_ALL, 'pt_PT.UTF-8', 'pt_BR.UTF-8', 'en_US.UTF-8');

require_once 'vendor/autoload.php';

// Carregar configuração do banco de dados
require_once __DIR__ . '/config/database.php';

// Carregar bootstrap e obter a aplicação configurada
$app = require_once __DIR__ . '/bootstrap.php';

// Carregar e configurar rotas
require_once __DIR__ . '/routes.php';
configurarRotas($app);

// Executar aplicação
$app->run();
