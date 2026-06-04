<?php

/**
 * FloorMap AJAX – Guarda la posición y tamaño de una ubicación tras drag & drop.
 * POST  id, pos_x, pos_y, width, height
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$posX = (float) ($_POST['pos_x'] ?? 0);
$posY = (float) ($_POST['pos_y'] ?? 0);
$width = (float) ($_POST['width'] ?? 10);
$height = (float) ($_POST['height'] ?? 8);

if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID no válido.']);
    exit;
}

// Clamp valores a rango válido
$posX = max(0.0, min(99.0, $posX));
$posY = max(0.0, min(99.0, $posY));
$width = max(1.0, min(100.0, $width));
$height = max(1.0, min(100.0, $height));

try {
    global $DB;

    // Verificar que el registro existe
    $row = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_floormap_maplocs', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        echo json_encode(['success' => false, 'error' => 'Ubicación no encontrada.']);
        exit;
    }

    $DB->update('glpi_plugin_floormap_maplocs', [
        'pos_x' => $posX,
        'pos_y' => $posY,
        'width' => $width,
        'height' => $height,
        'date_modification' => date('Y-m-d H:i:s'),
    ], ['id' => $id]);

    echo json_encode(['success' => true]);
} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
