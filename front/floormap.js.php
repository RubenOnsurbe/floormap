<?php

/**
 * Sirve floormap.js como archivo JavaScript válido a través del router de GLPI.
 * Los archivos estáticos (.js, .css) en plugins/floormap/ son enrutados por
 * el controlador frontal de GLPI 11, que solo encuentra archivos .php.
 * Este archivo actúa de proxy: incluye GLPI (para autenticación) y
 * devuelve el contenido del JS con el Content-Type correcto.
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

readfile(__DIR__ . '/../js/floormap.js');
exit;
