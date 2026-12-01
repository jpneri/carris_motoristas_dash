<?php
/**
 * Controller de Templates do motor de notificacoes (Super Admin).
 *
 * GET  /dashboard/api/notificacoes/templates
 * POST /dashboard/api/notificacoes/templates
 * PUT    /dashboard/api/notificacoes/templates/{id}
 * DELETE /dashboard/api/notificacoes/templates/{id}
 * GET    /dashboard/api/notificacoes/templates/opcoes
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/ApiBaseController.php';
require_once __DIR__ . '/../models/NotificacaoTemplate.php';
require_once __DIR__ . '/../middleware/PermissionMiddleware.php';

class NotificacaoTemplateController extends ApiBaseController
{
    private function autorizar($response)
    {
        if (!PermissionMiddleware::isSuperAdmin()) {
            return $this->respostaErro($response, 'Acesso negado', 403);
        }
        return null;
    }

    /**
     * Slim 3 não faz parse automático de JSON — unifica body para POST/PUT.
     *
     * @return array<string, mixed>
     */
    private function corpoRequisicaoArray($request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed) && $parsed !== []) {
            return $parsed;
        }
        $raw = (string)$request->getBody();
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{chave: string, canal: string, locale: string, versao: int}
     */
    private function fusaoIdentidade(array $atual, array $dados): array
    {
        return [
            'chave' => array_key_exists('chave', $dados) ? trim((string)$dados['chave']) : (string)($atual['chave'] ?? ''),
            'canal' => array_key_exists('canal', $dados) ? trim((string)$dados['canal']) : (string)($atual['canal'] ?? ''),
            'locale' => array_key_exists('locale', $dados) ? trim((string)$dados['locale']) : (string)($atual['locale'] ?? 'pt-PT'),
            'versao' => array_key_exists('versao', $dados) ? (int)$dados['versao'] : (int)($atual['versao'] ?? 1),
        ];
    }

    /** @return string|null mensagem de erro ou null se válido */
    private function validarIdentidade(string $chave, string $canal, string $locale, int $versao): ?string
    {
        $chavesOk = NotificacaoTemplate::chavesPermitidasParaCrud();
        if (!in_array($chave, $chavesOk, true)) {
            return 'Chave de evento invalida (tem de existir na lista oficial ou ja estar na base de dados).';
        }
        if (!in_array($canal, NotificacaoTemplate::CANAIS_VALIDOS, true)) {
            return 'Canal invalido.';
        }
        if (!in_array($locale, NotificacaoTemplate::LOCALES_VALIDOS, true)) {
            return 'Idioma (locale) invalido.';
        }
        if ($versao < NotificacaoTemplate::VERSAO_MIN || $versao > NotificacaoTemplate::VERSAO_MAX) {
            return 'Versao deve estar entre ' . NotificacaoTemplate::VERSAO_MIN . ' e ' . NotificacaoTemplate::VERSAO_MAX . '.';
        }
        return null;
    }

    public function opcoes($request, $response, $args)
    {
        $bloqueio = $this->autorizar($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        return $this->respostaSucesso(
            $response,
            NotificacaoTemplate::opcoesFormularioAdmin(),
            'Opcoes de formulario'
        );
    }

    public function listar($request, $response, $args)
    {
        $bloqueio = $this->autorizar($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        try {
            $model = new NotificacaoTemplate();
            $params = $request->getQueryParams();
            $filtros = [
                'chave' => $params['chave'] ?? null,
                'canal' => $params['canal'] ?? null,
                'ativo' => isset($params['ativo']) ? filter_var($params['ativo'], FILTER_VALIDATE_BOOLEAN) : null,
            ];
            $dados = $model->listar(array_filter($filtros, fn($v) => $v !== null));
            return $this->respostaSucesso($response, ['templates' => $dados], 'Templates obtidos');
        } catch (Exception $e) {
            error_log('Erro ao listar templates: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao listar templates', 500);
        }
    }

    public function criar($request, $response, $args)
    {
        $bloqueio = $this->autorizar($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $dados = $this->corpoRequisicaoArray($request);
        $erros = $this->validarCamposObrigatorios($dados, ['chave', 'canal', 'corpo_template']);
        if (!empty($erros)) {
            return $this->respostaErro($response, 'Campos obrigatorios ausentes', 422, $erros);
        }

        $chave = trim((string)$dados['chave']);
        $canal = trim((string)$dados['canal']);
        $locale = isset($dados['locale']) ? trim((string)$dados['locale']) : 'pt-PT';
        $versao = isset($dados['versao']) ? (int)$dados['versao'] : 1;

        $vMsg = $this->validarIdentidade($chave, $canal, $locale, $versao);
        if ($vMsg !== null) {
            return $this->respostaErro($response, $vMsg, 422);
        }

        try {
            $model = new NotificacaoTemplate();
            if ($model->existeCombinacao($chave, $canal, $locale, $versao, null)) {
                return $this->respostaErro($response, 'Ja existe um modelo com esta chave, canal, idioma e versao.', 409);
            }
            $criadoPor = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : null;
            $id = $model->criar(array_merge($dados, ['criado_por' => $criadoPor]));
            if ($id === false) {
                return $this->respostaErro($response, 'Erro ao criar template (dados invalidos ou duplicados)', 500);
            }
            return $this->respostaSucesso($response, ['id' => $id], 'Template criado', 201);
        } catch (Exception $e) {
            error_log('Erro ao criar template: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao criar template', 500);
        }
    }

    public function atualizar($request, $response, $args)
    {
        $bloqueio = $this->autorizar($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $id = (int)($args['id'] ?? 0);
        if ($id <= 0) {
            return $this->respostaErro($response, 'ID invalido', 400);
        }

        $dados = $this->corpoRequisicaoArray($request);
        if (empty($dados)) {
            return $this->respostaErro($response, 'Sem dados para atualizar', 400);
        }

        try {
            $model = new NotificacaoTemplate();
            $atual = $model->buscarPorId($id);
            if (!$atual) {
                return $this->respostaErro($response, 'Template nao encontrado', 404);
            }

            $fusao = $this->fusaoIdentidade($atual, $dados);
            $vMsg = $this->validarIdentidade(
                $fusao['chave'],
                $fusao['canal'],
                $fusao['locale'],
                $fusao['versao']
            );
            if ($vMsg !== null) {
                return $this->respostaErro($response, $vMsg, 422);
            }
            if ($model->existeCombinacao(
                $fusao['chave'],
                $fusao['canal'],
                $fusao['locale'],
                $fusao['versao'],
                $id
            )) {
                return $this->respostaErro($response, 'Ja existe outro modelo com esta chave, canal, idioma e versao.', 409);
            }

            $patch = $dados;
            $patch['chave'] = $fusao['chave'];
            $patch['canal'] = $fusao['canal'];
            $patch['locale'] = $fusao['locale'];
            $patch['versao'] = $fusao['versao'];

            $ok = $model->atualizar($id, $patch);
            if (!$ok) {
                return $this->respostaErro($response, 'Erro ao atualizar template', 500);
            }
            return $this->respostaSucesso($response, ['id' => $id], 'Template atualizado');
        } catch (Exception $e) {
            error_log('Erro ao atualizar template: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao atualizar template', 500);
        }
    }

    public function apagar($request, $response, $args)
    {
        $bloqueio = $this->autorizar($response);
        if ($bloqueio !== null) {
            return $bloqueio;
        }

        $id = (int)($args['id'] ?? 0);
        if ($id <= 0) {
            return $this->respostaErro($response, 'ID invalido', 400);
        }

        try {
            $model = new NotificacaoTemplate();
            $atual = $model->buscarPorId($id);
            if (!$atual) {
                return $this->respostaErro($response, 'Template nao encontrado', 404);
            }
            $ok = $model->eliminar($id);
            if (!$ok) {
                return $this->respostaErro($response, 'Erro ao eliminar template', 500);
            }
            return $this->respostaSucesso($response, ['id' => $id], 'Template eliminado');
        } catch (Exception $e) {
            error_log('Erro ao eliminar template: ' . $e->getMessage());
            return $this->respostaErro($response, 'Erro ao eliminar template', 500);
        }
    }
}
