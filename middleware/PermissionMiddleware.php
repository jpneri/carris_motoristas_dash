<?php
/**
 * Middleware de Verificação de Permissões
 * Verifica se o usuário tem permissão para acessar determinadas funcionalidades
 */

require_once __DIR__ . '/../models/Funcionario.php';
require_once __DIR__ . '/../models/Cliente.php';

class PermissionMiddleware
{
    /**
     * Verifica se o usuário logado é um Operador
     */
    public static function isOperador(): bool
    {
        return isset($_SESSION['usuario_permissao']) && 
               $_SESSION['usuario_permissao'] === 'operador';
    }

    /**
     * Verifica se o usuário logado é Super Admin ou Desenvolvedor
     */
    public static function isSuperAdmin(): bool
    {
        $permissoesSuper = ['super-admin', 'desenvolvedor'];
        return isset($_SESSION['usuario_permissao']) && 
               in_array($_SESSION['usuario_permissao'], $permissoesSuper);
    }

    /**
     * Verifica se o operador ou admin-operador pode cadastrar colaborador na operadora especificada
     */
    public static function podeCadastrarColaborador(int $operadorId): bool
    {
        // Super admins podem cadastrar em qualquer operadora
        if (self::isSuperAdmin()) {
            return true;
        }

        // Verificar se é operador ou admin-operador
        if (!self::isOperador() && !self::isAdminOperador()) {
            return false;
        }

        // Verificar se o operador/admin-operador logado tem acesso à operadora especificada
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        return in_array($operadorId, $operadoresIds);
    }

    /**
     * Verifica se o operador ou admin-operador pode visualizar/editar um colaborador específico
     */
    public static function podeGerenciarColaborador(int $colaboradorId): bool
    {
        if (self::isSuperAdmin()) {
            return true; // Super admins podem gerenciar todos
        }

        // Verificar se é operador ou admin-operador
        if (!self::isOperador() && !self::isAdminOperador()) {
            return false;
        }

        // Buscar o colaborador e verificar se pertence à mesma operadora do operador/admin-operador
        $clienteModel = new Cliente();
        $colaborador = $clienteModel->buscarPorId($colaboradorId);

        if (!$colaborador) {
            return false;
        }

        // Verificar se o colaborador pertence a uma das operadoras do operador/admin-operador
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        $colaboradorOperadorId = (int)($colaborador['operador_id'] ?? 0);

        return in_array($colaboradorOperadorId, $operadoresIds);
    }

    /**
     * Filtra lista de colaboradores para mostrar apenas os da operadora do operador
     */
    public static function filtrarColaboradoresPorOperador(array $colaboradores): array
    {
        if (self::isSuperAdmin()) {
            return $colaboradores; // Super admins veem todos
        }

        if (!self::isOperador()) {
            return [];
        }

        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        
        return array_filter($colaboradores, function($colaborador) use ($operadoresIds) {
            $colaboradorOperadorId = (int)($colaborador['operador_id'] ?? 0);
            return in_array($colaboradorOperadorId, $operadoresIds);
        });
    }

    /**
     * Verifica nível de acesso a relatórios (nível 3 = restrito para operador)
     */
    public static function getNivelRelatorio(): int
    {
        if (self::isSuperAdmin()) {
            return 1; // Nível máximo
        }

        if (isset($_SESSION['usuario_permissao'])) {
            switch ($_SESSION['usuario_permissao']) {
                case 'admin-operador':
                    return 2; // Nível intermediário
                case 'operador':
                    return 3; // Nível restrito
                default:
                    return 0; // Sem acesso
            }
        }

        return 0; // Sem acesso
    }

    /**
     * Verifica se um usuário está abaixo de outro na hierarquia
     * Operador > Colaborador
     */
    public static function estaAbaixoNaHierarquia(string $permissaoUsuario, string $permissaoComparar): bool
    {
        $hierarquia = [
            'desenvolvedor' => 1,
            'super-admin' => 2,
            'admin-operador' => 3,
            'operador' => 4,
            'admin' => 5, // Cliente admin
            'moderador' => 6, // Cliente moderador
            'colaborador' => 7, // Cliente colaborador
            'utilizador' => 8 // Cliente utilizador
        ];

        $nivelUsuario = $hierarquia[$permissaoUsuario] ?? 999;
        $nivelComparar = $hierarquia[$permissaoComparar] ?? 999;

        return $nivelUsuario > $nivelComparar;
    }

    /**
     * Verifica se pode visualizar/editar usuário baseado na hierarquia
     */
    public static function podeGerenciarUsuario(string $permissaoLogado, string $permissaoAlvo): bool
    {
        // Super admins podem gerenciar todos
        if (in_array($permissaoLogado, ['desenvolvedor', 'super-admin'])) {
            return true;
        }

        // Admin Operador pode gerenciar operadores e colaboradores
        if ($permissaoLogado === 'admin-operador') {
            return in_array($permissaoAlvo, ['operador', 'colaborador', 'utilizador']);
        }

        // Operador pode gerenciar apenas colaboradores e utilizadores
        if ($permissaoLogado === 'operador') {
            return in_array($permissaoAlvo, ['colaborador', 'utilizador']);
        }

        return false;
    }

    /**
     * Verifica se o usuário logado é um Admin Operador
     */
    public static function isAdminOperador(): bool
    {
        return isset($_SESSION['usuario_permissao']) && 
               $_SESSION['usuario_permissao'] === 'admin-operador';
    }

    /**
     * Verifica se pode cadastrar Operador na operadora especificada
     */
    public static function podeCadastrarOperador(int $operadorId): bool
    {
        if (self::isSuperAdmin()) {
            return true; // Super admins podem cadastrar em qualquer operadora
        }

        if (!self::isAdminOperador()) {
            return false;
        }

        // Verificar se o admin operador tem acesso à operadora especificada
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        return in_array($operadorId, $operadoresIds);
    }

    /**
     * Verifica se pode gerenciar um operador específico (funcionário com permissão operador)
     */
    public static function podeGerenciarOperador(int $funcionarioId): bool
    {
        if (self::isSuperAdmin()) {
            return true;
        }

        if (!self::isAdminOperador()) {
            return false;
        }

        // Buscar o funcionário e verificar se pertence à mesma operadora
        $funcionarioModel = new Funcionario();
        $funcionario = $funcionarioModel->buscarPorId($funcionarioId);

        if (!$funcionario) {
            return false;
        }

        // Verificar se o funcionário tem permissão de operador
        $permissaoSlug = $funcionario['permissao_slug'] ?? '';
        if ($permissaoSlug !== 'operador') {
            return false;
        }

        // Verificar se o funcionário pertence a uma das operadoras do admin
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        $funcionarioOperadoresIds = $funcionario['operadores_ids'] ?? [];
        
        if (empty($funcionarioOperadoresIds) || !is_array($funcionarioOperadoresIds)) {
            return false;
        }

        // Verificar se há interseção entre as operadoras
        return !empty(array_intersect($operadoresIds, $funcionarioOperadoresIds));
    }

    /**
     * Filtra operadores (funcionários) para mostrar apenas os da operadora do admin
     */
    public static function filtrarOperadoresPorOperador(array $operadores): array
    {
        if (self::isSuperAdmin()) {
            return $operadores;
        }

        if (!self::isAdminOperador()) {
            return [];
        }

        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        
        return array_filter($operadores, function($operador) use ($operadoresIds) {
            // Verificar se é um operador (funcionário com permissão operador)
            $permissaoSlug = $operador['permissao_slug'] ?? '';
            if ($permissaoSlug !== 'operador') {
                return false;
            }

            $operadorOperadoresIds = $operador['operadores_ids'] ?? [];
            if (empty($operadorOperadoresIds) || !is_array($operadorOperadoresIds)) {
                return false;
            }

            // Verificar se há interseção entre as operadoras
            return !empty(array_intersect($operadoresIds, $operadorOperadoresIds));
        });
    }

    /**
     * Verifica se pode gerenciar recompensa (apenas da sua operadora)
     */
    public static function podeGerenciarRecompensa(int $recompensaId): bool
    {
        if (self::isSuperAdmin()) {
            return true;
        }

        if (!self::isAdminOperador() && !self::isOperador()) {
            return false;
        }

        require_once __DIR__ . '/../config/database.php';
        $pdo = getDatabase();
        
        $sql = "SELECT GROUP_CONCAT(DISTINCT ro.operador_id) as operadores_ids
                FROM recompensas r
                LEFT JOIN recompensas_operadores ro ON r.id = ro.recompensa_id
                WHERE r.id = :id AND r.excluido = 0";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $recompensaId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result || empty($result['operadores_ids'])) {
            return false; // Recompensa sem operadoras associadas
        }
        
        $recompensaOperadoresIds = array_map('intval', explode(',', $result['operadores_ids']));
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        
        // Verificar se há interseção entre as operadoras
        return !empty(array_intersect($recompensaOperadoresIds, $operadoresIds));
    }

    /**
     * Verifica se pode gerenciar formação (apenas da sua operadora)
     */
    public static function podeGerenciarFormacao(int $formacaoId): bool
    {
        if (self::isSuperAdmin()) {
            return true;
        }

        if (!self::isAdminOperador() && !self::isOperador()) {
            return false;
        }

        require_once __DIR__ . '/../config/database.php';
        $pdo = getDatabase();
        
        $sql = "SELECT operadores FROM formacao WHERE id = :id AND deleted_at IS NULL";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $formacaoId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result || empty($result['operadores'])) {
            return false; // Formação sem operadoras associadas
        }
        
        $formacaoOperadoresIds = json_decode($result['operadores'], true) ?? [];
        $operadoresIds = $_SESSION['operadores_ids'] ?? [];
        
        // Verificar se há interseção entre as operadoras
        return !empty(array_intersect($formacaoOperadoresIds, $operadoresIds));
    }
}

