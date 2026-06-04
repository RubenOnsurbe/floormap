<?php

namespace GlpiPlugin\Floormap;

use CommonDBTM;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Modelo de Planta.
 * Una planta pertenece a un edificio y puede tener un plano asociado.
 */
class Floor extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'Plantas' : 'Planta';
    }

    /**
     * Devuelve todas las plantas de un edificio, ordenadas por nivel.
     */
    public static function getAllForBuilding(int $buildingsId): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM' => 'glpi_plugin_floormap_floors',
            'WHERE' => ['buildings_id' => $buildingsId],
            'ORDER' => ['level_order ASC', 'name ASC'],
        ]);

        $result = [];
        foreach ($iterator as $row) {
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Cuenta total de plantas.
     */
    public static function countAll(): int
    {
        return countElementsInTable('glpi_plugin_floormap_floors');
    }
}
