<?php

/**
 * FloorMap AJAX – Devuelve los activos GLPI de una ubicación.
 * GET  ?locations_id=X&maploc_id=Y
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\AssetHelper;

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$locationsId = (int) ($_GET['locations_id'] ?? 0);
$maplocId    = (int) ($_GET['maploc_id']    ?? 0);
$debug       = isset($_GET['debug']);    // ?debug para activar info extra

if ($locationsId <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID de ubicación no válido.']);
    exit;
}

try {
    $assets  = AssetHelper::getAssetsForLocation($locationsId);
    $tickets = AssetHelper::getOpenTickets($locationsId);

    // Agrupar por tipo para estadísticas
    $stats = [];
    foreach ($assets as $asset) {
        $label          = $asset['type_label'];
        $stats[$label]  = ($stats[$label] ?? 0) + 1;
    }

    $response = [
        'success' => true,
        'assets'  => $assets,
        'tickets' => $tickets,
        'stats'   => $stats,
        'count'   => count($assets),
    ];

    // Modo debug: añade info de diagnóstico sin cambiar el flujo normal
    if ($debug) {
        global $DB;
        $debugInfo = ['locations_id' => $locationsId, 'types' => []];
        $typeChecks = [
            ['NetworkEquipment',   'glpi_networkequipments'],
            ['PassiveDCEquipment', 'glpi_passivedcequipments'],
            ['Unmanaged',          'glpi_unmanageds'],
            ['Computer',           'glpi_computers'],
            ['Monitor',            'glpi_monitors'],
            ['Printer',            'glpi_printers'],
            ['Phone',              'glpi_phones'],
            ['Peripheral',         'glpi_peripherals'],
        ];
        foreach ($typeChecks as [$cls, $table]) {
            $tableOk = $DB->tableExists($table);
            $hasLoc  = $tableOk && $DB->fieldExists($table, 'locations_id');
            $hasDel  = $tableOk && $DB->fieldExists($table, 'is_deleted');
            $count   = 0;
            if ($hasLoc) {
                $w = ['locations_id' => $locationsId];
                if ($hasDel) $w['is_deleted'] = 0;
                $count = (int) countElementsInTable($table, $w);
            }
            $fullClass = null;
            foreach (['\\' . $cls, 'Glpi\\Asset\\' . $cls] as $c) {
                if (class_exists($c)) { $fullClass = $c; break; }
            }
            $canView = null;
            if ($fullClass) {
                try { $canView = (bool) $fullClass::canView(); }
                catch (\Throwable $e) { $canView = 'ERROR: ' . $e->getMessage(); }
            }
            $debugInfo['types'][] = [
                'class'        => $cls,
                'table'        => $table,
                'table_exists' => $tableOk,
                'has_loc_id'   => $hasLoc,
                'class_found'  => $fullClass,
                'canView'      => $canView,
                'count_raw'    => $count,
            ];
        }
        $response['_debug'] = $debugInfo;
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Error interno: ' . $e->getMessage(), 'trace' => $e->getTraceAsString()]);
}

