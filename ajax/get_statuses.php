<?php

/**
 * FloorMap AJAX – Devuelve el estado de color de todas las ubicaciones de un plano
 * y estadísticas globales del mismo.
 *
 * GET ?map_id=X[&stats=1]
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\MapLocation;
use GlpiPlugin\Floormap\AssetHelper;

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$mapId = (int) ($_GET['map_id'] ?? 0);
$withStats = isset($_GET['stats']);

if ($mapId <= 0) {
    echo json_encode(['success' => false, 'error' => 'map_id requerido.']);
    exit;
}

try {
    $locations = MapLocation::getAllForMap($mapId);

    $statuses = [];   // {locId: {status, tickets}}
    $countGreen = 0;
    $countYellow = 0;
    $countRed = 0;
    $countGrey = 0;
    $totalAssets = 0;
    $withTickets = 0;

    foreach ($locations as $loc) {
        $lid = (int) $loc['id'];
        $glpiLoc = (int) $loc['locations_id'];

        if ($glpiLoc > 0) {
            $status = AssetHelper::getLocationStatus($glpiLoc);
            $tickets = AssetHelper::getOpenTicketCount($glpiLoc);
        } else {
            $status = 'grey';
            $tickets = 0;
        }

        $statuses[$lid] = ['status' => $status, 'tickets' => $tickets];

        switch ($status) {
            case 'green':
                $countGreen++;
                break;
            case 'yellow':
                $countYellow++;
                break;
            case 'red':
                $countRed++;
                break;
            default:
                $countGrey++;
        }

        if ($tickets > 0) {
            $withTickets++;
        }
    }

    $response = [
        'success' => true,
        'statuses' => $statuses,
    ];

    if ($withStats) {
        // Contar activos totales (ligero: solo count por tabla)
        global $DB;
        $assetTypes = ['Computer', 'Monitor', 'Printer', 'NetworkEquipment', 'Phone', 'Peripheral'];
        foreach ($locations as $loc) {
            $glpiLoc = (int) $loc['locations_id'];
            if ($glpiLoc <= 0) {
                continue;
            }
            foreach ($assetTypes as $cls) {
                $fullCls = '\\' . $cls;
                if (!class_exists($fullCls)) {
                    continue;
                }
                $obj = new $fullCls();
                $table = $obj->getTable();
                if ($DB->tableExists($table)) {
                    $totalAssets += (int) countElementsInTable($table, [
                        'locations_id' => $glpiLoc,
                        'is_deleted' => 0,
                    ]);
                }
            }
        }

        $response['stats'] = [
            'total_locations' => count($locations),
            'total_assets' => $totalAssets,
            'with_tickets' => $withTickets,
            'green' => $countGreen,
            'yellow' => $countYellow,
            'red' => $countRed,
            'grey' => $countGrey,
        ];
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Error: ' . $e->getMessage()]);
}
