<?php
/**
 * Helper para processamento e conversão de imagens
 * Compatível com PHP 5.6+
 */

class ImageHelper
{
    /**
     * Converte uma imagem para JPG e salva
     * Suporta: PNG, GIF, WEBP -> JPG
     * Se já for JPG, apenas retorna o caminho original
     * 
     * @param string $caminhoOriginal Caminho completo do arquivo original
     * @param string $caminhoDestino Caminho completo onde salvar o JPG (deve terminar em .jpg)
     * @param int $qualidade Qualidade JPEG (1-100, padrão: 90)
     * @return string Caminho do arquivo convertido (mesmo que $caminhoDestino)
     * @throws Exception Se a conversão falhar
     */
    public static function converterParaJPG($caminhoOriginal, $caminhoDestino, $qualidade = 90)
    {
        // Verificar se a extensão GD está disponível
        if (!extension_loaded('gd')) {
            throw new Exception('Extensão GD não está disponível no servidor');
        }
        
        // Verificar se o arquivo original existe
        if (!file_exists($caminhoOriginal)) {
            throw new Exception('Arquivo original não encontrado: ' . $caminhoOriginal);
        }
        
        // Obter informações da imagem
        $info = getimagesize($caminhoOriginal);
        if ($info === false) {
            throw new Exception('Arquivo não é uma imagem válida');
        }
        
        $largura = $info[0];
        $altura = $info[1];
        $tipo = $info[2]; // IMAGETYPE_JPEG = 2, IMAGETYPE_PNG = 3, IMAGETYPE_GIF = 1, IMAGETYPE_WEBP = 18
        
        // Se já for JPEG, apenas copiar (ou mover) para o destino
        if ($tipo === IMAGETYPE_JPEG) {
            if ($caminhoOriginal !== $caminhoDestino) {
                copy($caminhoOriginal, $caminhoDestino);
            }
            return $caminhoDestino;
        }
        
        // Criar imagem a partir do arquivo original
        $imagem = null;
        switch ($tipo) {
            case IMAGETYPE_PNG:
                $imagem = imagecreatefrompng($caminhoOriginal);
                break;
            case IMAGETYPE_GIF:
                $imagem = imagecreatefromgif($caminhoOriginal);
                break;
            case IMAGETYPE_WEBP:
                // imagecreatefromwebp requer PHP 5.5.0+
                if (function_exists('imagecreatefromwebp')) {
                    $imagem = imagecreatefromwebp($caminhoOriginal);
                } else {
                    throw new Exception('Suporte a WEBP não está disponível. Requer PHP 5.5.0+');
                }
                break;
            default:
                throw new Exception('Tipo de imagem não suportado para conversão');
        }
        
        if ($imagem === false) {
            throw new Exception('Erro ao criar imagem a partir do arquivo');
        }
        
        // Criar imagem JPG (background branco para PNG/GIF com transparência)
        $imagemJPG = imagecreatetruecolor($largura, $altura);
        
        // Preencher com branco (para manter transparência como branco)
        $branco = imagecolorallocate($imagemJPG, 255, 255, 255);
        imagefill($imagemJPG, 0, 0, $branco);
        
        // Copiar imagem original para a nova (preservando transparência do PNG/GIF como branco)
        imagecopyresampled($imagemJPG, $imagem, 0, 0, 0, 0, $largura, $altura, $largura, $altura);
        
        // Salvar como JPG
        $resultado = imagejpeg($imagemJPG, $caminhoDestino, $qualidade);
        
        // Limpar memória
        imagedestroy($imagem);
        imagedestroy($imagemJPG);
        
        if (!$resultado) {
            throw new Exception('Erro ao salvar imagem JPG');
        }
        
        // Deletar arquivo original se for diferente do destino
        if ($caminhoOriginal !== $caminhoDestino && file_exists($caminhoOriginal)) {
            unlink($caminhoOriginal);
        }
        
        return $caminhoDestino;
    }
    
    /**
     * Verifica se um arquivo é uma imagem
     * 
     * @param string $caminhoArquivo
     * @return bool
     */
    public static function isImagem($caminhoArquivo)
    {
        if (!file_exists($caminhoArquivo)) {
            return false;
        }
        
        $info = getimagesize($caminhoArquivo);
        return $info !== false;
    }
    
    /**
     * Verifica se uma imagem já é JPG
     * 
     * @param string $caminhoArquivo
     * @return bool
     */
    public static function isJPG($caminhoArquivo)
    {
        if (!file_exists($caminhoArquivo)) {
            return false;
        }
        
        $info = getimagesize($caminhoArquivo);
        if ($info === false) {
            return false;
        }
        
        return $info[2] === IMAGETYPE_JPEG;
    }
}

