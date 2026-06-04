<?php

/**
 * FloorMap AJAX – Devuelve los planos de una planta (para selector dinámico).
 * GET  ?floors_id=X
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\FloorMap;

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$floorsId = (int) ($_GET['floors_id'] ?? 0);

if ($floorsId <= 0) {
    echo json_encode(['success' => false, 'error' => 'floors_id requerido.']);
    exit;
}

$maps = FloorMap::getAllForFloor($floorsId);

echo json_encode([
    'success' => true,
    'maps' => array_map(fn($m) => ['id' => (int) $m['id'], 'name' => $m['name']], $maps),
], JSON_UNESCAPED_UNICODE);
