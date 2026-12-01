<?php
/**
 * Rotas da Aplicação
 * Define todas as rotas do sistema
 */

use Slim\App;

require_once __DIR__ . '/config/env.php';

/**
 * Configura todas as rotas da aplicação
 * 
 * @param App $app Instância da aplicação Slim
 * @return void
 */
function configurarRotas(App $app)
{
    // ============================================
    // ROTAS PRINCIPAIS
    // ============================================

    // Rota principal - Dashboard
    $app->get('/', 'DashboardController:index');

    // Rota de teste
    $app->get('/teste', 'TesteController:index');

    // ============================================
    // ROTAS PÚBLICAS — JOGOS (sem autenticação)
    // ============================================
    $app->get('/jogos', 'JogosController:index');
    $app->get('/jogos/tetris', 'JogosController:tetris');
    $app->get('/jogos/cobra', 'JogosController:cobra');

    // Rota - Utilizadores da Administração
    $app->get('/administracao', 'AdministracaoController:index');

    // Rota - Utilizadores da Aplicação
    $app->get('/aplicacao', 'AplicacaoController:index');

    // Página de listagem de feedbacks (GET)
    $app->get('/feedback', 'FeedbackController:index');
    
    // Página de detalhes do feedback (GET)
    $app->get('/feedback/{id}', 'FeedbackController:detail');

    // Página de listagem de quizzes (GET)
    $app->get('/quiz', 'QuizController:index');
    
    // Página de detalhes do quiz (GET)
    $app->get('/quiz/{id}', 'QuizController:detail');

    // Página de listagem de desafios (GET)
    $app->get('/desafio', 'DesafioController:index');
    
    // Rota para página de detalhes do desafio
    $app->get('/desafio/{id}', 'DesafioController:detail');

    // Rota - Formações
    $app->get('/formacao', 'FormacaoController:index');
    
    // Rota - Categorias de Formações (deve vir ANTES da rota dinâmica /formacao/{id})
    $app->get('/formacao/categoria', 'CategoriaFormacaoController:index');
    
    // Rota - Detalhes da Formação (deve vir DEPOIS das rotas estáticas)
    $app->get('/formacao/{id}', 'FormacaoController:detail');
    
    // Rota - Edição da Formação (dashboard)
    $app->get('/dashboard/formacao/{id}/editar', 'FormacaoController:editar');

    // Rota - Recompensas
    $app->get('/recompensa', 'RecompensaController:index');
    
    // Rota - Categorias de Recompensas (deve vir ANTES da rota dinâmica /recompensa/{id})
    $app->get('/recompensa/categoria', 'CategoriaRecompensaController:index');
    
    // Rota para exportação de recompensas (deve vir ANTES da rota dinâmica /recompensa/{id})
    $app->get('/recompensa/exportar', 'RecompensaController:exportar');
    
    // Rota para página de detalhes da recompensa (deve vir DEPOIS das rotas estáticas)
    $app->get('/recompensa/{id}', 'RecompensaController:detail');
    
    // ROTAS DE RECOMPENSAS (CRUD) - Dashboard
    $app->get('/dashboard/api/recompensa/{id}', 'RecompensaController:show');
    $app->post('/recompensa/store', 'RecompensaController:store');
    $app->post('/recompensa/update/{id}', 'RecompensaController:update');
    $app->post('/recompensa/delete/{id}', 'RecompensaController:delete');
    
    // ROTAS DE CATEGORIAS DE RECOMPENSAS (CRUD) - Dashboard
    $app->get('/dashboard/api/categoria-recompensa/{id}', 'CategoriaRecompensaController:show');
    $app->get('/dashboard/api/categoria-recompensa/listar/ativas', 'CategoriaRecompensaController:listarAtivas');
    $app->post('/categoria-recompensa/store', 'CategoriaRecompensaController:store');
    $app->post('/categoria-recompensa/update/{id}', 'CategoriaRecompensaController:update');
    $app->post('/categoria-recompensa/delete/{id}', 'CategoriaRecompensaController:delete');

    // ROTAS DE CATEGORIAS DE FORMAÇÕES (CRUD) - Dashboard
    $app->get('/dashboard/api/categoria-formacao/{id}', 'CategoriaFormacaoController:show');
    $app->post('/categoria-formacao/store', 'CategoriaFormacaoController:store');
    $app->post('/categoria-formacao/update/{id}', 'CategoriaFormacaoController:update');
    $app->post('/categoria-formacao/delete/{id}', 'CategoriaFormacaoController:delete');
    $app->get('/categoria-formacao/exportar', 'CategoriaFormacaoController:exportar');

    // Rota - Moedas
    $app->get('/moeda', 'MoedaController:index');
    
    // Rota - Configurações
    $app->get('/configuracao', 'ConfiguracaoController:index');
    
    // ROTAS DE XP GAIN RULES (CRUD) - Dashboard
    $app->get('/dashboard/api/xp-gain-rules', 'ConfiguracaoController:listarRegrasXP');
    $app->post('/dashboard/api/xp-gain-rules/update', 'ConfiguracaoController:atualizarRegrasXP');
    
    // ROTAS DE CONFIGURAÇÕES DE MOEDAS (CRUD) - Dashboard
    $app->get('/dashboard/api/moeda-config/{tipo}', 'ConfiguracaoController:buscarMoedaConfig');
    $app->post('/dashboard/api/moeda-config/{tipo}/update', 'ConfiguracaoController:atualizarMoedaConfig');
    
    // ROTAS DE CONFIGURAÇÕES DE OPERADORES (CRUD) - Dashboard
    $app->get('/dashboard/api/operador-config', 'ConfiguracaoController:buscarOperadorConfig');
    $app->post('/dashboard/api/operador-config/update', 'ConfiguracaoController:atualizarOperadorConfig');
    
    // ROTAS DE TEXTOS PADRÕES (CRUD) - Dashboard (apenas Super Admin)
    $app->get('/dashboard/api/textos-padroes', 'ConfiguracaoController:listarTextosPadroes');
    $app->post('/dashboard/api/textos-padroes/{chave}/update', 'ConfiguracaoController:atualizarTextoPadrao');
    
    // ROTAS DE CONFIGURAÇÕES DE NOTIFICAÇÕES (CRUD) - Dashboard (apenas Super Admin)
    $app->get('/dashboard/api/configuracoes-notificacoes', 'ConfiguracaoController:listarConfiguracoesNotificacoes');
    $app->post('/dashboard/api/configuracoes-notificacoes/{tipo}/update', 'ConfiguracaoController:atualizarConfiguracaoNotificacao');
    
    // Rota - Trocas
    $app->get('/troca', 'TrocaController:index');
    
    // Rota para página de detalhes da troca
    $app->get('/troca/{id}', 'TrocaController:detail');
    
    // ROTAS DE TROCAS (CRUD) - Dashboard
    $app->post('/dashboard/api/troca', 'TrocaController:store');
    // Rotas auxiliares (devem vir antes das rotas dinâmicas {id})
    $app->get('/dashboard/api/troca/categorias/{tipo}', 'TrocaController:buscarCategoriasPorTipo');
    $app->get('/dashboard/api/troca/recompensas/{categoria_id}', 'TrocaController:buscarRecompensasPorCategoria');
    $app->get('/dashboard/api/troca/recompensa/{recompensa_id}/info', 'TrocaController:buscarInfoRecompensa');
    $app->get('/dashboard/api/troca/usuarios/{operador_id}', 'TrocaController:buscarUsuariosPorOperador');
    // Rotas dinâmicas
    $app->get('/dashboard/api/troca/{id}', 'TrocaController:show');
    $app->post('/dashboard/api/troca/{id}', 'TrocaController:update');
    $app->delete('/dashboard/api/troca/{id}', 'TrocaController:delete');

    // Rota - Perfil do Usuário
    $app->get('/profile', 'ProfileController:index');
    
    // ROTAS DE PERFIL - Dashboard
    $app->post('/dashboard/api/profile/atualizar', 'ProfileController:atualizarPerfil');
    $app->get('/dashboard/api/profile/pontos', 'ProfileController:visualizarPontos');
    $app->get('/dashboard/api/profile/trocas', 'ProfileController:historicoTrocas');

    // ============================================
    // ROTAS DE AUTENTICAÇÃO DO DASHBOARD
    // ============================================

    // Rota - Exibir formulário de login (GET)
    $app->get('/login', 'AuthController:exibirLogin');

    // Rota - Processar login (POST)
    $app->post('/login', 'AuthController:processarLogin');

    // Rota - Logout
    $app->get('/logout', 'AuthController:logout');

    // ============================================
    // ROTAS DA API DO DASHBOARD (INTERNAS)
    // Autenticação: Sessão (AuthMiddleware global)
    // ============================================

    // ROTAS DE FUNCIONÁRIOS (CRUD) - Dashboard
    $app->get('/dashboard/api/administracao/{id}', 'AdministracaoController:show');
    $app->post('/dashboard/api/administracao', 'AdministracaoController:store');
    $app->post('/dashboard/api/administracao/{id}', 'AdministracaoController:update');
    $app->delete('/dashboard/api/administracao/{id}', 'AdministracaoController:delete');

    // ROTAS DE CLIENTES (CRUD) - Dashboard
    $app->get('/dashboard/api/aplicacao/{id}', 'AplicacaoController:show');
    $app->post('/dashboard/api/aplicacao', 'AplicacaoController:store');
    $app->post('/dashboard/api/aplicacao/{id}', 'AplicacaoController:update');
    $app->delete('/dashboard/api/aplicacao/{id}', 'AplicacaoController:delete');
    
    // ROTAS DE COLABORADORES - Dashboard (Operador)
    $app->get('/dashboard/api/colaboradores/pontos', 'AplicacaoController:monitorarPontos');
    $app->get('/dashboard/api/colaboradores/trocas', 'TrocaController:historicoTrocasColaboradores');
    $app->post('/dashboard/api/colaboradores/notificar', 'NotificacaoController:enviarNotificacaoColaboradores');

    // ROTAS DE FEEDBACK (CRUD) - Dashboard
    $app->get('/dashboard/api/feedback/{id}', 'FeedbackController:show');
    $app->get('/dashboard/api/feedback/{id}/resposta/{usuario_id}', 'FeedbackController:getRespostaUsuario');
    $app->post('/dashboard/api/feedback', 'FeedbackController:store');
    $app->post('/dashboard/api/feedback/{id}', 'FeedbackController:update');
    $app->put('/dashboard/api/feedback/{id}', 'FeedbackController:update');
    $app->delete('/dashboard/api/feedback/{id}', 'FeedbackController:delete');
    $app->post('/dashboard/api/feedback/{id}/status', 'FeedbackController:updateStatus');
    $app->post('/dashboard/api/feedback/{id}/status/direct', 'FeedbackController:updateStatusDirect');
    
    // ROTAS DE PERGUNTAS DE FEEDBACK (CRUD) - Dashboard
    $app->post('/dashboard/api/feedback/{id}/pergunta', 'FeedbackController:criarPergunta');
    $app->put('/dashboard/api/feedback/{id}/pergunta/{pergunta_id}', 'FeedbackController:atualizarPergunta');
    $app->delete('/dashboard/api/feedback/{id}/pergunta/{pergunta_id}', 'FeedbackController:excluirPergunta');
    $app->put('/dashboard/api/feedback/{id}/perguntas/reordenar', 'FeedbackController:reordenarPerguntas');
    $app->post('/dashboard/api/feedback/{id}/pergunta/{pergunta_id}/opcao', 'FeedbackController:adicionarOpcao');
    $app->delete('/dashboard/api/feedback/{id}/pergunta/{pergunta_id}/opcao/{opcao_id}', 'FeedbackController:removerOpcao');
    
    // ROTAS DE EXPORTAÇÃO DE RESPOSTAS - Dashboard
    $app->get('/dashboard/api/feedback/{id}/respostas/exportar', 'FeedbackController:exportarRespostas');
    
    // ROTAS DE RELATÓRIO - Dashboard
    $app->get('/dashboard/api/feedback/{id}/relatorio', 'FeedbackController:getRelatorio');

    // ROTAS DE QUIZ (CRUD) - Dashboard
    $app->get('/dashboard/api/quiz/{id}', 'QuizController:show');
    $app->post('/dashboard/api/quiz', 'QuizController:store');
    $app->post('/dashboard/api/quiz/{id}', 'QuizController:update');
    $app->put('/dashboard/api/quiz/{id}', 'QuizController:update');
    $app->delete('/dashboard/api/quiz/{id}', 'QuizController:delete');
    $app->post('/dashboard/api/quiz/{id}/status/direct', 'QuizController:updateStatusDirect');
    
    // ROTAS DE PERGUNTAS DE QUIZ (CRUD) - Dashboard
    $app->post('/dashboard/api/quiz/{id}/pergunta', 'QuizController:criarPergunta');
    $app->put('/dashboard/api/quiz/pergunta/{id}', 'QuizController:atualizarPergunta');
    $app->delete('/dashboard/api/quiz/pergunta/{id}', 'QuizController:excluirPergunta');
    
    // ROTAS DE RESPOSTAS DE QUIZ - Dashboard
    $app->get('/dashboard/api/quiz/{id}/resposta/{usuario_id}', 'QuizController:visualizarResposta');
    $app->get('/dashboard/api/quiz/{id}/respostas/exportar', 'QuizController:exportarRespostas');

    // ROTAS DE DESAFIO (CRUD) - Dashboard
    $app->get('/dashboard/api/desafio/{id}', 'DesafioController:show');
    $app->post('/dashboard/api/desafio', 'DesafioController:store');
    $app->post('/dashboard/api/desafio/{id}', 'DesafioController:update');
    $app->put('/dashboard/api/desafio/{id}', 'DesafioController:update');
    $app->delete('/dashboard/api/desafio/{id}', 'DesafioController:delete');
    $app->post('/dashboard/api/desafio/{id}/status/direct', 'DesafioController:updateStatusDirect');
    
    // ROTAS DE PERGUNTAS DE DESAFIO (CRUD) - Dashboard
    $app->post('/dashboard/api/desafio/{id}/pergunta', 'DesafioController:criarPergunta');
    $app->put('/dashboard/api/desafio/pergunta/{id}', 'DesafioController:atualizarPergunta');
    $app->delete('/dashboard/api/desafio/pergunta/{id}', 'DesafioController:excluirPergunta');
    $app->put('/dashboard/api/desafio/{id}/perguntas/reordenar', 'DesafioController:reordenarPerguntas');
    $app->post('/dashboard/api/desafio/{id}/pergunta/{pergunta_id}/opcao', 'DesafioController:adicionarOpcao');
    $app->delete('/dashboard/api/desafio/{id}/pergunta/{pergunta_id}/opcao/{opcao_id}', 'DesafioController:removerOpcao');
    
    // ROTAS DE RESPOSTAS DE DESAFIO - Dashboard
    $app->get('/dashboard/api/desafio/{id}/resposta/{usuario_id}', 'DesafioController:visualizarResposta');
    $app->put('/dashboard/api/desafio/{id}/resposta/{usuario_id}', 'DesafioController:atualizarResposta');
    $app->get('/dashboard/api/desafio/{id}/respostas/exportar', 'DesafioController:exportarRespostas');

    // ROTAS DE FORMAÇÃO (CRUD) - Dashboard
    $app->get('/dashboard/api/formacao/{id}', 'FormacaoController:show');
    $app->post('/dashboard/api/formacao', 'FormacaoController:store');
    $app->post('/dashboard/api/formacao/{id}', 'FormacaoController:update');
    $app->put('/dashboard/api/formacao/{id}', 'FormacaoController:update');
    $app->delete('/dashboard/api/formacao/{id}', 'FormacaoController:delete');
    $app->post('/dashboard/api/formacao/{id}/status/direct', 'FormacaoController:updateStatusDirect');
    
    // ROTAS DE MÓDULOS DE FORMAÇÃO (CRUD) - Dashboard
    $app->post('/dashboard/api/formacao/{id}/modulo', 'FormacaoController:criarModulo');
    $app->put('/dashboard/api/formacao/modulo/{id}', 'FormacaoController:atualizarModulo');
    $app->delete('/dashboard/api/formacao/modulo/{id}', 'FormacaoController:excluirModulo');
    $app->put('/dashboard/api/formacao/{id}/modulos/reordenar', 'FormacaoController:reordenarModulos');
    
    // ROTAS DE AULAS DE FORMAÇÃO (CRUD) - Dashboard
    $app->post('/dashboard/api/formacao/modulo/{modulo_id}/aula', 'FormacaoController:criarAula');
    $app->put('/dashboard/api/formacao/aula/{id}', 'FormacaoController:atualizarAula');
    $app->delete('/dashboard/api/formacao/aula/{id}', 'FormacaoController:excluirAula');
    $app->post('/dashboard/api/formacao/aula/{id}/arquivo', 'FormacaoController:adicionarArquivoAula');
    $app->delete('/dashboard/api/formacao/aula/arquivo/{id}', 'FormacaoController:removerArquivoAula');
    
    // ROTAS DE QUIZ DE FORMAÇÃO (CRUD) - Dashboard
    $app->post('/dashboard/api/formacao/{id}/quiz/pergunta', 'FormacaoController:criarPerguntaQuiz');
    $app->put('/dashboard/api/formacao/quiz/pergunta/{id}', 'FormacaoController:atualizarPerguntaQuiz');
    $app->delete('/dashboard/api/formacao/quiz/pergunta/{id}', 'FormacaoController:excluirPerguntaQuiz');
    
    // ROTAS DE RESPOSTAS E INSCRITOS DE FORMAÇÃO - Dashboard
    $app->get('/dashboard/api/formacao/{id}/respostas', 'FormacaoController:buscarRespostas');
    $app->get('/dashboard/api/formacao/resposta/{inscricao_id}', 'FormacaoController:detalheResposta');
    $app->get('/dashboard/api/formacao/{id}/inscritos', 'FormacaoController:buscarInscritos');
    $app->get('/dashboard/api/formacao/{id}/respostas/exportar', 'FormacaoController:exportarRespostas');
    
    // ROTAS DE RELATÓRIO DE FORMAÇÃO - Dashboard
    $app->get('/dashboard/api/formacao/{id}/relatorio', 'FormacaoController:getRelatorio');

    // ============================================
    // ROTAS DE API REST EXTERNA
    // Autenticação: Bearer Token (ApiAuthMiddleware)
    // ============================================ 

    // ROTAS DE AUTENTICAÇÃO API
    $app->post('/api/auth/login', 'ApiAuthController:login');
    
    // Rotas protegidas de autenticação
    $app->get('/api/auth/me', 'ApiAuthController:me')
        ->add(new ApiAuthMiddleware());
    
    // Validação de token (protegida)
    $app->get('/api/auth/validate', 'ApiAuthController:validate')
        ->add(new ApiAuthMiddleware());
    
    // Logout (protegida)
    $app->post('/api/auth/logout', 'ApiAuthController:logout')
        ->add(new ApiAuthMiddleware());

    // Atualizar gamificação (protegida)
    $app->put('/api/auth/gamificacao', 'ApiAuthController:atualizarGamificacao')
        ->add(new ApiAuthMiddleware());
    
    // Atualizar dispositivo (protegida)
    $app->put('/api/auth/dispositivo', 'ApiAuthController:atualizarDispositivo')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE TRANSAÇÕES - API Externa
    $app->get('/api/transacoes', 'TransacaoController:list')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE NOTIFICAÇÕES - API Externa
    // IMPORTANTE: rotas estaticas (preferencias, contador, ler-varias) DEVEM
    // vir ANTES das rotas com placeholder /{id}, caso contrario o FastRoute
    // (Slim/nikic) acusa "Static route shadowed by variable route" e quebra.
    $app->get('/api/notificacoes', 'NotificacaoController:listar')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/notificacoes/contador', 'NotificacaoController:contador')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE PREFERENCIAS DE NOTIFICACAO - API Externa (cliente)
    // (Devem vir antes de /api/notificacoes/{id} para nao serem capturadas)
    $app->get('/api/notificacoes/preferencias', 'NotificacaoPreferenciaController:listar')
        ->add(new ApiAuthMiddleware());
    $app->put('/api/notificacoes/preferencias', 'NotificacaoPreferenciaController:atualizar')
        ->add(new ApiAuthMiddleware());

    // Estatica antes da variavel /{id}/ler
    $app->put('/api/notificacoes/ler-varias', 'NotificacaoController:marcarMultiplasComoLidas')
        ->add(new ApiAuthMiddleware());

    // Rotas dinamicas (com placeholder)
    $app->get('/api/notificacoes/{id}', 'NotificacaoController:buscar')
        ->add(new ApiAuthMiddleware());
    $app->put('/api/notificacoes/{id}/ler', 'NotificacaoController:marcarComoLida')
        ->add(new ApiAuthMiddleware());
    $app->delete('/api/notificacoes/{id}', 'NotificacaoController:deletar')
        ->add(new ApiAuthMiddleware());
    $app->delete('/api/notificacoes', 'NotificacaoController:deletarMultiplas')
        ->add(new ApiAuthMiddleware());

    // ROTAS DO MOTOR DE NOTIFICACOES - Dashboard (Operador / Super Admin)
    // (Estaticas antes das variaveis: dispatches/templates antes de /{id})
    $app->post('/dashboard/api/notificacoes/campanha', 'NotificacaoCampanhaController:criar');
    $app->get('/dashboard/api/notificacoes/dispatches', 'NotificacaoCampanhaController:listarDispatches');
    $app->get('/dashboard/api/notificacoes/templates/opcoes', 'NotificacaoTemplateController:opcoes');
    $app->get('/dashboard/api/notificacoes/templates', 'NotificacaoTemplateController:listar');
    $app->post('/dashboard/api/notificacoes/templates', 'NotificacaoTemplateController:criar');
    $app->delete('/dashboard/api/notificacoes/templates/{id}', 'NotificacaoTemplateController:apagar');
    // Variaveis depois
    $app->get('/dashboard/api/notificacoes/dispatches/{id}/tentativas', 'NotificacaoCampanhaController:tentativasPorDispatch');
    $app->put('/dashboard/api/notificacoes/templates/{id}', 'NotificacaoTemplateController:atualizar');

    // ROTAS DE FEEDBACK - API Externa
    $app->get('/api/feedback', 'FeedbackController:list')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/feedback/{id}/perguntas', 'FeedbackController:perguntas')
        ->add(new ApiAuthMiddleware());
    $app->post('/api/feedback/{id}/responder', 'FeedbackController:responder')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE QUIZ - API Externa
    $app->get('/api/quiz', 'QuizController:list')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/quiz/{id}/perguntas', 'QuizController:perguntas')
        ->add(new ApiAuthMiddleware());
    $app->post('/api/quiz/{id}/responder', 'QuizController:responder')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE DESAFIO - API Externa
    $app->get('/api/desafio', 'DesafioController:list')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/desafio/{id}/perguntas', 'DesafioController:perguntas')
        ->add(new ApiAuthMiddleware());
    $app->post('/api/desafio/{id}/responder', 'DesafioController:responder')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE USUÁRIOS - API Externa
    $app->get('/api/usuarios', 'UsuarioController:list')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE FORMAÇÃO - API Externa
    // IMPORTANTE: Rotas estáticas devem vir ANTES de rotas variáveis
    
    // Listar categorias de formação
    $app->get('/api/formacao/categorias', 'FormacaoController:listarCategorias')
        ->add(new ApiAuthMiddleware());
    
    // Formações disponíveis para inscrição (não inscritas)
    $app->get('/api/formacoes/disponiveis', 'FormacaoController:disponiveis')
        ->add(new ApiAuthMiddleware());
    
    // Meus cursos (formações inscritas)
    $app->get('/api/formacoes/meus-cursos', 'FormacaoController:meusCursos')
        ->add(new ApiAuthMiddleware());
    
    // Conteúdo completo da formação (só se inscrito)
    $app->get('/api/formacoes/{id}/conteudo', 'FormacaoController:conteudo')
        ->add(new ApiAuthMiddleware());
    
    // Quiz da formação
    $app->get('/api/formacoes/{id}/quiz', 'FormacaoController:quiz')
        ->add(new ApiAuthMiddleware());
    
    // Responder quiz da formação
    $app->post('/api/formacoes/{id}/quiz/responder', 'FormacaoController:responderQuiz')
        ->add(new ApiAuthMiddleware());
    
    // Inscrever em formação
    $app->post('/api/formacoes/{id}/inscrever', 'FormacaoController:inscrever')
        ->add(new ApiAuthMiddleware());
    
    // Marcar aula como concluída
    $app->post('/api/formacoes/aula/{aula_id}/marcar-concluida', 'FormacaoController:marcarAulaConcluida')
        ->add(new ApiAuthMiddleware());
    
    // Certificado de conclusão
    $app->get('/api/formacoes/{id}/certificado', 'FormacaoController:gerarCertificado')
        ->add(new ApiAuthMiddleware());
    // Download do certificado (público, sem autenticação)
    $app->get('/api/formacoes/{id}/certificado/download', 'FormacaoController:downloadCertificado');
    
    // Rotas antigas (mantidas para compatibilidade)
    $app->get('/api/formacao', 'FormacaoController:list')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/formacao/concluidas', 'FormacaoController:concluidas')
        ->add(new ApiAuthMiddleware());
    $app->get('/api/formacao/{id}', 'FormacaoController:detalhes')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE RECOMPENSA - API Externa
    // IMPORTANTE: Rotas estáticas devem vir ANTES de rotas variáveis
    
    // Listar categorias de recompensas
    $app->get('/api/recompensa/categorias', 'RecompensaController:listarCategorias')
        ->add(new ApiAuthMiddleware());
    
    // Listar recompensas disponíveis
    $app->get('/api/recompensa', 'RecompensaController:listar')
        ->add(new ApiAuthMiddleware());
    
    // Detalhes de uma recompensa
    $app->get('/api/recompensa/{id}', 'RecompensaController:detalhes')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE TROCA - API Externa
    // Listar minhas trocas
    $app->get('/api/trocas/minhas-trocas', 'TrocaController:minhasTrocas')
        ->add(new ApiAuthMiddleware());
    
    // Criar troca (com validação de saldo)
    $app->post('/api/troca', 'TrocaController:criarViaApi')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE EQUIPES - API Externa
    // IMPORTANTE: Rotas estáticas devem vir ANTES de rotas variáveis
    
    // Listar equipes do usuário
    $app->get('/api/equipes', 'EquipeController:listar')
        ->add(new ApiAuthMiddleware());
    
    // Listar equipes disponíveis para entrar
    $app->get('/api/equipes/disponiveis', 'EquipeController:disponiveis')
        ->add(new ApiAuthMiddleware());
    
    // Detalhes de uma equipe
    $app->get('/api/equipes/{id}', 'EquipeController:buscar')
        ->add(new ApiAuthMiddleware());
    
    // Entrar em uma equipe
    $app->post('/api/equipes/{id}/entrar', 'EquipeController:entrar')
        ->add(new ApiAuthMiddleware());
    
    // Sair de uma equipe
    $app->post('/api/equipes/{id}/sair', 'EquipeController:sair')
        ->add(new ApiAuthMiddleware());

    // ROTAS DE DESAFIO GRUPO - API Externa
    // IMPORTANTE: Rotas estáticas devem vir ANTES de rotas variáveis
    
    // Criar convite para desafio em grupo
    $app->post('/api/desafio/grupo/convite', 'DesafioGrupoController:criarConvite')
        ->add(new ApiAuthMiddleware());
    
    // Listar grupos do usuário (apenas líderes e membros aceitos)
    $app->get('/api/desafio/grupo/convites', 'DesafioGrupoController:listarGrupos')
        ->add(new ApiAuthMiddleware());
    
    // Listar TODOS os grupos do usuário (incluindo pendentes, solicitados, etc.)
    $app->get('/api/desafio/grupo/meus-grupos', 'DesafioGrupoController:listarTodosGrupos')
        ->add(new ApiAuthMiddleware());
    
    // Listar grupos de um desafio específico
    $app->get('/api/desafio/grupo/desafio/{desafio_id}', 'DesafioGrupoController:listarGruposPorDesafio')
        ->add(new ApiAuthMiddleware());
    
    // Detalhes de um grupo específico
    $app->get('/api/desafio/grupo/convite/{id}', 'DesafioGrupoController:buscarGrupo')
        ->add(new ApiAuthMiddleware());
    
    // Responder convite (aceitar/rejeitar)
    $app->post('/api/desafio/grupo/convite/{id}/responder', 'DesafioGrupoController:responderConvite')
        ->add(new ApiAuthMiddleware());
    
    // Líder aceita um membro pendente
    $app->post('/api/desafio/grupo/convite/{convite_id}/aceitar-membro/{membro_id}', 'DesafioGrupoController:liderAceitarMembro')
        ->add(new ApiAuthMiddleware());
    
    // Líder rejeita um membro pendente/solicitado (mantém registro com status recusado)
    $app->post('/api/desafio/grupo/convite/{convite_id}/rejeitar-membro/{membro_id}', 'DesafioGrupoController:liderRejeitarMembro')
        ->add(new ApiAuthMiddleware());
    
    // Líder remove um membro do grupo (aceita desafio_id ou convite_id)
    $app->post('/api/desafio/grupo/convite/{id}/remover-membro/{membro_id}', 'DesafioGrupoController:liderRemoverMembro')
        ->add(new ApiAuthMiddleware());
    
    // Adicionar convidados a um grupo existente (líder)
    $app->post('/api/desafio/grupo/convite/{convite_id}/convidar', 'DesafioGrupoController:convidarMembros')
        ->add(new ApiAuthMiddleware());
    
    // Solicitar entrada em um grupo
    $app->post('/api/desafio/grupo/convite/{id}/solicitar', 'DesafioGrupoController:solicitarEntrada')
        ->add(new ApiAuthMiddleware());
    
    // Sair de um grupo
    $app->post('/api/desafio/grupo/convite/{id}/sair', 'DesafioGrupoController:sairDoGrupo')
        ->add(new ApiAuthMiddleware());
    
    // Detalhes e membros do grupo
    $app->get('/api/desafio/grupo/convite/{convite_id}/membros', 'DesafioGrupoController:buscarDetalhesMembros')
        ->add(new ApiAuthMiddleware());

    // Rota - Geral
    $app->get('/geral', 'GeralController:index');

    // Rota - Dashboard (alternativa)
    $app->get('/dashboard', 'DashboardController:dashboard');
    
    // Rota - Gráficos do Dashboard (AJAX)
    $app->get('/dashboard/graficos', 'DashboardController:graficos');

    // Rota - Home (alternativa)
    $app->get('/home', 'HomeController:index');

    // Rota de debug
    $app->get('/debug', function ($request, $response, $args) {
        return $response->write("Slim Framework está funcionando!<br>PHP Version: " . phpversion());
    });

    // ============================================
    // ROTA DE DOCUMENTAÇÃO DA API
    // ============================================
    
    // Rota - Documentação da API
    $app->get('/doc_api', function ($request, $response, $args) use ($app) {
        $container = $app->getContainer();
        $view = $container->get('view');
        return $view->render($response, 'api_documentation.html');
    });
    
    // Rota - Download Collection Postman
    $app->get('/doc_api/postman', function ($request, $response, $args) {
        try {
            $baseUrl = rtrim((string) app_env('APP_URL', ''), '/');
        
        // Script de pré-request para login automático
        // Nota: Como pm.sendRequest é assíncrono, é recomendado fazer login manual primeiro
        // Este script tenta fazer login se não houver token, mas pode não funcionar perfeitamente
        // em todas as situações devido à natureza assíncrona
        $preRequestScript = array(
            "// Script de login automático",
            "// IMPORTANTE: Configure as variáveis de ambiente 'email' e 'senha' antes de usar",
            "var accessToken = pm.environment.get(\"access_token\");",
            "var forceLogin = pm.environment.get(\"force_login\");",
            "",
            "if (!accessToken || forceLogin === \"true\") {",
            "    console.log('Token não encontrado ou force_login ativado. Fazendo login...');",
            "    pm.sendRequest({",
            "        url: pm.environment.get(\"base_url\") + \"/api/auth/login\",",
            "        method: 'POST',",
            "        header: {",
            "            'Content-Type': 'application/json'",
            "        },",
            "        body: {",
            "            mode: 'raw',",
            "            raw: JSON.stringify({",
            "                email: pm.environment.get(\"email\"),",
            "                senha: pm.environment.get(\"senha\")",
            "            })",
            "        }",
            "    }, function (err, res) {",
            "        if (err) {",
            "            console.log('Erro no login:', err);",
            "        } else {",
            "            try {",
            "                var jsonData = res.json();",
            "                if (jsonData.success && jsonData.data && jsonData.data.access_token) {",
            "                    pm.environment.set(\"access_token\", jsonData.data.access_token);",
            "                    pm.environment.set(\"force_login\", \"false\");",
            "                    console.log('Login realizado com sucesso! Token salvo.');",
            "                } else {",
            "                    console.log('Erro no login:', jsonData.message || 'Resposta inválida');",
            "                }",
            "            } catch (e) {",
            "                console.log('Erro ao processar resposta do login:', e);",
            "            }",
            "        }",
            "    });",
            "} else {",
            "    console.log('Token encontrado. Usando token existente.');",
            "}"
        );
        
        // Função auxiliar para criar uma request
        $createRequest = function($name, $method, $path, $requiresAuth = false, $body = null) use ($baseUrl) {
            $urlParts = parse_url($baseUrl);
            $pathParts = array_filter(explode('/', trim($path, '/')));
            $pathParts = array_values($pathParts);
            
            // Converter :id para {id} no Postman
            $processedPath = array();
            foreach ($pathParts as $part) {
                if (strpos($part, ':') === 0) {
                    $processedPath[] = '{' . substr($part, 1) . '}';
                } else {
                    $processedPath[] = $part;
                }
            }
            
            $rawUrl = $baseUrl . $path;
            $rawUrl = str_replace('/:', '/{{', $rawUrl);
            $rawUrl = preg_replace('/:([^\/]+)/', '{{$1}}', $rawUrl);
            
            $request = array(
                'name' => $name,
                'request' => array(
                    'method' => strtoupper($method),
                    'header' => array(
                        array(
                            'key' => 'Content-Type',
                            'value' => 'application/json',
                            'type' => 'text'
                        )
                    ),
                    'url' => array(
                        'raw' => $rawUrl,
                        'protocol' => $urlParts['scheme'],
                        'host' => explode('.', $urlParts['host']),
                        'path' => $processedPath
                    )
                )
            );
            
            // Adicionar body se fornecido (para POST, PUT, etc)
            if ($body !== null && (strtoupper($method) === 'POST' || strtoupper($method) === 'PUT' || strtoupper($method) === 'PATCH')) {
                $request['request']['body'] = array(
                    'mode' => 'raw',
                    'raw' => is_string($body) ? $body : json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                    'options' => array(
                        'raw' => array(
                            'language' => 'json'
                        )
                    )
                );
            }
            
            if ($requiresAuth) {
                $request['request']['header'][] = array(
                    'key' => 'Authorization',
                    'value' => 'Bearer {{access_token}}',
                    'type' => 'text'
                );
            }
            
            return $request;
        };

        // Definir todas as rotas da API
        $routes = array(
            array(
                'name' => 'Autenticação',
                'item' => array(
                    $createRequest('Login', 'POST', '/api/auth/login', false),
                    $createRequest('Me', 'GET', '/api/auth/me', true),
                    $createRequest('Validar Token', 'GET', '/api/auth/validate', true),
                    $createRequest('Logout', 'POST', '/api/auth/logout', true),
                    $createRequest('Atualizar Gamificação', 'PUT', '/api/auth/gamificacao', true),
                    $createRequest('Atualizar Dispositivo', 'PUT', '/api/auth/dispositivo', true)
                )
            ),
            array(
                'name' => 'Transações',
                'item' => array(
                    $createRequest('Listar Transações', 'GET', '/api/transacoes', true)
                )
            ),
            array(
                'name' => 'Notificações',
                'item' => array(
                    $createRequest('Listar Notificações', 'GET', '/api/notificacoes', true),
                    $createRequest('Contador de Notificações', 'GET', '/api/notificacoes/contador', true),
                    $createRequest('Buscar Notificação', 'GET', '/api/notificacoes/:id', true),
                    $createRequest('Marcar como Lida', 'PUT', '/api/notificacoes/:id/ler', true),
                    $createRequest('Marcar Várias como Lidas', 'PUT', '/api/notificacoes/ler-varias', true),
                    $createRequest('Deletar Notificação', 'DELETE', '/api/notificacoes/:id', true),
                    $createRequest('Deletar Múltiplas Notificações', 'DELETE', '/api/notificacoes', true)
                )
            ),
            array(
                'name' => 'Feedback',
                'item' => array(
                    $createRequest('Listar Feedbacks', 'GET', '/api/feedback', true),
                    $createRequest('Perguntas do Feedback', 'GET', '/api/feedback/:id/perguntas', true),
                    $createRequest('Responder Feedback', 'POST', '/api/feedback/:id/responder', true)
                )
            ),
            array(
                'name' => 'Quiz',
                'item' => array(
                    $createRequest('Listar Quizzes', 'GET', '/api/quiz', true),
                    $createRequest('Perguntas do Quiz', 'GET', '/api/quiz/:id/perguntas', true),
                    $createRequest('Responder Quiz', 'POST', '/api/quiz/:id/responder', true)
                )
            ),
            array(
                'name' => 'Desafio',
                'item' => array(
                    $createRequest('Listar Desafios', 'GET', '/api/desafio', true),
                    $createRequest('Perguntas do Desafio', 'GET', '/api/desafio/:id/perguntas', true),
                    $createRequest('Responder Desafio', 'POST', '/api/desafio/:id/responder', true)
                )
            ),
            array(
                'name' => 'Desafio Grupo',
                'item' => array(
                    $createRequest('Criar Convite', 'POST', '/api/desafio/grupo/convite', true, array(
                        'desafio_id' => 1,
                        'convidados' => [2, 3, 4]
                    )),
                    $createRequest('Listar Grupos', 'GET', '/api/desafio/grupo/convites', true),
                    $createRequest('Meus Grupos (Todos)', 'GET', '/api/desafio/grupo/meus-grupos', true),
                    $createRequest('Grupos por Desafio', 'GET', '/api/desafio/grupo/desafio/:desafio_id', true),
                    $createRequest('Buscar Grupo', 'GET', '/api/desafio/grupo/convite/:id', true),
                    $createRequest('Detalhes e Membros do Grupo', 'GET', '/api/desafio/grupo/convite/:convite_id/membros', true),
                    $createRequest('Responder Convite', 'POST', '/api/desafio/grupo/convite/:id/responder', true, array(
                        'acao' => 'aceitar'
                    )),
                    $createRequest('Líder Aceitar Membro', 'POST', '/api/desafio/grupo/convite/:convite_id/aceitar-membro/:membro_id', true),
                    $createRequest('Líder Rejeitar Membro', 'POST', '/api/desafio/grupo/convite/:convite_id/rejeitar-membro/:membro_id', true),
                    $createRequest('Líder Remover Membro', 'POST', '/api/desafio/grupo/convite/:id/remover-membro/:membro_id', true),
                    $createRequest('Convidar Membros ao Grupo', 'POST', '/api/desafio/grupo/convite/:convite_id/convidar', true, array(
                        'convidados' => [144, 145]
                    )),
                    $createRequest('Solicitar Entrada', 'POST', '/api/desafio/grupo/convite/:id/solicitar', true),
                    $createRequest('Sair do Grupo', 'POST', '/api/desafio/grupo/convite/:id/sair', true)
                )
            ),
            array(
                'name' => 'Equipes',
                'item' => array(
                    $createRequest('Listar Equipes', 'GET', '/api/equipes', true),
                    $createRequest('Equipes Disponíveis', 'GET', '/api/equipes/disponiveis', true),
                    $createRequest('Buscar Equipe', 'GET', '/api/equipes/:id', true),
                    $createRequest('Entrar em Equipe', 'POST', '/api/equipes/:id/entrar', true),
                    $createRequest('Sair de Equipe', 'POST', '/api/equipes/:id/sair', true)
                )
            ),
            array(
                'name' => 'Formação',
                'item' => array(
                    $createRequest('Listar Categorias', 'GET', '/api/formacao/categorias', true),
                    $createRequest('Formações Disponíveis', 'GET', '/api/formacoes/disponiveis', true),
                    $createRequest('Meus Cursos', 'GET', '/api/formacoes/meus-cursos', true),
                    $createRequest('Conteúdo da Formação', 'GET', '/api/formacoes/:id/conteudo', true),
                    $createRequest('Inscrever em Formação', 'POST', '/api/formacoes/:id/inscrever', true),
                    $createRequest('Listar Formações', 'GET', '/api/formacao', true),
                    $createRequest('Formações Concluídas', 'GET', '/api/formacao/concluidas', true),
                    $createRequest('Detalhes da Formação', 'GET', '/api/formacao/:id', true)
                )
            ),
            array(
                'name' => 'Recompensas',
                'item' => array(
                    $createRequest('Listar Categorias', 'GET', '/api/recompensa/categorias', true),
                    $createRequest('Listar Recompensas', 'GET', '/api/recompensa', true),
                    $createRequest('Detalhes da Recompensa', 'GET', '/api/recompensa/:id', true)
                )
            ),
            array(
                'name' => 'Trocas',
                'item' => array(
                    $createRequest('Minhas Trocas', 'GET', '/api/trocas/minhas-trocas', true),
                    $createRequest('Criar Troca', 'POST', '/api/troca', true, array(
                        'recompensa_id' => 1,
                        'valor' => 100,
                        'moeda' => 'ouro'
                    ))
                )
            ),
            array(
                'name' => 'Notificações - Preferências',
                'item' => array(
                    $createRequest('Listar Preferências', 'GET', '/api/notificacoes/preferencias', true),
                    $createRequest('Atualizar Preferências', 'PUT', '/api/notificacoes/preferencias', true, array(
                        // Contrato minimo usado pelo app mobile: cada item leva
                        // apenas evento, canal e ativo. Os campos quiet_*/
                        // timezone sao OPCIONAIS - se nao vierem, o servidor
                        // preserva o valor anterior (UPSERT incremental).
                        'preferencias' => array(
                            array(
                                'evento' => 'content.quiz_published',
                                'canal' => 'push',
                                'ativo' => false
                            ),
                            array(
                                'evento' => 'content.quiz_published',
                                'canal' => 'email',
                                'ativo' => true
                            ),
                            // Exemplo opcional: definir tambem horario silencioso
                            array(
                                'evento' => '*',
                                'canal' => 'email',
                                'ativo' => true,
                                'quiet_inicio' => '22:00:00',
                                'quiet_fim' => '07:00:00',
                                'timezone' => 'Europe/Lisbon'
                            )
                        )
                    ))
                )
            ),
            array(
                'name' => 'Notificações - Admin',
                'item' => array(
                    $createRequest('Criar Campanha', 'POST', '/dashboard/api/notificacoes/campanha', false, array(
                        'titulo' => 'Inquérito de NPS',
                        'mensagem' => 'A sua opinião é muito importante. Responda em 2 minutos.',
                        'canais' => array('in_app', 'push')
                    )),
                    $createRequest('Listar Dispatches', 'GET', '/dashboard/api/notificacoes/dispatches', false),
                    $createRequest('Tentativas por Dispatch', 'GET', '/dashboard/api/notificacoes/dispatches/:id/tentativas', false),
                    $createRequest('Opcoes Templates (formulario)', 'GET', '/dashboard/api/notificacoes/templates/opcoes', false),
                    $createRequest('Listar Templates', 'GET', '/dashboard/api/notificacoes/templates', false),
                    $createRequest('Criar Template', 'POST', '/dashboard/api/notificacoes/templates', false, array(
                        'chave' => 'troca.status_disponivel',
                        'canal' => 'email',
                        'locale' => 'pt-PT',
                        'versao' => 1,
                        'assunto_template' => 'A sua recompensa {{recompensa_nome}} está disponível',
                        'corpo_template' => '<p>Olá {{primeiro_nome}}, a sua recompensa está disponível.</p>',
                        'variaveis' => array('primeiro_nome', 'recompensa_nome', 'prazo_retirada'),
                        'ativo' => true
                    )),
                    $createRequest('Atualizar Template', 'PUT', '/dashboard/api/notificacoes/templates/:id', false, array(
                        'chave' => 'troca.status_disponivel',
                        'canal' => 'email',
                        'locale' => 'pt-PT',
                        'versao' => 1,
                        'assunto_template' => 'Atualização: {{recompensa_nome}}',
                        'corpo_template' => '<p>Versão 2 do template</p>',
                        'ativo' => true
                    )),
                    $createRequest('Eliminar Template', 'DELETE', '/dashboard/api/notificacoes/templates/:id', false)
                )
            )
        );

        // Criar collection
        $collection = array(
            'info' => array(
                '_postman_id' => uniqid('', true),
                'name' => 'API Carris',
                'description' => 'Collection completa da API Carris com autenticação automática.\n\nINSTRUÇÕES:\n1. Configure as variáveis de ambiente: email e senha\n2. Execute a request "Login" primeiro para obter o token\n3. O token será salvo automaticamente nas variáveis de ambiente\n4. Todas as outras requests usarão o token automaticamente\n\nO script de pré-request tentará fazer login automaticamente se não houver token, mas é recomendado fazer login manual primeiro para garantir que funcione corretamente.',
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'
            ),
            'item' => $routes,
            'event' => array(
                array(
                    'listen' => 'prerequest',
                    'script' => array(
                        'type' => 'text/javascript',
                        'exec' => $preRequestScript
                    )
                )
            ),
            'variable' => array(
                array(
                    'key' => 'base_url',
                    'value' => $baseUrl,
                    'type' => 'string'
                ),
                array(
                    'key' => 'email',
                    'value' => 'seu_email@exemplo.com',
                    'type' => 'string'
                ),
                array(
                    'key' => 'senha',
                    'value' => 'sua_senha',
                    'type' => 'string'
                ),
                array(
                    'key' => 'access_token',
                    'value' => '',
                    'type' => 'string'
                ),
                array(
                    'key' => 'force_login',
                    'value' => 'false',
                    'type' => 'string'
                )
            )
        );

        $json = json_encode($collection, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        
        if ($json === false) {
            $json = json_encode(['error' => 'Erro ao gerar collection'], JSON_UNESCAPED_UNICODE);
        }
        
        $response->getBody()->write($json);
        return $response
            ->withStatus(200)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="carris-api.postman_collection.json"')
            ->withHeader('Cache-Control', 'no-cache, must-revalidate');
        } catch (Exception $e) {
            $errorJson = json_encode(['error' => 'Erro ao gerar collection: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
            $response->getBody()->write($errorJson);
            return $response
                ->withStatus(500)
                ->withHeader('Content-Type', 'application/json; charset=utf-8');
        }
    });
}

