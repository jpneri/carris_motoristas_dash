<?php
/**
 * Helper de envio de e-mail via PHPMailer (SMTP).
 *
 * Lendo configuracao de config/notificacao.php (SMTP).
 * Caso PHPMailer nao esteja instalado ou SMTP indisponivel,
 * retorna falha controlada com motivo (sem lancar excecao).
 *
 * Compatível com PHP 8.2.
 */

require_once __DIR__ . '/../config/notificacao.php';

class EmailHelper
{
    /**
     * Resultado padronizado de envio.
     *
     * @return array{ok:bool, provider:string, message_id:?string, code:?string, response:?string, error:?string}
     */
    private static function resultado(bool $ok, ?string $messageId = null, ?string $code = null, ?string $response = null, ?string $error = null): array
    {
        return [
            'ok' => $ok,
            'provider' => 'smtp',
            'message_id' => $messageId,
            'code' => $code,
            'response' => $response,
            'error' => $error,
        ];
    }

    /**
     * Envia um e-mail via SMTP.
     *
     * @param array $para Lista de e-mails (['email'] ou [['email'=>..., 'nome'=>...]])
     * @param string $assunto
     * @param string $html HTML do corpo
     * @param array $opts [text? (texto alternativo), cc?, bcc?, reply_to?, attachments? (array de arquivos)]
     * @return array Resultado padronizado
     */
    public static function enviar(array $para, string $assunto, string $html, array $opts = []): array
    {
        if (empty($para)) {
            return self::resultado(false, null, 'NO_RECIPIENT', null, 'Sem destinatarios');
        }

        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!file_exists($autoload)) {
            return self::resultado(false, null, 'NO_VENDOR', null, 'composer install nao executado');
        }
        require_once $autoload;

        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            return self::resultado(false, null, 'NO_PHPMAILER', null, 'PHPMailer nao instalado');
        }

        $cfg = notificacaoConfig('smtp');

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = (string)($cfg['host'] ?? '');
            $mail->Port = (int)($cfg['port'] ?? 587);
            $mail->SMTPAuth = !empty($cfg['username']);
            if (!empty($cfg['username'])) {
                $mail->Username = (string)$cfg['username'];
                $mail->Password = (string)$cfg['password'];
            }
            $enc = strtolower((string)($cfg['encryption'] ?? ''));
            if ($enc === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            } elseif ($enc === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            }
            $mail->Timeout = (int)($cfg['timeout'] ?? 15);
            $mail->CharSet = 'UTF-8';

            $mail->setFrom(
                (string)($cfg['from_email'] ?? 'no-reply@example.com'),
                (string)($cfg['from_name'] ?? 'CAMPOS APP')
            );

            if (!empty($cfg['reply_to'])) {
                $mail->addReplyTo((string)$cfg['reply_to']);
            }
            if (!empty($opts['reply_to'])) {
                $mail->addReplyTo((string)$opts['reply_to']);
            }

            // Destinatarios
            foreach ($para as $destino) {
                if (is_array($destino)) {
                    $mail->addAddress((string)($destino['email'] ?? ''), (string)($destino['nome'] ?? ''));
                } else {
                    $mail->addAddress((string)$destino);
                }
            }
            foreach ((array)($opts['cc'] ?? []) as $cc) {
                $mail->addCC((string)$cc);
            }
            foreach ((array)($opts['bcc'] ?? []) as $bcc) {
                $mail->addBCC((string)$bcc);
            }

            // Anexos opcionais
            foreach ((array)($opts['attachments'] ?? []) as $att) {
                if (is_array($att) && !empty($att['path'])) {
                    $mail->addAttachment((string)$att['path'], (string)($att['nome'] ?? ''));
                } elseif (is_string($att)) {
                    $mail->addAttachment($att);
                }
            }

            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $html;
            $mail->AltBody = isset($opts['text']) && $opts['text'] !== ''
                ? (string)$opts['text']
                : trim(strip_tags($html));

            $mail->send();
            $messageId = $mail->getLastMessageID() ?: null;
            return self::resultado(true, $messageId, '250', 'OK', null);
        } catch (\Throwable $e) {
            error_log('EmailHelper::enviar erro: ' . $e->getMessage());
            return self::resultado(false, null, 'EXCEPTION', null, $e->getMessage());
        }
    }
}
