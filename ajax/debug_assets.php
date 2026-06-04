<?php
/**
 * FloorMap – Debug: qué activos encuentra para una locations_id dada.
 * USO: /ajax/debug_assets.php?locations_id=X
 * ELIMINAR este fichero en producción.
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');
Session::checkLoginUser();
header('Content-Type: application/json; charset=utf-8');

global $DB;

$locationsId = (int) ($_GET['locations_id'] ?? 0);
if ($locationsId <= 0) {
    echo json_encode(['error' => 'Falta locations_id']);
    exit;
}

$types = [
    ['NetworkEquipment',    'glpi_networkequipments'],
    ['PassiveDCEquipment',  'glpi_passivedcequipments'],
    ['Unmanaged',           'glpi_unmanageds'],
    ['Computer',            'glpi_computers'],
    ['Monitor',             'glpi_monitors'],
    ['Printer',             'glpi_printers'],
    ['Phone',               'glpi_phones'],
    ['Peripheral',          'glpi_peripherals'],
];

$out = ['locations_id' => $locationsId, 'checks' => []];

foreach ($types as [$cls, $table]) {
    $entry = [
        'class'       => $cls,
        'table'       => $table,
        'table_exists'    => $DB->tableExists($table),
        'has_locations_id'=> $DB->fieldExists($table, 'locations_id'),
        'has_is_deleted'  => $DB->fieldExists($table, 'is_deleted'),
        'class_exists_global'   => class_exists('\\' . $cls),
        'class_exists_glpi'     => class_exists('Glpi\\Asset\\' . $cls),
        'count_raw'   => 0,
        'canView'     => null,
        'rows'        => [],
    ];

    if ($entry['table_exists'] && $entry['has_locations_id']) {
        // Count raw sin filtros extra
        $where = ['locations_id' => $locationsId];
        if ($entry['has_is_deleted']) $where['is_deleted'] = 0;
        $entry['count_raw'] = (int) countElementsInTable($table, $where);

        // Comprobar canView
        $fullClass = null;
        foreach (['\\' . $cls, 'Glpi\\Asset\\' . $cls] as $c) {
            if (class_exists($c)) { $fullClass = $c; break; }
        }
        if ($fullClass) {
            try {
                $obj = new $fullClass();
                $entry['canView'] = (bool) $fullClass::canView();
            } catch (\Throwable $e) {
                $entry['canView'] = 'ERROR: ' . $e->getMessage();
            }
        }

        // Mostrar primeras 5 filas crudas
        if ($entry['count_raw'] > 0) {
            $cols = ['id', 'name'];
            foreach (['states_id','users_id','serial','mac','ip'] as $c) {
                if ($DB->fieldExists($table, $c)) $cols[] = $c;
            }
            $it = $DB->request(['SELECT' => $cols, 'FROM' => $table, 'WHERE' => $where, 'LIMIT' => 5]);
            foreach ($it as $row) $entry['rows'][] = $row;
        }
    }

    $out['checks'][] = $entry;
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
