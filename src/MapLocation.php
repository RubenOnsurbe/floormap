<?php

namespace GlpiPlugin\Floormap;

use CommonDBTM;

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

/**
 * Modelo de Ubicación en plano (área clicable sobre la imagen del plano).
 * Almacena las coordenadas en porcentaje sobre las dimensiones de la imagen
 * para que sean independientes de la resolución de visualización.
 */
class MapLocation extends CommonDBTM
{
    public static $rightname = 'config';

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'Ubicaciones' : 'Ubicación';
    }

    /**
     * Tipos de ubicación disponibles.
     */
    public static function getTypes(): array
    {
        return [
            'aula' => 'Aula',
            'laboratorio' => 'Laboratorio',
            'despacho' => 'Despacho',
            'biblioteca' => 'Biblioteca',
            'salon' => 'Salón de actos',
            'almacen' => 'Almacén',
            'pasillo' => 'Pasillo / Vestíbulo',
            'servicio' => 'Servicios',
            'comedor' => 'Comedor',
            'gimnasio' => 'Gimnasio / Pabellón',
            'otro' => 'Otro',
        ];
    }

    /**
     * Devuelve todas las ubicaciones de un plano.
     */
    public static function getAllForMap(int $mapsId): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM' => 'glpi_plugin_floormap_maplocs',
            'WHERE' => ['maps_id' => $mapsId],
            'ORDER' => 'name ASC',
        ]);

        $result = [];
        foreach ($iterator as $row) {
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Cuenta total de ubicaciones.
     */
    public static function countAll(): int
    {
        return countElementsInTable('glpi_plugin_floormap_maplocs');
    }

    /**
     * Cuenta ubicaciones en un plano concreto.
     */
    public static function countForMap(int $mapsId): int
    {
        return countElementsInTable('glpi_plugin_floormap_maplocs', ['maps_id' => $mapsId]);
    }
}
