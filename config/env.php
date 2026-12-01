<?php
/**
 * Carregador de variáveis de ambiente (.env) — sem dependências externas.
 *
 * Lê o arquivo .env da raiz do projeto (se existir) e disponibiliza as chaves
 * em $_ENV e via putenv(), sem sobrescrever variáveis já definidas no servidor.
 * Este projeto NÃO versiona o .env; use .env.example como referência.
 */

if (!function_exists('app_env')) {
    function app_env(string $key, $default = null)
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return $value;
    }

    function app_env_load(string $path): void
    {
        static $loaded = false;
        if ($loaded || !is_file($path)) {
            return;
        }
        $loaded = true;
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$name, $raw] = explode('=', $line, 2);
            $name = trim($name);
            $raw = trim($raw);
            if ($name === '') {
                continue;
            }
            $len = strlen($raw);
            if ($len >= 2 && (($raw[0] === '"' && substr($raw, -1) === '"') || ($raw[0] === "'" && substr($raw, -1) === "'"))) {
                $raw = substr($raw, 1, -1);
            }
            if (getenv($name) === false && !isset($_ENV[$name])) {
                $_ENV[$name] = $raw;
                putenv($name . '=' . $raw);
            }
        }
    }
}

app_env_load(dirname(__DIR__) . '/.env');
