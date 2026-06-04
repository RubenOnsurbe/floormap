<?php

/**
 * Sirve floormap.css como hoja de estilos válida a través del router de GLPI.
 * Mismo patrón que floormap.js.php — el router de GLPI 11 solo enruta .php,
 * no archivos estáticos de plugins.
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

header('Content-Type: text/css; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

readfile(__DIR__ . '/../css/floormap.css');
exit;
