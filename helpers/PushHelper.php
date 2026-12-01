<?php
/**
 * Helper de envio Push via FCM HTTP v1.
 *
 * Requer credenciais de service account configuradas em config/notificacao.php (FCM).
 * Quando provider esta desabilitado ou credenciais ausentes, retorna 'ignorado' controlado.
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/../config/notificacao.php';

class PushHelper
{
    /**
     * Chaves alternativas no payload_extra aceitas como deep link oficial
     * (normalizamos tudo para a chave "deep_link" no data FCM).
     */
    public const DEEP_LINK_ALIAS_KEYS = [
        'deep_link',
        'deeplink',
        'deepLink',
        'link',
        'url',
        'campos_link',
        'camposLink',
    ];

    /**
     * Monta o mapa `data` da mensagem FCM (somente strings), alinhado ao
     * contrato da Caixa de Entrada: o campo `acao` e o mesmo objeto que
     * `Notificacao::criar` grava em JSON, serializado em string.
     *
     * Tambem envia:
     *  - `titulo`, `mensagem` (corpo truncado) — uteis quando o app monta
     *    a UI so a partir do data (primeiro plano);
     *  - espelhamento `tipo`, `rota`, `parametros` (strings) quando `acao`
     *    esta presente — paramentos vazio quando null;
     *  - `deep_link` oficial — a partir de aliases no payload_extra ou
     *    deduzido de `acao.rota` (esquema nao-http) ou prefixo
     *    NOTIF_DEEP_LINK_PREFIX + path;
     *  - `evento` opcional;
     *  - `cta_url` legado quando o CTA HTTP existir.
     *
     * @param array|null $acao Estrutura ja resolvida igual a da inbox
     *        (ex.: ['tipo'=>'navegar','rota'=>'/quiz/15','parametros'=>[...]]).
     * @return array<string,string>
     */
    public static function montarPayloadDataAlinhadoInbox(
        string $titulo,
        string $corpo,
        ?array $acao,
        array $payloadExtra = [],
        ?string $ctaUrl = null,
        ?string $eventoChave = null
    ): array {
        $out = [];
        $t = trim($titulo);
        $out['titulo'] = $t !== '' ? $t : 'Notificacao';

        $corpoTrim = trim($corpo);
        if ($corpoTrim !== '') {
            $out['mensagem'] = (mb_strlen($corpoTrim) > 2000)
                ? mb_substr($corpoTrim, 0, 2000)
                : $corpoTrim;
        }

        if ($acao !== null) {
            $a = $acao;
            if (!isset($a['tipo']) || $a['tipo'] === '') {
                $a['tipo'] = 'navegar';
            }
            $out['acao'] = json_encode($a, JSON_UNESCAPED_UNICODE);
            $out['tipo'] = (string)($a['tipo'] ?? 'navegar');
            if (isset($a['rota'])) {
                $out['rota'] = (string)$a['rota'];
            }
            if (array_key_exists('parametros', $a)) {
                $p = $a['parametros'];
                if ($p === null || $p === '') {
                    $out['parametros'] = '';
                } elseif (is_array($p)) {
                    $out['parametros'] = json_encode($p, JSON_UNESCAPED_UNICODE);
                } else {
                    $out['parametros'] = (string)$p;
                }
            }
        }

        $deep = self::resolverDeepLinkParaFcm($payloadExtra, $acao, $ctaUrl);
        if ($deep !== null && $deep !== '') {
            $out['deep_link'] = $deep;
        }

        if ($eventoChave !== null && trim($eventoChave) !== '') {
            $out['evento'] = trim($eventoChave);
        }

        if ($ctaUrl !== null && trim((string)$ctaUrl) !== '') {
            $out['cta_url'] = trim((string)$ctaUrl);
        }

        return $out;
    }

    /**
     * Resolve deep_link oficial: aliases no payload / rota com esquema /
     * construcao opcional com NOTIF_DEEP_LINK_PREFIX.
     */
    private static function resolverDeepLinkParaFcm(array $payloadExtra, ?array $acao, ?string $ctaUrl): ?string
    {
        foreach (self::DEEP_LINK_ALIAS_KEYS as $k) {
            if (empty($payloadExtra[$k])) {
                continue;
            }
            $v = trim((string)$payloadExtra[$k]);
            if ($v !== '') {
                return $v;
            }
        }

        if ($acao !== null && !empty($acao['rota'])) {
            $r = trim((string)$acao['rota']);
            if ($r !== '') {
                // Esquema custom (ex.: camposapp://quiz/15)
                if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $r)) {
                    if (!preg_match('#^https?://#i', $r)) {
                        return $r;
                    }
                }
                // Path (/quiz/15) + prefixo configurado
                $prefix = trim((string)(notificacaoConfig('deep_link_scheme_prefix', '') ?? ''));
                if ($prefix !== '' && $r !== '' && ($r[0] ?? '') === '/') {
                    return self::concatenarPrefixComPath($prefix, $r);
                }
            }
        }

        return null;
    }

    /**
     * Junta NOTIF_DEEP_LINK_PREFIX (ex.: camposapp://) com rota path (/quiz/15).
     * Nao usar rtrim(prefix,'/') pois destruiria o // do esquema URI.
     */
    private static function concatenarPrefixComPath(string $prefix, string $pathComBarraInicial): string
    {
        $seg = ltrim($pathComBarraInicial, '/');
        if ($seg === '') {
            return $prefix;
        }
        // Esquema tipo camposapp:// — path cola logo apos o segundo :
        if (strlen($prefix) >= 3 && substr($prefix, -3) === '://') {
            return $prefix . $seg;
        }
        return rtrim($prefix, '/') . '/' . $seg;
    }

    /**
     * Cache estatico do access_token OAuth2 (TTL ~ 50 min).
     * @var array{token:?string, expira_em:int}
     */
    private static array $tokenCache = ['token' => null, 'expira_em' => 0];

    /**
     * Resultado padronizado.
     *
     * @return array{ok:bool, provider:string, message_id:?string, code:?string, response:?string, error:?string, ignorado?:bool, motivo?:string}
     */
    private static function resultado(bool $ok, ?string $messageId = null, ?string $code = null, ?string $response = null, ?string $error = null, bool $ignorado = false, ?string $motivo = null): array
    {
        return [
            'ok' => $ok,
            'provider' => 'fcm',
            'message_id' => $messageId,
            'code' => $code,
            'response' => $response,
            'error' => $error,
            'ignorado' => $ignorado,
            'motivo' => $motivo,
        ];
    }

    /**
     * Envia uma notificacao push para um token FCM.
     *
     * @param string $token push_token do dispositivo (aplicacao.push_token)
     * @param string $titulo
     * @param string $corpo
     * @param array $data Dados extras (chave/valor string) para deep-link
     * @return array Resultado padronizado
     */
    public static function enviar(string $token, string $titulo, string $corpo, array $data = []): array
    {
        $cfg = notificacaoConfig('fcm');
        if (empty($cfg['enabled'])) {
            return self::resultado(false, null, 'DISABLED', null, null, true, 'FCM desabilitado em config');
        }
        if (empty($cfg['project_id']) || empty($cfg['credentials_path'])) {
            return self::resultado(false, null, 'NO_CONFIG', null, 'project_id ou credentials_path ausentes');
        }
        if (empty($token)) {
            return self::resultado(false, null, 'NO_TOKEN', null, null, true, 'push_token vazio');
        }

        try {
            $accessToken = self::obterAccessToken($cfg['credentials_path']);
            if ($accessToken === null) {
                return self::resultado(false, null, 'NO_OAUTH', null, 'Falha ao obter access_token FCM');
            }

            // FCM HTTP v1: todo valor em data deve ser string.
            // Preferir que o caller use montarPayloadDataAlinhadoInbox() para
            // contrato estavel (titulo, acao JSON, deep_link, etc.).
            $dataStr = [];
            foreach ($data as $k => $v) {
                if (is_array($v)) {
                    $dataStr[(string)$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
                } else {
                    $dataStr[(string)$k] = (string)$v;
                }
            }

            $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode((string)$cfg['project_id']) . '/messages:send';
            $payload = [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $titulo,
                        'body' => $corpo,
                    ],
                    'data' => $dataStr,
                ],
            ];

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json; UTF-8',
                ],
            ]);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($response === false) {
                return self::resultado(false, null, 'CURL_ERROR', null, $err);
            }

            $json = json_decode($response, true);
            if ($httpCode >= 200 && $httpCode < 300) {
                $messageId = $json['name'] ?? null;
                return self::resultado(true, $messageId, (string)$httpCode, $response, null);
            }

            // Token invalido/expirado -> indica para o caller higienizar
            $erroMsg = $json['error']['message'] ?? $response;
            $errCode = $json['error']['status'] ?? (string)$httpCode;
            return self::resultado(false, null, $errCode, $response, $erroMsg);
        } catch (\Throwable $e) {
            error_log('PushHelper::enviar erro: ' . $e->getMessage());
            return self::resultado(false, null, 'EXCEPTION', null, $e->getMessage());
        }
    }

    /**
     * Gera access_token OAuth2 a partir do service account JSON do FCM.
     */
    private static function obterAccessToken(string $credentialsPath): ?string
    {
        if (self::$tokenCache['token'] && self::$tokenCache['expira_em'] > time() + 60) {
            return self::$tokenCache['token'];
        }

        if (!file_exists($credentialsPath)) {
            error_log('PushHelper: arquivo de credenciais FCM nao encontrado em ' . $credentialsPath);
            return null;
        }

        $sa = json_decode((string)file_get_contents($credentialsPath), true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            error_log('PushHelper: credenciais FCM invalidas');
            return null;
        }

        $now = time();
        $claim = [
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $b64 = function (string $s): string {
            return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        };

        $segments = $b64(json_encode($header)) . '.' . $b64(json_encode($claim));
        $signature = '';
        $ok = openssl_sign($segments, $signature, $sa['private_key'], 'sha256WithRSAEncryption');
        if (!$ok) {
            error_log('PushHelper: falha ao assinar JWT FCM');
            return null;
        }
        $jwt = $segments . '.' . $b64($signature);

        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode >= 300) {
            error_log('PushHelper: erro ao obter access_token FCM (HTTP ' . $httpCode . ')');
            return null;
        }
        $data = json_decode((string)$response, true);
        if (empty($data['access_token'])) {
            return null;
        }

        self::$tokenCache = [
            'token' => (string)$data['access_token'],
            'expira_em' => $now + (int)($data['expires_in'] ?? 3500),
        ];
        return self::$tokenCache['token'];
    }
}
