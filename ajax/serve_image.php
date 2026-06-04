<?php

/**
 * FloorMap AJAX – Sirve la imagen de un plano de forma segura.
 *
 * Comprueba que el usuario esté autenticado antes de enviar el archivo.
 * Evita acceso directo al directorio de almacenamiento.
 *
 * GET  ?file={nombre_fichero}
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

$filename = basename($_GET['file'] ?? '');

// Validar formato del nombre de fichero (hex de 32 chars + extensión permitida)
if (!$filename || !preg_match('/^[a-f0-9]{32}\.(png|jpg|svg)$/i', $filename)) {
    http_response_code(400);
    exit;
}

$storageDir = rtrim(GLPI_DOC_DIR, '/\\')
    . DIRECTORY_SEPARATOR . '_plugin_floormap'
    . DIRECTORY_SEPARATOR . 'maps';

$path = $storageDir . DIRECTORY_SEPARATOR . $filename;

// Comprobar que el fichero existe y que está dentro del directorio esperado
$realStorage = realpath($storageDir);
$realFile = realpath($path);

if (!$realFile || !$realStorage || strncmp($realFile, $realStorage, strlen($realStorage)) !== 0) {
    http_response_code(404);
    exit;
}

// Determinar Content-Type
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mime = match ($ext) {
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'svg' => 'image/svg+xml',
    default => 'application/octet-stream',
};

// Cabeceras de caché (privada, 1 hora)
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($realFile));
header('Cache-Control: private, max-age=3600, immutable');
header('X-Content-Type-Options: nosniff');

readfile($realFile);
exit;
