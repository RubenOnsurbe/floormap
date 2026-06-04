<?php

/**
 * FloorMap AJAX – Elimina una ubicación del plano.
 * POST  id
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

if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID no válido.']);
    exit;
}

try {
    global $DB;

    $row = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_floormap_maplocs', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        echo json_encode(['success' => false, 'error' => 'Ubicación no encontrada.']);
        exit;
    }

    $DB->delete('glpi_plugin_floormap_maplocs', ['id' => $id]);
    echo json_encode(['success' => true]);
} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
