<?php

/**
 * FloorMap Plugin for GLPI 11.x
 *
 * Visualiza la distribución de un centro educativo mediante planos interactivos.
 * Permite subir imágenes de planos, definir ubicaciones clicables y consultar
 * los activos GLPI asociados a cada ubicación.
 */

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

// ---------------------------------------------------------------------------
// Plugin meta-data
// ---------------------------------------------------------------------------

function plugin_version_floormap(): array
{
    return [
        'name' => 'FloorMap',
        'version' => '1.0.0',
        'author' => 'RDEV',
        'license' => 'GPL-2.0-or-later',
        'homepage' => '',
        'requirements' => [
            'glpi' => ['min' => '11.0', 'max' => '12.0'],
            'php' => ['min' => '8.1'],
        ],
    ];
}

// ---------------------------------------------------------------------------
// Pre-requisites
// ---------------------------------------------------------------------------

function plugin_floormap_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, '11.0', 'lt')) {
        echo 'Este plugin requiere GLPI >= 11.0';
        return false;
    }
    return true;
}

function plugin_floormap_check_config(bool $verbose = false): bool
{
    return true;
}

// ---------------------------------------------------------------------------
// Install / Uninstall
// ---------------------------------------------------------------------------

function plugin_floormap_install(): bool
{
    global $DB;

    // Edificios
    if (!$DB->tableExists('glpi_plugin_floormap_buildings')) {
        $DB->doQuery("
            CREATE TABLE `glpi_plugin_floormap_buildings` (
                `id`                int unsigned  NOT NULL AUTO_INCREMENT,
                `entities_id`       int unsigned  NOT NULL DEFAULT 0,
                `is_recursive`      tinyint       NOT NULL DEFAULT 0,
                `name`              varchar(255)  NOT NULL DEFAULT '',
                `description`       text          NULL,
                `date_creation`     datetime      NOT NULL,
                `date_modification` datetime      NOT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    // Plantas
    if (!$DB->tableExists('glpi_plugin_floormap_floors')) {
        $DB->doQuery("
            CREATE TABLE `glpi_plugin_floormap_floors` (
                `id`                int unsigned  NOT NULL AUTO_INCREMENT,
                `entities_id`       int unsigned  NOT NULL DEFAULT 0,
                `buildings_id`      int unsigned  NOT NULL DEFAULT 0,
                `name`              varchar(255)  NOT NULL DEFAULT '',
                `level_order`       int           NOT NULL DEFAULT 0,
                `date_creation`     datetime      NOT NULL,
                `date_modification` datetime      NOT NULL,
                PRIMARY KEY (`id`),
                KEY `buildings_id` (`buildings_id`),
                KEY `entities_id`  (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    // Planos
    if (!$DB->tableExists('glpi_plugin_floormap_maps')) {
        $DB->doQuery("
            CREATE TABLE `glpi_plugin_floormap_maps` (
                `id`                int unsigned  NOT NULL AUTO_INCREMENT,
                `entities_id`       int unsigned  NOT NULL DEFAULT 0,
                `is_recursive`      tinyint       NOT NULL DEFAULT 0,
                `floors_id`         int unsigned  NOT NULL DEFAULT 0,
                `name`              varchar(255)  NOT NULL DEFAULT '',
                `description`       text          NULL,
                `image_filename`    varchar(255)  NOT NULL DEFAULT '',
                `date_creation`     datetime      NOT NULL,
                `date_modification` datetime      NOT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `floors_id`   (`floors_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    // Ubicaciones sobre el plano
    if (!$DB->tableExists('glpi_plugin_floormap_maplocs')) {
        $DB->doQuery("
            CREATE TABLE `glpi_plugin_floormap_maplocs` (
                `id`                int unsigned  NOT NULL AUTO_INCREMENT,
                `entities_id`       int unsigned  NOT NULL DEFAULT 0,
                `maps_id`           int unsigned  NOT NULL DEFAULT 0,
                `locations_id`      int unsigned  NOT NULL DEFAULT 0,
                `name`              varchar(255)  NOT NULL DEFAULT '',
                `code`              varchar(100)  NOT NULL DEFAULT '',
                `type`              varchar(50)   NOT NULL DEFAULT 'aula',
                `pos_x`             float         NOT NULL DEFAULT 0,
                `pos_y`             float         NOT NULL DEFAULT 0,
                `width`             float         NOT NULL DEFAULT 10,
                `height`            float         NOT NULL DEFAULT 8,
                `date_creation`     datetime      NOT NULL,
                `date_modification` datetime      NOT NULL,
                PRIMARY KEY (`id`),
                KEY `maps_id`      (`maps_id`),
                KEY `entities_id`  (`entities_id`),
                KEY `locations_id` (`locations_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    // Inicializar derechos en los perfiles existentes
    plugin_floormap_init_profile();

    _floormap_log('INFO', 'plugin_floormap_install() ejecutado correctamente.');
    return true;
}

function plugin_floormap_uninstall(): bool
{
    global $DB;

    try {
        $DB->doQuery('DROP TABLE IF EXISTS `glpi_plugin_floormap_maplocs`');
        $DB->doQuery('DROP TABLE IF EXISTS `glpi_plugin_floormap_maps`');
        $DB->doQuery('DROP TABLE IF EXISTS `glpi_plugin_floormap_floors`');
        $DB->doQuery('DROP TABLE IF EXISTS `glpi_plugin_floormap_buildings`');
        $DB->doQuery("DELETE FROM `glpi_profilerights` WHERE `name` = 'plugin_floormap_map'");
        _floormap_log('INFO', 'plugin_floormap_uninstall(): tablas y derechos eliminados.');
    } catch (\Throwable $e) {
        _floormap_log('ERROR', 'plugin_floormap_uninstall() falló: ' . $e->getMessage());
    }

    return true;
}

// ---------------------------------------------------------------------------
// Gestión de derechos del plugin
// ---------------------------------------------------------------------------

/**
 * Inicializa el derecho `plugin_floormap_map` en los perfiles de GLPI.
 *
 * - Si $profiles_id > 0: inicializa solo ese perfil (hook new_profile).
 * - Si $profiles_id = 0: recorre todos los perfiles existentes (install).
 *
 * Por defecto concede READ a todos los perfiles. Si el perfil ya tiene
 * UPDATE en `config`, también concede UPDATE en FloorMap.
 */
function plugin_floormap_init_profile(int $profiles_id = 0): void
{
    global $DB;

    $rightName = 'plugin_floormap_map';

    // Determinar perfiles a procesar
    if ($profiles_id > 0) {
        $profileIds = [$profiles_id];
    } else {
        $profileIds = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles']) as $row) {
            $profileIds[] = (int) $row['id'];
        }
    }

    foreach ($profileIds as $pid) {
        // No sobrescribir si ya existe
        if (countElementsInTable('glpi_profilerights', ['profiles_id' => $pid, 'name' => $rightName]) > 0) {
            continue;
        }

        // READ para todos; READ+UPDATE si el perfil tiene UPDATE en 'config'
        $value = READ;
        $configRow = $DB->request([
            'SELECT' => ['rights'],
            'FROM' => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $pid, 'name' => 'config'],
        ])->current();
        if ($configRow && ((int) $configRow['rights'] & UPDATE) === UPDATE) {
            $value = READ | UPDATE;
        }

        $DB->insert('glpi_profilerights', [
            'profiles_id' => $pid,
            'name' => $rightName,
            'rights' => $value,
        ]);
    }
}

// ---------------------------------------------------------------------------
// Plugin initialization — GLPI 11 does NOT auto-include hook.php
// ---------------------------------------------------------------------------

function plugin_init_floormap(): void
{
    global $PLUGIN_HOOKS;

    // GLPI 11 does NOT auto-include hook.php on every request.
    // We must explicitly include it here so that all $PLUGIN_HOOKS entries
    // (menu_toadd, config_page, add_css, init_profile, …) are registered
    // during the plugin bootstrap for every page request.
    $hookFile = __DIR__ . '/hook.php';
    if (file_exists($hookFile)) {
        require_once $hookFile;
    }

    // Mark the plugin as CSRF-aware (GLPI manages CSRF tokens for front/ pages)
    $PLUGIN_HOOKS['csrf_compliant']['floormap'] = true;
}

// ---------------------------------------------------------------------------
// Bootstrap logger
// ---------------------------------------------------------------------------

function _floormap_log(string $level, string $message): void
{
    $logFile = defined('GLPI_LOG_DIR') ? GLPI_LOG_DIR . '/plugin_floormap.log' : null;
    if (!$logFile) {
        return;
    }
    $line = sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), $level, $message);
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}
