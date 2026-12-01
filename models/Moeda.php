<?php
/**
 * Model para Estatísticas de Moedas
 * Compatível com PHP 8.2
 */

require_once __DIR__ . '/../config/database.php';

class Moeda
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = getDatabase();
    }

    /**
     * Busca estatísticas de Moeda Prata
     * 
     * @return array Estatísticas da moeda prata
     */
    public function buscarEstatisticasPrata(): array
    {
        try {
            // Verificar se a tabela transacoes_moedas existe
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'transacoes_moedas'");
            if ($checkTable->rowCount() === 0) {
                return [
                    'distribuidos' => 0,
                    'guardados' => 0,
                    'expirados' => 0,
                    'gastos' => 0
                ];
            }

            // Distribuídos: total de ganhos (tipo = 'ganho' e moeda = 'estrela')
            $sqlDistribuidos = "
                SELECT COALESCE(SUM(valor), 0) as total
                FROM transacoes_moedas
                WHERE tipo = 'ganho' AND moeda = 'estrela'
            ";
            $stmtDistribuidos = $this->pdo->query($sqlDistribuidos);
            $distribuidos = (int)$stmtDistribuidos->fetch(PDO::FETCH_ASSOC)['total'];

            // Guardados: saldo atual dos usuários (estrela na tabela aplicacao)
            $sqlGuardados = "
                SELECT COALESCE(SUM(estrela), 0) as total
                FROM aplicacao
                WHERE estrela > 0
            ";
            $stmtGuardados = $this->pdo->query($sqlGuardados);
            $guardados = (int)$stmtGuardados->fetch(PDO::FETCH_ASSOC)['total'];

            // Expirados: transações expiradas (assumindo que há um campo de expiração)
            // Por enquanto, vamos usar 0 ou calcular baseado em alguma lógica
            $expirados = 0;

            // Gastos: total de gastos (tipo = 'gasto' e moeda = 'estrela')
            $sqlGastos = "
                SELECT COALESCE(SUM(valor), 0) as total
                FROM transacoes_moedas
                WHERE tipo = 'gasto' AND moeda = 'estrela'
            ";
            $stmtGastos = $this->pdo->query($sqlGastos);
            $gastos = (int)$stmtGastos->fetch(PDO::FETCH_ASSOC)['total'];

            return [
                'distribuidos' => $distribuidos,
                'guardados' => $guardados,
                'expirados' => $expirados,
                'gastos' => $gastos
            ];
        } catch (PDOException $e) {
            error_log('Erro ao buscar estatísticas de Moeda Prata: ' . $e->getMessage());
            return [
                'distribuidos' => 0,
                'guardados' => 0,
                'expirados' => 0,
                'gastos' => 0
            ];
        }
    }

    /**
     * Busca estatísticas de Moeda Ouro
     * 
     * @return array Estatísticas da moeda ouro
     */
    public function buscarEstatisticasOuro(): array
    {
        try {
            // Verificar se a tabela transacoes_moedas existe
            $checkTable = $this->pdo->query("SHOW TABLES LIKE 'transacoes_moedas'");
            if ($checkTable->rowCount() === 0) {
                return [
                    'distribuidos' => 0,
                    'guardados' => 0,
                    'expirados' => 0,
                    'gastos' => 0
                ];
            }

            // Distribuídos: total de ganhos (tipo = 'ganho' e moeda = 'diamante')
            $sqlDistribuidos = "
                SELECT COALESCE(SUM(valor), 0) as total
                FROM transacoes_moedas
                WHERE tipo = 'ganho' AND moeda = 'diamante'
            ";
            $stmtDistribuidos = $this->pdo->query($sqlDistribuidos);
            $distribuidos = (int)$stmtDistribuidos->fetch(PDO::FETCH_ASSOC)['total'];

            // Guardados: saldo atual dos usuários (diamante na tabela aplicacao)
            $sqlGuardados = "
                SELECT COALESCE(SUM(diamante), 0) as total
                FROM aplicacao
                WHERE diamante > 0
            ";
            $stmtGuardados = $this->pdo->query($sqlGuardados);
            $guardados = (int)$stmtGuardados->fetch(PDO::FETCH_ASSOC)['total'];

            // Expirados: transações expiradas
            $expirados = 0;

            // Gastos: total de gastos (tipo = 'gasto' e moeda = 'diamante')
            $sqlGastos = "
                SELECT COALESCE(SUM(valor), 0) as total
                FROM transacoes_moedas
                WHERE tipo = 'gasto' AND moeda = 'diamante'
            ";
            $stmtGastos = $this->pdo->query($sqlGastos);
            $gastos = (int)$stmtGastos->fetch(PDO::FETCH_ASSOC)['total'];

            return [
                'distribuidos' => $distribuidos,
                'guardados' => $guardados,
                'expirados' => $expirados,
                'gastos' => $gastos
            ];
        } catch (PDOException $e) {
            error_log('Erro ao buscar estatísticas de Moeda Ouro: ' . $e->getMessage());
            return [
                'distribuidos' => 0,
                'guardados' => 0,
                'expirados' => 0,
                'gastos' => 0
            ];
        }
    }
}

