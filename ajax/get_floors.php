<?php

/**
 * FloorMap AJAX – Devuelve las plantas de un edificio (para selector dinámico).
 * GET  ?buildings_id=X
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\Floor;

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$buildingsId = (int) ($_GET['buildings_id'] ?? 0);

if ($buildingsId <= 0) {
    echo json_encode(['success' => false, 'error' => 'buildings_id requerido.']);
    exit;
}

$floors = Floor::getAllForBuilding($buildingsId);

echo json_encode([
    'success' => true,
    'floors' => array_map(fn($f) => ['id' => (int) $f['id'], 'name' => $f['name'], 'level_order' => (int) $f['level_order']], $floors),
], JSON_UNESCAPED_UNICODE);
