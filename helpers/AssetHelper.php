<?php
/**
 * Helper para gerenciar versões de assets (CSS, JS, imagens)
 * Implementa cache busting baseado no timestamp de modificação do arquivo
 */

class AssetHelper
{
    /**
     * Cache de versões já calculadas
     */
    private static $versionCache = [];

    /**
     * Diretório base dos assets
     */
    private static $basePath = null;

    /**
     * Inicializa o diretório base dos assets
     */
    private static function init()
    {
        if (self::$basePath === null) {
            // Assumir que o helper está em helpers/ e os assets estão na raiz
            self::$basePath = dirname(__DIR__);
        }
    }

    /**
     * Gera a versão de um arquivo baseado no timestamp de modificação
     * 
     * @param string $path Caminho do arquivo relativo à raiz do projeto (ex: /assets/css/style.css)
     * @return string Versão do arquivo (timestamp de modificação)
     */
    public static function getVersion($path)
    {
        self::init();

        // Se já foi calculado, retornar do cache
        if (isset(self::$versionCache[$path])) {
            return self::$versionCache[$path];
        }

        // Remover barra inicial se existir para construir caminho absoluto
        $relativePath = ltrim($path, '/');
        $absolutePath = self::$basePath . '/' . $relativePath;

        // Verificar se o arquivo existe
        if (!file_exists($absolutePath)) {
            // Se o arquivo não existe, retornar timestamp atual como fallback
            $version = time();
            self::$versionCache[$path] = $version;
            return $version;
        }

        // Obter timestamp de modificação do arquivo
        $version = filemtime($absolutePath);
        
        // Armazenar no cache
        self::$versionCache[$path] = $version;

        return $version;
    }

    /**
     * Versão global dos assets dos jogos (Tetris, Cobra).
     * Incrementar assets/jogos/VERSION sempre que publicar correções nos jogos.
     */
    public static function getJogosVersion()
    {
        static $jogosVersion = null;

        if ($jogosVersion !== null) {
            return $jogosVersion;
        }

        self::init();
        $versionFile = self::$basePath . '/assets/jogos/VERSION';

        if (file_exists($versionFile)) {
            $jogosVersion = trim((string) file_get_contents($versionFile));
            if ($jogosVersion === '') {
                $jogosVersion = '1';
            }
        } else {
            $jogosVersion = '1';
        }

        return $jogosVersion;
    }

    /**
     * Cache busting para CSS/JS dos jogos: versão manual + mtime do ficheiro.
     *
     * @param string $path Caminho do ficheiro (ex: /assets/jogos/tetris/tetris.js)
     * @return string Caminho com versão (ex: .../tetris.js?v=2.1716991234)
     */
    public static function gameAsset($path)
    {
        $version = self::getJogosVersion() . '.' . self::getVersion($path);
        $separator = strpos($path, '?') !== false ? '&' : '?';
        return $path . $separator . 'v=' . $version;
    }

    /**
     * Adiciona versão a um caminho de asset
     * 
     * @param string $path Caminho do arquivo (ex: /assets/css/style.css)
     * @return string Caminho com versão (ex: /assets/css/style.css?v=1234567890)
     */
    public static function asset($path)
    {
        $version = self::getVersion($path);
        $separator = strpos($path, '?') !== false ? '&' : '?';
        return $path . $separator . 'v=' . $version;
    }

    /**
     * Limpa o cache de versões (útil para testes ou quando necessário)
     */
    public static function clearCache()
    {
        self::$versionCache = [];
    }
}
