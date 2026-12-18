<?php
/**
 * Bootstrap da Aplicação
 * Configuração do container, Twig e carregamento de controllers
 */

use Slim\App;
use Slim\Container;
use Slim\Views\Twig;
use Slim\Views\TwigExtension;

// Iniciar sessão se ainda não foi iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Carrega variáveis de ambiente (.env) e define o modo de depuração
require_once __DIR__ . '/config/env.php';
$appDebug = filter_var((string) app_env('APP_DEBUG', '0'), FILTER_VALIDATE_BOOLEAN);

// Em producao, falhar explicitamente se faltar configuracao obrigatoria.
if (app_env('APP_ENV', 'production') === 'production') {
    $obrigatorias = ['APP_URL', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'JWT_SECRET', 'REMEMBER_ME_SECRET'];
    foreach ($obrigatorias as $chave) {
        if ((string) app_env($chave, '') === '') {
            throw new RuntimeException('Variavel de ambiente obrigatoria nao configurada: ' . $chave);
        }
    }
}

// Configuração do container
$container = new Container([
    'settings' => [
        'displayErrorDetails' => $appDebug,
        'determineRouteBeforeAppMiddleware' => false,
        'outputBuffering' => false,
        'addContentLengthHeader' => false,
        'routerCacheFile' => false,
    ]
]);

// Exibição de erros apenas quando APP_DEBUG=true
ini_set('display_errors', $appDebug ? '1' : '0');
ini_set('display_startup_errors', $appDebug ? '1' : '0');

// Suprimir avisos de depreciação (E_DEPRECATED) do Slim Framework 3
// que não é totalmente compatível com PHP 8.1+
// Manter outros erros visíveis para debug
error_reporting(E_ALL & ~E_DEPRECATED);

// Handler personalizado para filtrar avisos de depreciação do Slim
$originalErrorHandler = set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$originalErrorHandler) {
    // Suprimir avisos de depreciação do Slim Framework
    if ($errno === E_DEPRECATED && 
        (strpos($errfile, 'vendor/slim/slim') !== false || 
         strpos($errfile, 'Slim\\Collection') !== false ||
         strpos($errstr, 'Return type of Slim\\') !== false)) {
        return true; // Suprimir o aviso
    }
    
    // Para outros erros, usar o handler padrão ou anterior
    if ($originalErrorHandler) {
        return call_user_func($originalErrorHandler, $errno, $errstr, $errfile, $errline);
    }
    
    return false; // Usar handler padrão do PHP
});

// Configurar handler de erros personalizado para mostrar detalhes completos
$container['errorHandler'] = function ($container) {
    return function ($request, $response, $exception) use ($container, $appDebug) {
        $statusCode = 500;
        
        // Verificar se é uma exceção HTTP do Slim
        if (method_exists($exception, 'getCode')) {
            $code = $exception->getCode();
            // Validar se é um código HTTP válido (número inteiro entre 400 e 599)
            // Ignorar códigos SQL (strings como '42S22') ou outros códigos inválidos
            if (is_int($code) && $code >= 400 && $code < 600) {
                $statusCode = $code;
            }
        }
        
        $error = ['error' => true, 'message' => 'Erro interno'];
        if ($appDebug) {
            $error = [
                'error' => true,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
                'type' => get_class($exception)
            ];
        }
        
        // Log do erro
        error_log('Slim Error: ' . json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        // Verificar se a requisição espera JSON ou HTML
        $acceptHeader = $request->getHeaderLine('Accept');
        $isJsonRequest = strpos($acceptHeader, 'application/json') !== false || 
                        strpos($request->getHeaderLine('Content-Type'), 'application/json') !== false;
        
        if ($isJsonRequest) {
            // Retornar resposta JSON com detalhes do erro
            $response = $response->withStatus($statusCode)
                ->withHeader('Content-Type', 'application/json; charset=utf-8');
            
            $response->getBody()->write(json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            // Retornar resposta HTML com detalhes do erro
            $response = $response->withStatus($statusCode)
                ->withHeader('Content-Type', 'text/html; charset=utf-8');
            
            $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Erro ' . $statusCode . '</title>';
            $html .= '<style>body{font-family:Arial,sans-serif;padding:20px;background:#f5f5f5;}';
            $html .= '.error-box{background:#fff;border:1px solid #ddd;border-radius:5px;padding:20px;margin:20px 0;}';
            $html .= 'h1{color:#d32f2f;margin-top:0;}pre{background:#f5f5f5;padding:10px;border-radius:3px;overflow-x:auto;}</style></head><body>';
            $html .= '<div class="error-box"><h1>Erro ' . $statusCode . '</h1>';
            if ($appDebug) {
                $html .= '<p><strong>Mensagem:</strong> ' . htmlspecialchars($exception->getMessage()) . '</p>';
                $html .= '<p><strong>Arquivo:</strong> ' . htmlspecialchars($exception->getFile()) . '</p>';
                $html .= '<p><strong>Linha:</strong> ' . $exception->getLine() . '</p>';
                $html .= '<p><strong>Tipo:</strong> ' . htmlspecialchars(get_class($exception)) . '</p>';
                $html .= '<h3>Stack Trace:</h3><pre>' . htmlspecialchars($exception->getTraceAsString()) . '</pre>';
            } else {
                $html .= '<p>Ocorreu um erro interno. Tente novamente mais tarde.</p>';
            }
            $html .= '</div></body></html>';
            
            $response->getBody()->write($html);
        }
        
        return $response;
    };
};

// Configurar handler de erros PHP
$container['phpErrorHandler'] = function ($container) {
    return function ($request, $response, $error) use ($container) {
        $errorData = [
            'error' => true,
            'message' => $error->getMessage(),
            'file' => $error->getFile(),
            'line' => $error->getLine(),
            'type' => get_class($error)
        ];
        
        // Log do erro
        error_log('PHP Error: ' . json_encode($errorData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        $response = $response->withStatus(500)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        
        $response->getBody()->write(json_encode($errorData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response;
    };
};

// Carregar helpers
require_once __DIR__ . '/helpers/AssetHelper.php';

// Configuração do Twig
$container['view'] = function ($container) {
    $view = new Twig('templates', [
        'cache' => false, // Desabilitar cache para desenvolvimento
        'debug' => true,
        'auto_reload' => true
    ]);
    
    // Adicionar extensões
    $view->addExtension(new TwigExtension(
        $container['router'],
        $container['request']->getUri()
    ));
    
    // Adicionar função global para versionamento de assets
    $twig = $view->getEnvironment();
    $twig->addFunction(new \Twig\TwigFunction('asset', function ($path) {
        return AssetHelper::asset($path);
    }));
    $twig->addFunction(new \Twig\TwigFunction('game_asset', function ($path) {
        return AssetHelper::gameAsset($path);
    }));
    
    return $view;
};

// Criar aplicação Slim
$app = new App($container);

// Nota: No Slim 3, o parsing do body é feito automaticamente pelo framework
// Para multipart/form-data e application/x-www-form-urlencoded, os dados
// são automaticamente disponibilizados em $_POST e getParsedBody()
// Para JSON, é necessário fazer o parsing manualmente nos controllers

// Carregar models
require_once __DIR__ . '/models/XpGainRule.php';

// Carregar middleware
require_once __DIR__ . '/middleware/AuthMiddleware.php';
require_once __DIR__ . '/middleware/ApiAuthMiddleware.php';

// Aplicar middleware de autenticação globalmente
$app->add(new AuthMiddleware());

// Carregar controllers
require_once __DIR__ . '/controllers/BaseController.php';
require_once __DIR__ . '/controllers/ApiBaseController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/ApiAuthController.php';
require_once __DIR__ . '/controllers/DashboardController.php';
require_once __DIR__ . '/controllers/TesteController.php';
require_once __DIR__ . '/controllers/JogosController.php';
require_once __DIR__ . '/controllers/AdministracaoController.php';
require_once __DIR__ . '/controllers/AplicacaoController.php';
require_once __DIR__ . '/controllers/FeedbackController.php';
require_once __DIR__ . '/controllers/QuizController.php';
require_once __DIR__ . '/controllers/DesafioController.php';
require_once __DIR__ . '/controllers/FormacaoController.php';
require_once __DIR__ . '/controllers/RecompensaController.php';
require_once __DIR__ . '/controllers/CategoriaFormacaoController.php';
require_once __DIR__ . '/controllers/CategoriaRecompensaController.php';
require_once __DIR__ . '/controllers/MoedaController.php';
require_once __DIR__ . '/controllers/TrocaController.php';
require_once __DIR__ . '/controllers/ProfileController.php';
require_once __DIR__ . '/controllers/GeralController.php';
require_once __DIR__ . '/controllers/ConfiguracaoController.php';
require_once __DIR__ . '/controllers/HomeController.php';
require_once __DIR__ . '/controllers/TransacaoController.php';
require_once __DIR__ . '/controllers/NotificacaoController.php';
require_once __DIR__ . '/controllers/UsuarioController.php';
require_once __DIR__ . '/controllers/EquipeController.php';
require_once __DIR__ . '/controllers/DesafioGrupoController.php';
require_once __DIR__ . '/controllers/NotificacaoPreferenciaController.php';
require_once __DIR__ . '/controllers/NotificacaoTemplateController.php';
require_once __DIR__ . '/controllers/NotificacaoCampanhaController.php';

// Função auxiliar para configurar controllers no container
$configurarController = function ($nomeController) {
    return function ($container) use ($nomeController) {
        $controller = new $nomeController();
        $controller->view = $container['view'];
        return $controller;
    };
};

// Configurar todos os controllers no container
$container['AuthController'] = $configurarController('AuthController');
$container['ApiAuthController'] = function ($container) {
    return new ApiAuthController();
};
$container['DashboardController'] = $configurarController('DashboardController');
$container['TesteController'] = $configurarController('TesteController');
$container['JogosController'] = $configurarController('JogosController');
$container['AdministracaoController'] = $configurarController('AdministracaoController');
$container['AplicacaoController'] = $configurarController('AplicacaoController');
$container['FeedbackController'] = $configurarController('FeedbackController');
$container['QuizController'] = $configurarController('QuizController');
$container['DesafioController'] = $configurarController('DesafioController');
$container['FormacaoController'] = $configurarController('FormacaoController');
$container['RecompensaController'] = $configurarController('RecompensaController');
$container['CategoriaFormacaoController'] = $configurarController('CategoriaFormacaoController');
$container['CategoriaRecompensaController'] = $configurarController('CategoriaRecompensaController');
$container['MoedaController'] = $configurarController('MoedaController');
$container['TrocaController'] = $configurarController('TrocaController');
$container['ProfileController'] = $configurarController('ProfileController');
$container['GeralController'] = $configurarController('GeralController');
$container['ConfiguracaoController'] = $configurarController('ConfiguracaoController');
$container['HomeController'] = $configurarController('HomeController');
$container['TransacaoController'] = function ($container) {
    return new TransacaoController();
};
$container['UsuarioController'] = function ($container) {
    return new UsuarioController();
};
$container['NotificacaoController'] = function ($container) {
    return new NotificacaoController();
};
$container['EquipeController'] = function ($container) {
    return new EquipeController();
};
$container['DesafioGrupoController'] = function ($container) {
    return new DesafioGrupoController();
};
$container['NotificacaoPreferenciaController'] = function ($container) {
    return new NotificacaoPreferenciaController();
};
$container['NotificacaoTemplateController'] = function ($container) {
    return new NotificacaoTemplateController();
};
$container['NotificacaoCampanhaController'] = function ($container) {
    return new NotificacaoCampanhaController();
};

// Handler personalizado para erro 404
$container['notFoundHandler'] = function ($container) {
    return function ($request, $response) use ($container) {
        $view = $container['view'];
        return $view->render($response, '404.twig', [
            'title' => 'Página Não Encontrada - Carris'
        ])->withStatus(404);
    };
};

// Retornar a aplicação configurada
return $app;
