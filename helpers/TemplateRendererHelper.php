<?php
/**
 * Helper para renderizacao de templates do motor de notificacoes.
 *
 * Sintaxe suportada:
 *   - {{var}}            -> substitui pela variavel; se ausente, registra log e usa fallback
 *   - {{var|fallback}}   -> usa "fallback" se variavel ausente/vazia
 *   - chaves aninhadas com ponto: {{usuario.nome}}
 *
 * Comportamento por canal (3o parametro do render):
 *   - 'email' / 'in_app' / 'inbox' : valores das variaveis com quebras de linha
 *                                     ("\n" / "\r\n") sao convertidos em <br/>
 *                                     (apenas no valor injetado; o HTML do
 *                                     template e preservado intacto).
 *   - 'push'                       : valores sao limpos de tags HTML, mas as
 *                                     quebras de linha sao mantidas como "\n".
 *   - null/desconhecido            : valor retornado tal qual.
 *
 * Compativel com PHP 8.2.
 */

class TemplateRendererHelper
{
    /**
     * Renderiza um template substituindo placeholders.
     *
     * @param string|null $template
     * @param array $variaveis
     * @param string|null $canal Canal alvo (in_app, inbox, push, email)
     * @return string
     */
    public static function render(?string $template, array $variaveis = [], ?string $canal = null): string
    {
        if ($template === null || $template === '') {
            return '';
        }

        $callback = function (array $matches) use ($variaveis, $canal): string {
            $expressao = trim($matches[1]);
            $fallback = '';
            if (strpos($expressao, '|') !== false) {
                [$expressao, $fallback] = array_map('trim', explode('|', $expressao, 2));
            }

            $valor = self::resolverChave($variaveis, $expressao);

            if ($valor === null || $valor === '') {
                if ($fallback !== '') {
                    return self::transformarValorPorCanal((string)$fallback, $canal);
                }
                error_log('TemplateRenderer: variavel ausente "' . $expressao . '"');
                return '';
            }

            if (is_array($valor)) {
                $valor = json_encode($valor, JSON_UNESCAPED_UNICODE);
            }

            return self::transformarValorPorCanal((string)$valor, $canal);
        };

        return preg_replace_callback('/\{\{\s*([^}]+?)\s*\}\}/u', $callback, $template) ?? $template;
    }

    /**
     * Verifica se um conjunto de variaveis cobre os placeholders presentes no template.
     *
     * @param string|null $template
     * @param array $variaveis
     * @return array Lista de placeholders ausentes (vazio se OK)
     */
    public static function placeholdersAusentes(?string $template, array $variaveis = []): array
    {
        if ($template === null || $template === '') {
            return [];
        }
        $ausentes = [];
        if (preg_match_all('/\{\{\s*([^}]+?)\s*\}\}/u', $template, $matches)) {
            foreach ($matches[1] as $expressao) {
                $expressao = trim($expressao);
                $chave = $expressao;
                if (strpos($chave, '|') !== false) {
                    [$chave] = explode('|', $chave, 2);
                    $chave = trim($chave);
                    // se tem fallback, nunca e ausente do ponto de vista de render
                    continue;
                }
                $valor = self::resolverChave($variaveis, $chave);
                if ($valor === null || $valor === '') {
                    $ausentes[] = $chave;
                }
            }
        }
        return array_values(array_unique($ausentes));
    }

    /**
     * Aplica a transformacao adequada ao valor de uma variavel em funcao do canal alvo.
     *
     * Apenas o VALOR injetado e transformado; o template em si nunca e tocado,
     * preservando a estrutura HTML pre-definida pelo Super Admin.
     *
     * Regras:
     *   - email / in_app / inbox: nl2br (mantem o "\n" e adiciona <br/> antes
     *     de cada quebra). Tambem normaliza CRLF para LF antes para evitar
     *     duplicacao em SMTP.
     *   - push: strip_tags + normalizacao de CRLF -> LF; mantem "\n" como
     *     separador no payload notification.body do FCM.
     *   - outros: passthrough.
     */
    public static function transformarValorPorCanal(string $valor, ?string $canal): string
    {
        if ($valor === '' || $canal === null) {
            return $valor;
        }

        $valor = str_replace(["\r\n", "\r"], "\n", $valor);

        switch ($canal) {
            case 'email':
            case 'in_app':
            case 'inbox':
                return nl2br($valor, true);

            case 'push':
                $semHtml = strip_tags($valor);
                // Colapsa multiplos \n consecutivos em um unico para um corpo de push
                // mais compacto (FCM aceita "\n" em notification.body).
                return preg_replace("/\n{2,}/", "\n", $semHtml) ?? $semHtml;

            default:
                return $valor;
        }
    }

    /**
     * Resolve uma chave dot-notation dentro do array de variaveis.
     */
    private static function resolverChave(array $variaveis, string $chave)
    {
        if ($chave === '') {
            return null;
        }
        if (array_key_exists($chave, $variaveis)) {
            return $variaveis[$chave];
        }
        $partes = explode('.', $chave);
        $valor = $variaveis;
        foreach ($partes as $p) {
            if (is_array($valor) && array_key_exists($p, $valor)) {
                $valor = $valor[$p];
            } else {
                return null;
            }
        }
        return $valor;
    }
}
