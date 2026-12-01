<?php
/**
 * Helper para construção de URLs completas
 * Compatível com PHP 8.2
 */

class UrlHelper
{
    /**
     * Converte um caminho relativo ou URL parcial em URL completa baseada na requisição
     * 
     * @param \Psr\Http\Message\ServerRequestInterface $request
     * @param string|null $caminho Caminho relativo ou URL parcial (ex: /assets/images/...)
     * @return string|null URL completa ou null se caminho for vazio
     */
    public static function construirUrlCompleta($request, ?string $caminho): ?string
    {
        // Se caminho vazio ou null, retornar null
        if (empty($caminho)) {
            return null;
        }
        
        // Se já for uma URL completa (http:// ou https://), retornar como está
        if (preg_match('/^https?:\/\//', $caminho)) {
            return $caminho;
        }
        
        // Se for data URI (base64), retornar como está
        if (preg_match('/^data:/', $caminho)) {
            return $caminho;
        }
        
        // Obter URI da requisição
        $uri = $request->getUri();
        $scheme = $uri->getScheme();
        $host = $uri->getHost();
        $port = $uri->getPort();
        
        // Construir base URL
        $baseUrl = $scheme . '://' . $host;
        if ($port && (($scheme === 'http' && $port !== 80) || ($scheme === 'https' && $port !== 443))) {
            $baseUrl .= ':' . $port;
        }
        
        // Se o caminho não começar com /, adicionar
        if (substr($caminho, 0, 1) !== '/') {
            $caminho = '/' . $caminho;
        }
        
        return $baseUrl . $caminho;
    }
}
