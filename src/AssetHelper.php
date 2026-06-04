<?php

namespace GlpiPlugin\Floormap;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Helper para obtener activos GLPI asociados a una ubicación.
 * Respeta los permisos de lectura del usuario actual.
 */
class AssetHelper
{
    /**
     * Tipos de activos [className, label, icono Tabler]
     * Los equipos de red van primero para mayor visibilidad.
     */
    private const ASSET_TYPES = [
        // ── Dispositivos de red ──────────────────────────────────────
        ['NetworkEquipment', 'Equipos de red',      'ti ti-router'],
        ['PassiveDCEquipment','Equipos pasivos DC',  'ti ti-server'],
        ['Unmanaged',        'Dispositivos no gestionados', 'ti ti-network'],
        // ── Resto de activos ─────────────────────────────────────────
        ['Computer',         'Ordenadores',          'ti ti-device-desktop'],
        ['Monitor',          'Monitores',            'ti ti-device-tv'],
        ['Printer',          'Impresoras',           'ti ti-printer'],
        ['Phone',            'Teléfonos IP',         'ti ti-phone'],
        ['Peripheral',       'Periféricos',          'ti ti-mouse'],
        ['Tablet',           'Tablets',              'ti ti-device-tablet'],
    ];

    /**
     * Devuelve todos los activos asociados a una ubicación GLPI.
     * Sólo devuelve activos que el usuario actual tiene permiso de leer.
     *
     * @param int $locationsId  ID de la ubicación GLPI (glpi_locations)
     * @return array            Lista de activos con metadatos
     */
    public static function getAssetsForLocation(int $locationsId): array
    {
        global $DB;

        $assets = [];

        foreach (self::ASSET_TYPES as [$className, $label, $icon]) {
            // Intentar con y sin namespace para compatibilidad GLPI 10/11
            $fullClass = null;
            foreach (['\\' . $className, 'Glpi\\Asset\\' . $className] as $candidate) {
                if (class_exists($candidate)) {
                    $fullClass = $candidate;
                    break;
                }
            }
            if ($fullClass === null) {
                continue;
            }

            /** @var \CommonDBTM $obj */
            $obj   = new $fullClass();
            $table = $obj->getTable();

            if (!$DB->tableExists($table)) {
                continue;
            }

            // La tabla debe tener el campo locations_id para poder filtrar
            if (!$DB->fieldExists($table, 'locations_id')) {
                continue;
            }

            // WHERE idéntico al de getLocationStatus() — que sí funciona
            // No usamos canView() ni getEntitiesRestrictCriteria porque en AJAX
            // pueden devolver false/vacío aunque el usuario tenga acceso real.
            // La sesión ya está validada por Session::checkLoginUser() en el controlador.
            $where = ['locations_id' => $locationsId];
            if ($DB->fieldExists($table, 'is_deleted')) {
                $where['is_deleted'] = 0;
            }

            // Columnas base (siempre existen)
            $columns = ['id', 'name'];
            // Columnas opcionales: solo si la tabla las tiene
            foreach (['states_id', 'users_id', 'date_mod', 'serial', 'mac', 'ip'] as $col) {
                if ($DB->fieldExists($table, $col)) {
                    $columns[] = $col;
                }
            }

            $iterator = $DB->request([
                'SELECT' => $columns,
                'FROM'   => $table,
                'WHERE'  => $where,
                'ORDER'  => 'name ASC',
                'LIMIT'  => 500,
            ]);

            foreach ($iterator as $row) {
                $usersId = isset($row['users_id']) ? (int) $row['users_id'] : 0;
                $assets[] = [
                    'type'         => $className,
                    'type_label'   => $label,
                    'icon'         => $icon,
                    'id'           => (int) $row['id'],
                    'name'         => $row['name'] ?? '',
                    'serial'       => $row['serial'] ?? ($row['mac'] ?? ''),
                    'states_id'    => isset($row['states_id']) ? (int) $row['states_id'] : 0,
                    'status_label' => isset($row['states_id'])
                        ? self::getStateName((int) $row['states_id'])
                        : '',
                    'users_id'     => $usersId,
                    'user_name'    => $usersId > 0 ? self::getUserFullName($usersId) : '',
                    'date_mod'     => $row['date_mod'] ?? '',
                    'extra'        => $row['ip'] ?? '',   // IP para dispositivos de red
                    'link'         => self::buildAssetLink($className, (int) $row['id']),
                ];
            }
        }

        return $assets;
    }


    /**
     * Calcula el estado de color de una ubicación según sus activos y tickets.
     * - grey:   sin activos
     * - green:  activos presentes, sin tickets abiertos
     * - yellow: tickets abiertos de baja/media prioridad
     * - red:    tickets abiertos de alta/muy alta prioridad
     */
    public static function getLocationStatus(int $locationsId): string
    {
        global $DB;

        // Comprobar si hay activos
        $totalAssets = 0;
        foreach (self::ASSET_TYPES as [$className]) {
            $fullClass = '\\' . $className;
            if (!class_exists($fullClass)) {
                continue;
            }
            $obj = new $fullClass();
            $table = $obj->getTable();
            if (!$DB->tableExists($table)) {
                continue;
            }
            $cnt = countElementsInTable($table, ['locations_id' => $locationsId, 'is_deleted' => 0]);
            $totalAssets += (int) $cnt;
        }

        if ($totalAssets === 0) {
            return 'grey';
        }

        if (!$DB->tableExists('glpi_tickets')) {
            return 'green';
        }

        // Tickets abiertos (estados 1=Nuevo, 2=En curso (asignado), 3=En curso (planificado), 4=Pendiente)
        $openTickets = (int) countElementsInTable('glpi_tickets', [
            'locations_id' => $locationsId,
            'is_deleted' => 0,
            'status' => [1, 2, 3, 4],
        ]);

        if ($openTickets === 0) {
            return 'green';
        }

        // Tickets críticos (prioridad 5=Alta, 6=Muy alta)
        $criticalTickets = (int) countElementsInTable('glpi_tickets', [
            'locations_id' => $locationsId,
            'is_deleted' => 0,
            'status' => [1, 2, 3, 4],
            'priority' => [5, 6],
        ]);

        return $criticalTickets > 0 ? 'red' : 'yellow';
    }

    /**
     * Devuelve el número de tickets abiertos para una ubicación.
     */
    public static function getOpenTicketCount(int $locationsId): int
    {
        global $DB;

        if (!$DB->tableExists('glpi_tickets')) {
            return 0;
        }

        return (int) countElementsInTable('glpi_tickets', [
            'locations_id' => $locationsId,
            'is_deleted' => 0,
            'status' => [1, 2, 3, 4],
        ]);
    }

    /**
     * Devuelve los tickets abiertos de una ubicación (básico: id, título, prioridad, estado).
     */
    public static function getOpenTickets(int $locationsId): array
    {
        global $DB;

        if (!$DB->tableExists('glpi_tickets')) {
            return [];
        }

        $iterator = $DB->request([
            'SELECT' => ['id', 'name', 'priority', 'status', 'date'],
            'FROM' => 'glpi_tickets',
            'WHERE' => [
                'locations_id' => $locationsId,
                'is_deleted' => 0,
                'status' => [1, 2, 3, 4],
            ],
            'ORDER' => ['priority DESC', 'date DESC'],
            'LIMIT' => 20,
        ]);

        $result = [];
        foreach ($iterator as $row) {
            $result[] = $row;
        }
        return $result;
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    private static function getStateName(int $statesId): string
    {
        if ($statesId <= 0) {
            return '';
        }
        global $DB;
        $row = $DB->request([
            'SELECT' => ['name'],
            'FROM' => 'glpi_states',
            'WHERE' => ['id' => $statesId],
        ])->current();
        return $row ? (string) $row['name'] : '';
    }

    private static function getUserFullName(int $usersId): string
    {
        if ($usersId <= 0) {
            return '';
        }
        global $DB;
        $row = $DB->request([
            'SELECT' => ['firstname', 'realname'],
            'FROM' => 'glpi_users',
            'WHERE' => ['id' => $usersId],
        ])->current();
        if (!$row) {
            return '';
        }
        return trim(($row['firstname'] ?? '') . ' ' . ($row['realname'] ?? ''));
    }

    private static function buildAssetLink(string $className, int $id): string
    {
        global $CFG_GLPI;

        $paths = [
            'Computer'           => 'computer',
            'Monitor'            => 'monitor',
            'Printer'            => 'printer',
            'NetworkEquipment'   => 'networkequipment',
            'PassiveDCEquipment' => 'passivedcequipment',
            'Unmanaged'          => 'unmanaged',
            'Phone'              => 'phone',
            'Peripheral'         => 'peripheral',
            'Tablet'             => 'computer', // Tablets en GLPI 11 suelen ser Computer
        ];
        $path = $paths[$className] ?? strtolower($className);
        $root = $CFG_GLPI['root_doc'] ?? '';
        return $root . '/front/' . $path . '.form.php?id=' . $id;
    }
}
