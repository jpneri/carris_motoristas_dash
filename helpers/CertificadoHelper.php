<?php
/**
 * Helper para geração de certificados PDF
 * Compatível com PHP 5.6+
 */

require_once __DIR__ . '/../config/database.php';

class CertificadoHelper
{
    /**
     * Gera certificado PDF para formação concluída
     * 
     * @param int $formacaoId
     * @param int $usuarioId
     * @param string $usuarioTipo 'cliente' ou 'funcionario'
     * @param string $nomeUsuario
     * @param string $nomeFormacao
     * @param string $dataConclusao
     * @return string Caminho do arquivo PDF gerado ou null em caso de erro
     */
    public static function gerarCertificadoPDF($formacaoId, $usuarioId, $usuarioTipo, $nomeUsuario, $nomeFormacao, $dataConclusao)
    {
        try {
            // Criar diretório se não existir
            $certificadosDir = __DIR__ . '/../assets/certificados/';
            if (!is_dir($certificadosDir)) {
                mkdir($certificadosDir, 0755, true);
            }
            
            // Nome do arquivo
            $nomeArquivo = 'certificado_' . $formacaoId . '_' . $usuarioId . '_' . time() . '.pdf';
            $caminhoCompleto = $certificadosDir . $nomeArquivo;
            
            // Usar biblioteca FPDF (precisa estar instalada)
            // Se não tiver FPDF, podemos usar TCPDF ou outra biblioteca
            // Por enquanto, vou criar usando FPDF básico
            
            // Verificar se FPDF está disponível
            if (class_exists('FPDF')) {
                return self::gerarPDFComFPDF($caminhoCompleto, $nomeUsuario, $nomeFormacao, $dataConclusao);
            } else {
                // Tentar incluir FPDF
                $fpdfPath = __DIR__ . '/../vendor/fpdf/fpdf/fpdf.php';
                if (file_exists($fpdfPath)) {
                    require_once $fpdfPath;
                    return self::gerarPDFComFPDF($caminhoCompleto, $nomeUsuario, $nomeFormacao, $dataConclusao);
                } else {
                    // Criar PDF simples usando funções básicas (fallback)
                    return self::gerarPDFSimples($caminhoCompleto, $nomeUsuario, $nomeFormacao, $dataConclusao);
                }
            }
            
        } catch (Exception $e) {
            error_log('Erro ao gerar certificado PDF: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Gera PDF usando FPDF (requer biblioteca FPDF)
     */
    private static function gerarPDFComFPDF($caminho, $nomeUsuario, $nomeFormacao, $dataConclusao)
    {
        $pdf = new FPDF('L', 'mm', 'A4'); // Landscape
        $pdf->AddPage();
        
        // Cores
        $pdf->SetFillColor(240, 240, 240);
        $pdf->Rect(0, 0, 297, 210, 'F'); // Preencher fundo
        
        // Borda decorativa
        $pdf->SetDrawColor(200, 200, 200);
        $pdf->SetLineWidth(3);
        $pdf->Rect(20, 20, 257, 170);
        
        // Título
        $pdf->SetFont('Arial', 'B', 28);
        $pdf->SetTextColor(50, 50, 50);
        $pdf->SetXY(0, 60);
        $pdf->Cell(297, 15, 'CERTIFICADO DE CONCLUSAO', 0, 0, 'C');
        
        // Texto principal
        $pdf->SetFont('Arial', '', 16);
        $pdf->SetXY(0, 90);
        $pdf->Cell(297, 10, 'Certificamos que', 0, 0, 'C');
        
        // Nome do usuário
        $pdf->SetFont('Arial', 'B', 22);
        $pdf->SetXY(0, 110);
        $pdf->Cell(297, 12, utf8_decode($nomeUsuario), 0, 0, 'C');
        
        // Texto da formação
        $pdf->SetFont('Arial', '', 14);
        $pdf->SetXY(0, 130);
        $pdf->Cell(297, 10, 'concluiu com sucesso a formacao', 0, 0, 'C');
        
        // Nome da formação
        $pdf->SetFont('Arial', 'B', 18);
        $pdf->SetXY(0, 150);
        $pdf->Cell(297, 12, utf8_decode($nomeFormacao), 0, 0, 'C');
        
        // Data
        $pdf->SetFont('Arial', '', 12);
        $pdf->SetXY(0, 170);
        $pdf->Cell(297, 10, utf8_decode('Concluido em: ' . date('d/m/Y', strtotime($dataConclusao))), 0, 0, 'C');
        
        // Salvar arquivo
        $pdf->Output('F', $caminho);
        
        return 'assets/certificados/' . basename($caminho);
    }
    
    /**
     * Gera PDF simples usando HTML (fallback)
     * Retorna HTML que pode ser convertido para PDF no frontend ou usando wkhtmltopdf
     */
    private static function gerarPDFSimples($caminho, $nomeUsuario, $nomeFormacao, $dataConclusao)
    {
        // Por enquanto, retornar null e usar método alternativo no controller
        // Pode ser implementado com wkhtmltopdf ou outra biblioteca
        error_log('FPDF nao encontrado. Usando metodo alternativo.');
        return null;
    }
}

