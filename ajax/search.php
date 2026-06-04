<?php

/**
 * FloorMap AJAX – Búsqueda global: aulas, equipos, usuarios.
 * GET  ?q=texto&map_id=X
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
$mapId = (int) ($_GET['map_id'] ?? 0);

if (strlen($query) < 2 || $mapId <= 0) {
    echo json_encode(['success' => true, 'results' => []]);
    exit;
}

global $DB;

$results = [];
$limit = 15;

// ── 1. Buscar ubicaciones en el plano ──
$locIter = $DB->request([
    'SELECT' => ['id', 'name', 'code', 'type'],
    'FROM' => 'glpi_plugin_floormap_maplocs',
    'WHERE' => [
        'maps_id' => $mapId,
        [
            'OR' => [
                ['name LIKE' => '%' . $DB->escape($query) . '%'],
                ['code LIKE' => '%' . $DB->escape($query) . '%'],
            ]
        ],
    ],
    'LIMIT' => $limit,
]);
foreach ($locIter as $row) {
    $results[] = [
        'type' => 'location',
        'id' => (int) $row['id'],
        'loc_id' => (int) $row['id'],
        'name' => $row['name'],
        'context' => $row['code'] ? $row['code'] : ucfirst($row['type']),
        'icon' => 'ti ti-layout-2',
    ];
}

// ── 2. Buscar equipos en las ubicaciones del plano ──
// Obtener las locations_id de este mapa
$maplocs = $DB->request([
    'SELECT' => ['id', 'name AS loc_name', 'locations_id'],
    'FROM' => 'glpi_plugin_floormap_maplocs',
    'WHERE' => ['maps_id' => $mapId, ['locations_id >' => 0]],
]);
$locMap = [];
foreach ($maplocs as $ml) {
    $locMap[(int) $ml['locations_id']] = ['id' => (int) $ml['id'], 'name' => $ml['loc_name']];
}

if (!empty($locMap) && count($results) < $limit) {
    $locationIds = array_keys($locMap);
    $assetTypes = [
        ['Computer', 'ti ti-device-desktop'],
        ['Monitor', 'ti ti-device-tv'],
        ['Printer', 'ti ti-printer'],
        ['Phone', 'ti ti-phone'],
    ];
    $remaining = $limit - count($results);

    foreach ($assetTypes as [$cls, $icon]) {
        $fullCls = '\\' . $cls;
        if (!class_exists($fullCls)) {
            continue;
        }
        $obj = new $fullCls();
        $table = $obj->getTable();
        if (!$DB->tableExists($table)) {
            continue;
        }
        if (!$obj::canView()) {
            continue;
        }

        $iter = $DB->request([
            'SELECT' => ['id', 'name', 'locations_id'],
            'FROM' => $table,
            'WHERE' => [
                'locations_id' => $locationIds,
                'is_deleted' => 0,
                ['name LIKE' => '%' . $DB->escape($query) . '%'],
            ],
            'LIMIT' => $remaining,
        ]);

        foreach ($iter as $row) {
            $parentLoc = $locMap[(int) $row['locations_id']] ?? null;
            $results[] = [
                'type' => 'asset',
                'id' => (int) $row['id'],
                'loc_id' => $parentLoc ? (int) $parentLoc['id'] : 0,
                'name' => $row['name'],
                'context' => $parentLoc ? $parentLoc['name'] : '',
                'icon' => $icon,
            ];
        }
    }
}

// ── 3. Buscar usuarios ──
if (count($results) < $limit) {
    $remaining = $limit - count($results);
    $userIter = $DB->request([
        'SELECT' => ['id', 'firstname', 'realname', 'name'],
        'FROM' => 'glpi_users',
        'WHERE' => [
            'is_deleted' => 0,
            'is_active' => 1,
            [
                'OR' => [
                    ['firstname LIKE' => '%' . $DB->escape($query) . '%'],
                    ['realname LIKE' => '%' . $DB->escape($query) . '%'],
                    ['name LIKE' => '%' . $DB->escape($query) . '%'],
                ]
            ],
        ],
        'LIMIT' => $remaining,
    ]);
    foreach ($userIter as $row) {
        $fullName = trim(($row['firstname'] ?? '') . ' ' . ($row['realname'] ?? ''));
        $results[] = [
            'type' => 'user',
            'id' => (int) $row['id'],
            'loc_id' => 0,
            'name' => $fullName ?: $row['name'],
            'context' => 'Usuario',
            'icon' => 'ti ti-user',
        ];
    }
}

echo json_encode(['success' => true, 'results' => $results], JSON_UNESCAPED_UNICODE);
