<?php

/**
 * Hook callbacks for the FloorMap plugin.
 * Cargado automáticamente por GLPI para plugins activos.
 */

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

// Entrada en el menú "Gestión" visible para cualquier usuario con READ en plugin_floormap_map
$PLUGIN_HOOKS['menu_toadd']['floormap'] = ['management' => 'GlpiPlugin\\Floormap\\Building'];

// Página de configuración accesible desde Administración > Plugins (engranaje)
// Sigue el mismo patrón que azuresso: página dedicada con checkRight('config', UPDATE)
$PLUGIN_HOOKS['config_page']['floormap'] = 'front/config.form.php';

// Inicializar derechos cuando se crea un nuevo perfil
$PLUGIN_HOOKS['init_profile']['floormap'] = 'plugin_floormap_init_profile';
