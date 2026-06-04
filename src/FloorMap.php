<?php

namespace GlpiPlugin\Floormap;

use CommonDBTM;
use Plugin;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Modelo de Plano.
 * Un plano contiene la imagen del plano de una planta y sus ubicaciones.
 */
class FloorMap extends CommonDBTM
{
    public static $rightname = 'config';

    /** Directorio de almacenamiento de imágenes (relativo a GLPI_DOC_DIR). */
    public const MAPS_SUBDIR = '_plugin_floormap' . DIRECTORY_SEPARATOR . 'maps';

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'Planos' : 'Plano';
    }

    /**
     * Devuelve todos los planos de una planta.
     */
    public static function getAllForFloor(int $floorsId): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM' => 'glpi_plugin_floormap_maps',
            'WHERE' => ['floors_id' => $floorsId],
            'ORDER' => 'name ASC',
        ]);

        $result = [];
        foreach ($iterator as $row) {
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Cuenta total de planos.
     */
    public static function countAll(): int
    {
        return countElementsInTable('glpi_plugin_floormap_maps');
    }

    /**
     * Ruta absoluta al directorio de almacenamiento de imágenes.
     * Lo crea si no existe y protege el acceso directo.
     */
    public static function getStorageDir(): string
    {
        $path = rtrim(GLPI_DOC_DIR, '/\\') . DIRECTORY_SEPARATOR . self::MAPS_SUBDIR;

        if (!is_dir($path)) {
            mkdir($path, 0750, true);
            // Evitar acceso web directo (Apache)
            $ht = $path . DIRECTORY_SEPARATOR . '.htaccess';
            if (!file_exists($ht)) {
                file_put_contents($ht, "Require all denied\n");
            }
        }

        return $path;
    }

    /**
     * Valida y almacena la imagen subida.
     * Devuelve el nombre de fichero único generado.
     *
     * @param array $file  Elemento de $_FILES
     * @throws \RuntimeException si el archivo no es válido
     */
    public static function uploadImage(array $file): string
    {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Error al recibir el archivo. Código: ' . ($file['error'] ?? '?'));
        }

        // Validación de tipo real (no confiar en la extensión)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowed = ['image/png', 'image/jpeg', 'image/svg+xml'];

        if (!in_array($mime, $allowed, true)) {
            throw new \RuntimeException('Tipo de archivo no permitido. Use PNG, JPG o SVG.');
        }

        // Límite de 20 MB
        if ($file['size'] > 20 * 1024 * 1024) {
            throw new \RuntimeException('El archivo supera el tamaño máximo de 20 MB.');
        }

        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/svg+xml' => 'svg',
            default => 'bin',
        };

        // Nombre de fichero opaco para evitar enumeración
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = self::getStorageDir() . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            throw new \RuntimeException('No se pudo mover el archivo al directorio de almacenamiento.');
        }

        return $filename;
    }

    /**
     * Elimina la imagen del disco si existe.
     */
    public static function deleteImage(string $filename): void
    {
        if (!$filename) {
            return;
        }
        // Solo basename para evitar path traversal
        $basename = basename($filename);
        if (!preg_match('/^[a-f0-9]{32}\.(png|jpg|svg)$/i', $basename)) {
            return;
        }
        $path = self::getStorageDir() . DIRECTORY_SEPARATOR . $basename;
        if (file_exists($path)) {
            unlink($path);
        }
    }

    /**
     * URL web para solicitar la imagen a través del endpoint PHP seguro.
     */
    public static function getImageUrl(string $filename): string
    {
        return Plugin::getWebDir('floormap', true)
            . '/ajax/serve_image.php?file=' . urlencode($filename);
    }
}
