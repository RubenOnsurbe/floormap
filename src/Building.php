<?php

namespace GlpiPlugin\Floormap;

use CommonDBTM;
use Plugin;
use Session;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Modelo de Edificio.
 * Cada edificio pertenece a una entidad GLPI y puede contener múltiples plantas.
 */
class Building extends CommonDBTM
{
    public static $rightname = 'plugin_floormap_map';

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'Edificios' : 'Edificio';
    }

    /**
     * El menú se muestra a cualquier usuario autenticado.
     * El derecho plugin_floormap_map se usa solo para controlar edición.
     */
    public static function canView(): bool
    {
        return Session::getLoginUserID() !== false;
    }

    /**
     * Entrada de menú en "Gestión > FloorMap".
     */
    public static function getMenuContent(): array
    {
        return [
            'title' => 'FloorMap',
            'page' => Plugin::getWebDir('floormap', false) . '/front/admin.php',
            'icon' => 'ti ti-building',
            'links' => [
                'search' => Plugin::getWebDir('floormap', false) . '/front/admin.php',
            ],
        ];
    }

    /**
     * Devuelve todos los edificios accesibles según la entidad activa del usuario.
     */
    public static function getAllForCurrentEntity(): array
    {
        global $DB;

        $where = getEntitiesRestrictCriteria(
            'glpi_plugin_floormap_buildings',
            'entities_id',
            $_SESSION['glpiactive_entity'] ?? 0,
            true
        );

        $iterator = $DB->request([
            'FROM' => 'glpi_plugin_floormap_buildings',
            'WHERE' => $where,
            'ORDER' => 'name ASC',
        ]);

        $result = [];
        foreach ($iterator as $row) {
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Cuenta total de edificios accesibles.
     */
    public static function countForCurrentEntity(): int
    {
        return count(self::getAllForCurrentEntity());
    }
}
