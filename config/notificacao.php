<?php
/**
 * Configuracoes do motor de notificacoes (SMTP/FCM/Worker).
 *
 * Os valores podem ser sobrescritos por variaveis de ambiente sem alterar este arquivo.
 * Mantido um unico ponto de leitura para facilitar deploy/governanca.
 */

require_once __DIR__ . '/env.php';

if (!function_exists('notificacaoConfig')) {
    /**
     * Retorna a configuracao do motor de notificacoes.
     *
     * @param string|null $chave Caminho dot-notation (ex: "smtp.host"). Se null, retorna tudo.
     * @param mixed $default Valor padrao se chave nao existir.
     * @return mixed
     */
    function notificacaoConfig(?string $chave = null, $default = null)
    {
        static $config = null;

        if ($config === null) {
            $env = function (string $key, $padrao = null) {
                $valor = getenv($key);
                if ($valor === false || $valor === '') {
                    return $padrao;
                }
                return $valor;
            };

            $config = [
                // SMTP usado pelo EmailHelper (PHPMailer)
                'smtp' => [
                    'host' => $env('MAIL_HOST', ''),
                    'port' => (int)$env('MAIL_PORT', 587),
                    'username' => $env('MAIL_USER', ''),
                    'password' => $env('MAIL_PASS', ''),
                    'encryption' => $env('MAIL_ENCRYPTION', 'tls'), // tls|ssl|''
                    'from_email' => $env('MAIL_FROM', ''),
                    'from_name' => $env('MAIL_FROM_NAME', 'CAMPOS APP'),
                    'reply_to' => $env('MAIL_REPLY_TO', ''),
                    'timeout' => (int)$env('MAIL_TIMEOUT', 15),
                ],

                // FCM HTTP v1 usado pelo PushHelper
                'fcm' => [
                    'project_id' => $env('FCM_PROJECT_ID', ''),
                    'credentials_path' => $env('FCM_CREDENTIALS_PATH', ''),
                    'enabled' => (bool)$env('FCM_ENABLED', false),
                ],

                // Parametros do worker/cron
                'worker' => [
                    'lote' => (int)$env('NOTIF_WORKER_LOTE', 50),
                    'lock_path' => $env('NOTIF_WORKER_LOCK', sys_get_temp_dir() . '/notif_worker.lock'),
                    'tempo_max_segundos' => (int)$env('NOTIF_WORKER_TEMPO_MAX', 50),
                ],

                // Janela de deduplicacao padrao em minutos (24h)
                'dedup_janela_minutos' => (int)$env('NOTIF_DEDUP_JANELA', 60 * 24),

                // Locale padrao para selecao de templates
                'locale' => $env('NOTIF_LOCALE', 'pt-PT'),

                // Base URL para CTAs
                'cta_base_url' => $env('NOTIF_CTA_BASE_URL', ''),

                // Opcional: prefixo URI do app para inferir deep_link oficial quando
                // acao.rota vier como path (/quiz/15). Ex.: camposapp://
                // Resultado com rota=/quiz/15 -> camposapp://quiz/15
                'deep_link_scheme_prefix' => $env('NOTIF_DEEP_LINK_PREFIX', ''),
            ];
        }

        if ($chave === null) {
            return $config;
        }

        $partes = explode('.', $chave);
        $valor = $config;
        foreach ($partes as $p) {
            if (is_array($valor) && array_key_exists($p, $valor)) {
                $valor = $valor[$p];
            } else {
                return $default;
            }
        }
        return $valor;
    }
}
