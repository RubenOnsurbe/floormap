<?php

/**
 * FloorMap – Visor de plano interactivo.
 *
 * CSS y JS embebidos directamente para evitar problemas con el router
 * y la Content Security Policy de GLPI 11.
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\FloorMap;
use GlpiPlugin\Floormap\Floor;
use GlpiPlugin\Floormap\Building;
use GlpiPlugin\Floormap\MapLocation;

Session::checkLoginUser();

$webDir = Plugin::getWebDir('floormap', true);
$mapId  = (int) ($_GET['id'] ?? 0);
$isAdmin = true;

if ($mapId <= 0) {
    Html::redirect($webDir . '/front/admin.php');
    exit;
}

global $DB;

// Cargar plano
$map = $DB->request(['FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $mapId]])->current();
if (!$map) {
    Session::addMessageAfterRedirect('Plano no encontrado.', false, ERROR);
    Html::redirect($webDir . '/front/admin.php');
    exit;
}

// Verificar acceso a la entidad
$accessibleEntities = $_SESSION['glpiactiveentities'] ?? [];
if (!empty($accessibleEntities) && !in_array((int) $map['entities_id'], $accessibleEntities, true)) {
    Session::addMessageAfterRedirect('No tiene acceso a este plano.', false, ERROR);
    Html::redirect($webDir . '/front/admin.php');
    exit;
}

// Cargar jerarquía para breadcrumb
$floor    = $DB->request(['FROM' => 'glpi_plugin_floormap_floors',    'WHERE' => ['id' => (int) $map['floors_id']]])->current()   ?: ['name' => '', 'buildings_id' => 0];
$building = $DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_plugin_floormap_buildings', 'WHERE' => ['id' => (int) $floor['buildings_id']]])->current() ?: ['name' => ''];

// Cargar ubicaciones del plano
$locations    = MapLocation::getAllForMap($mapId);
$locationsJson = json_encode($locations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

// URL de imagen
$imageUrl = !empty($map['image_filename'])
    ? htmlspecialchars(FloorMap::getImageUrl($map['image_filename']), ENT_QUOTES, 'UTF-8')
    : '';

// URLs para JS
global $CFG_GLPI;
$ajaxBase  = $webDir . '/ajax/';
$frontBase = $webDir . '/front/';

Html::header(
    htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') . ' – FloorMap',
    $webDir . '/front/map.php?id=' . $mapId,
    'management'
);

// URLs para botones
$adminUrl  = htmlspecialchars($webDir . '/front/admin.php', ENT_QUOTES, 'UTF-8');
$configUrl = htmlspecialchars($webDir . '/front/floormap.form.php?id=' . $mapId, ENT_QUOTES, 'UTF-8');
$addLocUrl = htmlspecialchars($webDir . '/front/location.form.php?maps_id=' . $mapId, ENT_QUOTES, 'UTF-8');

?>
<!-- ============================================================
     CSS INLINE — FloorMap
     ============================================================ -->
<style>
/* ==========================================================================
   FloorMap Plugin – Estilos del visor interactivo de planos
   ========================================================================== */

/* ── Barra de herramientas ── */
.fm-toolbar {
    position: sticky;
    top: 0;
    z-index: 100;
    min-height: 52px;
}

/* ── Área de trabajo ── */
.fm-workspace {
    position: relative;
    overflow: hidden;
}

.fm-left-panel {
    font-size: .875rem;
}

.fm-legend-dot {
    display: inline-block;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    flex-shrink: 0;
}

/* ── Contenedor principal del plano ── */
#fm-map-container {
    position: relative;
}

/* ── Wrapper del plano (escala por zoom) ── */
#fm-map-wrapper {
    transform-origin: top left;
    will-change: transform;
    display: inline-block;
}

#fm-map-image {
    display: block;
    max-width: 100%;
    -webkit-user-drag: none;
    pointer-events: none;
}

/* ── Capa de ubicaciones ── */
#fm-locations-layer {
    position: absolute;
    inset: 0;
    pointer-events: none;
}

/* ── Ubicación individual ── */
.fm-location {
    position: absolute;
    box-sizing: border-box;
    border: 2px solid transparent;
    border-radius: 4px;
    cursor: pointer;
    overflow: hidden;
    transition: border-color .15s, box-shadow .15s, opacity .15s;
    pointer-events: auto;
    user-select: none;
}

.fm-location:hover {
    box-shadow: 0 0 0 3px rgba(0, 120, 255, .35);
    z-index: 10;
}

.fm-location.fm-selected {
    box-shadow: 0 0 0 3px rgba(0, 120, 255, .7);
    z-index: 20;
}

.fm-location.fm-dragging,
.fm-location.fm-resizing {
    opacity: .7;
    cursor: grabbing;
    z-index: 30;
}

/* Estado: verde – operativo */
.fm-status-green {
    background-color: rgba(40, 167, 69, .25);
    border-color: #28a745;
}

.fm-status-green:hover {
    background-color: rgba(40, 167, 69, .4);
}

/* Estado: amarillo – incidencias */
.fm-status-yellow {
    background-color: rgba(255, 193, 7, .25);
    border-color: #ffc107;
}

.fm-status-yellow:hover {
    background-color: rgba(255, 193, 7, .4);
}

/* Estado: rojo – crítico */
.fm-status-red {
    background-color: rgba(220, 53, 69, .25);
    border-color: #dc3545;
    animation: fm-blink 2s ease-in-out infinite;
}

.fm-status-red:hover {
    background-color: rgba(220, 53, 69, .4);
}

@keyframes fm-blink {
    0%, 100% { border-color: #dc3545; }
    50%       { border-color: rgba(220, 53, 69, .4); }
}

/* Estado: gris – sin activos */
.fm-status-grey {
    background-color: rgba(173, 181, 189, .2);
    border-color: #adb5bd;
    border-style: dashed;
}

.fm-status-grey:hover {
    background-color: rgba(173, 181, 189, .35);
    border-style: solid;
}

/* Resaltado de búsqueda */
.fm-location.fm-highlight {
    animation: fm-pulse 1s ease-in-out 2;
}

@keyframes fm-pulse {
    0%, 100% { box-shadow: 0 0 0 3px rgba(0, 120, 255, .7); }
    50%       { box-shadow: 0 0 0 8px rgba(0, 120, 255, .15); }
}

/* ── Interior de la ubicación ── */
.fm-location-inner {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: center;
    height: 100%;
    padding: 4px 6px;
    overflow: hidden;
}

.fm-loc-icon {
    font-size: .9em;
    line-height: 1;
    flex-shrink: 0;
}

.fm-loc-name {
    font-size: .7rem;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
    text-shadow: 0 1px 2px rgba(255, 255, 255, .8);
    color: #212529;
}

.fm-loc-code {
    font-size: .6rem;
    color: #495057;
    white-space: nowrap;
}

/* Badge de tickets */
.fm-ticket-badge {
    position: absolute;
    top: 2px;
    right: 2px;
    background: #dc3545;
    color: #fff;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    font-size: .65rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}

/* ── Controles de edición ── */
.fm-location.fm-editable {
    cursor: grab;
}

.fm-delete-btn {
    position: absolute;
    top: 2px;
    left: 2px;
    background: rgba(220, 53, 69, .85);
    color: #fff;
    border: none;
    border-radius: 3px;
    width: 18px;
    height: 18px;
    font-size: .8rem;
    line-height: 1;
    cursor: pointer;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 0;
    z-index: 5;
}

.fm-editable .fm-delete-btn {
    display: flex;
}

.fm-delete-btn:hover {
    background: #dc3545;
}

.fm-resize-handle {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 14px;
    height: 14px;
    background: rgba(255, 255, 255, .8);
    border: 2px solid #6c757d;
    border-radius: 3px 0 0 0;
    cursor: se-resize;
    display: none;
    z-index: 5;
}

.fm-editable .fm-resize-handle {
    display: block;
}

/* ── Indicador "modo añadir" ── */
.fm-add-hint {
    position: absolute;
    bottom: 12px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(0, 0, 0, .75);
    color: #fff;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: .8rem;
    pointer-events: none;
    display: flex;
    align-items: center;
    gap: 6px;
    z-index: 50;
}

/* ── Panel de información lateral ── */
#fm-info-panel-wrapper {
    position: absolute;
    top: 0;
    right: 0;
    height: 100%;
    width: 360px;
    z-index: 50;
    transform: translateX(100%);
    transition: transform .3s ease;
    overflow: hidden;
    box-shadow: -4px 0 20px rgba(0, 0, 0, .12);
}

.fm-info-panel {
    width: 360px;
    min-height: 0;
    height: 100%;
}

.fm-panel-header {
    position: sticky;
    top: 0;
    background: #fff;
    z-index: 5;
}

.fm-panel-body {
    overflow-y: auto;
    max-height: calc(100vh - 220px);
}

/* ── Tarjetas de activos ── */
.fm-asset-group-title {
    font-size: .8rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .03em;
    color: #6c757d;
    border-bottom: 1px solid #dee2e6;
    padding-bottom: 4px;
}

.fm-asset-card {
    background: #f8f9fa;
    border: 1px solid #e9ecef;
    border-radius: 6px;
    padding: 8px 10px;
    margin-bottom: 6px;
    font-size: .8rem;
    transition: background .15s;
}

.fm-asset-card:hover {
    background: #e9ecef;
}

.fm-asset-name {
    font-size: .8rem;
    word-break: break-word;
}

/* ── Tickets en el panel ── */
.fm-ticket-item {
    background: rgba(255, 193, 7, .1);
    border-left: 3px solid #ffc107;
    padding: 4px 6px;
    border-radius: 0 4px 4px 0;
    margin-bottom: 4px;
}

/* ── Búsqueda ── */
#fm-search-results {
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    z-index: 200;
    border-radius: 6px;
    font-size: .85rem;
}

#fm-search-results .dropdown-item {
    white-space: normal;
}

/* ── Dispositivos de red: destacado especial ── */
.fm-asset-group--network .fm-asset-group-title {
    border-bottom-color: #0d6efd;
}

.fm-asset-card--network {
    background: #f0f4ff;
    border-color: #bad3fb;
    border-left: 3px solid #0d6efd;
}

.fm-asset-card--network:hover {
    background: #ddeaff;
}

/* ── Tarjeta clicable ── */
.fm-asset-card--link {
    cursor: pointer;
    transition: transform .1s, box-shadow .1s;
}

.fm-asset-card--link:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 10px rgba(0, 0, 0, .1);
}

.fm-serial {
    font-family: ui-monospace, 'Cascadia Code', monospace;
    font-size: .72rem;
    letter-spacing: .02em;
}

/* ── Página de administración ── */
#buildings-accordion .accordion-button::after {
    margin-left: 8px;
}

#buildings-accordion .accordion-button {
    font-size: .95rem;
}

/* ── Rectángulo de preview al dibujar nueva ubicación ── */
#fm-draw-preview {
    position: absolute;
    border: 2px dashed #0078ff;
    background: rgba(0, 120, 255, .12);
    pointer-events: none;
    z-index: 40;
    box-sizing: border-box;
    border-radius: 3px;
}

#fm-draw-preview::after {
    content: attr(data-label);
    position: absolute;
    bottom: calc(100% + 4px);
    left: 0;
    background: #0078ff;
    color: #fff;
    font-size: .65rem;
    padding: 2px 6px;
    border-radius: 3px;
    white-space: nowrap;
}

/* ── Responsive ── */
@media (max-width: 768px) {
    .fm-left-panel {
        display: none !important;
    }

    .fm-info-panel {
        width: 100vw !important;
    }

    #fm-info-panel-wrapper {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        z-index: 300;
        overflow-y: auto;
        max-height: 60vh;
    }
}
</style>

<!-- ============================================================
     BARRA DE HERRAMIENTAS
     ============================================================ -->
<div class="fm-toolbar d-flex align-items-center gap-2 px-3 py-2 bg-white border-bottom flex-wrap">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="me-2">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= $adminUrl ?>">FloorMap</a></li>
            <?php if ($building['name']): ?>
                <li class="breadcrumb-item"><?= htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8') ?></li>
            <?php endif; ?>
            <?php if ($floor['name']): ?>
                <li class="breadcrumb-item"><?= htmlspecialchars($floor['name'], ENT_QUOTES, 'UTF-8') ?></li>
            <?php endif; ?>
            <li class="breadcrumb-item active fw-semibold"><?= htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') ?>
            </li>
        </ol>
    </nav>

    <div class="flex-grow-1"></div>

    <!-- Búsqueda -->
    <div id="fm-search-container" class="position-relative">
        <div class="input-group input-group-sm" style="width:240px;">
            <span class="input-group-text"><i class="ti ti-search"></i></span>
            <input type="text" id="fm-search-input" class="form-control" placeholder="Buscar aula, equipo, usuario...">
        </div>
        <div id="fm-search-results" class="dropdown-menu shadow-sm w-100"
            style="display:none; max-height:300px; overflow-y:auto;"></div>
    </div>

    <!-- Zoom -->
    <div class="btn-group btn-group-sm">
        <button id="fm-btn-zoom-out" class="btn btn-outline-secondary" title="Reducir zoom">
            <i class="ti ti-zoom-out"></i>
        </button>
        <button class="btn btn-outline-secondary" id="fm-zoom-label"
            style="min-width:52px; pointer-events:none;">100%</button>
        <button id="fm-btn-zoom-in" class="btn btn-outline-secondary" title="Ampliar zoom">
            <i class="ti ti-zoom-in"></i>
        </button>
        <button id="fm-btn-zoom-reset" class="btn btn-outline-secondary" title="Restablecer zoom">
            <i class="ti ti-zoom-cancel"></i>
        </button>
    </div>

    <?php if ($isAdmin): ?>
        <!-- Controles de administrador -->
        <button id="fm-btn-edit" class="btn btn-sm btn-outline-primary">
            <i class="ti ti-pencil me-1"></i>Editar plano
        </button>
        <div id="fm-add-btn-wrapper" style="display:none;">
            <button id="fm-btn-add" class="btn btn-sm btn-outline-success">
                <i class="ti ti-plus me-1"></i>Añadir ubicación
            </button>
        </div>
        <a href="<?= $configUrl ?>" class="btn btn-sm btn-outline-secondary" title="Configurar plano">
            <i class="ti ti-settings"></i>
        </a>
    <?php endif; ?>

</div>

<!-- ============================================================
     ÁREA PRINCIPAL
     ============================================================ -->
<div class="fm-workspace d-flex" style="height:calc(100vh - 130px); overflow:hidden;">

    <!-- ── Panel izquierdo: estadísticas y leyenda ── -->
    <div class="fm-left-panel bg-white border-end p-3 d-flex flex-column"
        style="width:210px; flex-shrink:0; overflow-y:auto;">

        <h6 class="fw-bold text-uppercase small text-muted mb-3">Estadísticas</h6>
        <div class="list-group list-group-flush small mb-3">
            <div class="list-group-item px-0 py-1 border-0 d-flex justify-content-between">
                <span>Ubicaciones</span>
                <strong id="fm-stat-total-locs">–</strong>
            </div>
            <div class="list-group-item px-0 py-1 border-0 d-flex justify-content-between">
                <span>Total activos</span>
                <strong id="fm-stat-total-assets">–</strong>
            </div>
            <div class="list-group-item px-0 py-1 border-0 d-flex justify-content-between">
                <span class="text-warning">Con incidencias</span>
                <strong id="fm-stat-with-tickets" class="text-warning">–</strong>
            </div>
        </div>

        <h6 class="fw-bold text-uppercase small text-muted mb-2">Estado</h6>
        <div class="d-flex flex-column gap-2 small">
            <div class="d-flex align-items-center gap-2">
                <span class="fm-legend-dot" style="background:#28a745;"></span>
                <span>Operativo (<span id="fm-stat-green">–</span>)</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="fm-legend-dot" style="background:#ffc107;"></span>
                <span>Incidencias (<span id="fm-stat-yellow">–</span>)</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="fm-legend-dot" style="background:#dc3545;"></span>
                <span>Crítico (<span id="fm-stat-red">–</span>)</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="fm-legend-dot" style="background:#adb5bd;"></span>
                <span>Sin activos (<span id="fm-stat-grey">–</span>)</span>
            </div>
        </div>

        <hr>

        <h6 class="fw-bold text-uppercase small text-muted mb-2">Plano</h6>
        <div class="small text-muted">
            <div class="mb-1"><?= htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($map['description']): ?>
                <div class="text-muted"><?= htmlspecialchars($map['description'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <div class="mt-2">
                <span class="fw-semibold"><?= count($locations) ?></span>
                ubicaciones
            </div>
        </div>

    </div>

    <!-- ── Área del plano ── -->
    <div class="fm-center flex-grow-1 overflow-auto bg-light position-relative p-3" id="fm-map-container">

        <?php if (!$imageUrl): ?>
            <div class="d-flex align-items-center justify-content-center h-100 text-muted">
                <div class="text-center">
                    <i class="ti ti-map-off fs-1 d-block mb-2"></i>
                    <p>Este plano no tiene imagen cargada.</p>
                    <?php if ($isAdmin): ?>
                        <a href="<?= $configUrl ?>" class="btn btn-outline-primary btn-sm">
                            <i class="ti ti-upload me-1"></i>Subir imagen
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div id="fm-map-wrapper" style="position:relative; display:inline-block; min-width:100%;">
                <img id="fm-map-image" src="<?= $imageUrl ?>"
                    alt="<?= htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') ?>"
                    style="max-width:100%; display:block; user-select:none;" ondragstart="return false;">
                <div id="fm-locations-layer"
                    style="position:absolute; top:0; left:0; width:100%; height:100%; pointer-events:none;">
                    <!-- Las ubicaciones se renderizan por JS -->
                </div>
                <!-- Indicador de modo añadir -->
                <div id="fm-add-hint" class="fm-add-hint" style="display:none;">
                    <i class="ti ti-map-pin me-1"></i>Haz clic en el plano para colocar la ubicación
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- ── Panel lateral derecho de información (sobrepuesto, no empuja el mapa) ── -->
    <div id="fm-info-panel-wrapper">
        <div class="fm-info-panel bg-white border-start d-flex flex-column" style="width:360px; height:100%;">

            <!-- Cabecera del panel -->
            <div class="fm-panel-header d-flex align-items-start justify-content-between p-3 border-bottom">
                <div class="flex-grow-1 me-2">
                    <h5 class="mb-0 fw-bold" id="fm-panel-title">Ubicación</h5>
                    <div class="text-muted small mt-1" id="fm-panel-subtitle"></div>
                    <div class="mt-2" id="fm-panel-status-badge"></div>
                </div>
                <div class="d-flex flex-column gap-1">
                    <button id="fm-btn-close-panel" class="btn btn-sm btn-outline-secondary" title="Cerrar">
                        <i class="ti ti-x"></i>
                    </button>
                    <?php if ($isAdmin): ?>
                        <button id="fm-panel-edit-btn" class="btn btn-sm btn-outline-primary" title="Editar ubicación">
                            <i class="ti ti-pencil"></i>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Cuerpo del panel -->
            <div class="fm-panel-body flex-grow-1 overflow-y-auto p-3" id="fm-panel-body">
                <div class="text-center text-muted py-5">
                    <i class="ti ti-hand-click fs-2 d-block mb-2"></i>
                    Haz clic en una ubicación para ver sus activos.
                </div>
            </div>

        </div>
    </div>

</div>

<!-- ============================================================
     DATOS PARA JS (application/json: la CSP de GLPI 11 no lo bloquea)
     ============================================================ -->
<script type="application/json" id="fm-config-data"><?= json_encode([
    'mapId'      => (int) $mapId,
    'isAdmin'    => (bool) $isAdmin,
    'ajaxBase'   => $ajaxBase,
    'frontBase'  => $frontBase,
    'addLocUrl'  => $webDir . '/front/location.form.php?maps_id=' . $mapId,
], JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
<script type="application/json" id="fm-locations-data"><?= $locationsJson ?></script>

<!-- ============================================================
     JS INLINE — FloorMap
     ============================================================ -->
<script>
/**
 * floormap.js – Lógica del visor interactivo de planos FloorMap.
 *
 * Funcionalidades:
 *  - Renderizado de ubicaciones sobre la imagen del plano
 *  - Código de colores por estado (verde/amarillo/rojo/gris)
 *  - Drag & drop para reposicionar ubicaciones (modo edición)
 *  - Redimensionamiento por arrastre (modo edición)
 *  - Panel lateral con activos al hacer clic en una ubicación
 *  - Búsqueda global con centrado automático
 *  - Zoom con rueda del ratón y botones
 *  - Modo "añadir ubicación" al hacer clic en el plano
 */
(function () {
    'use strict';

    // =========================================================================
    // ESTADO GLOBAL
    // =========================================================================

    /** @type {{ mapId:number, isAdmin:boolean, ajaxBase:string, frontBase:string, addLocUrl:string }} */
    let CFG = {};
    /** @type {Array<{id:number, name:string, code:string, type:string, locations_id:number, pos_x:number, pos_y:number, width:number, height:number}>} */
    let locations = [];
    /** @type {Object.<number, {status:string, tickets:number}>} */
    let statuses = {};

    let isEditMode = false;
    let isAddMode  = false;
    let isDragging = false;
    let isResizing = false;
    let scale      = 1;

    // ID de la ubicación actualmente seleccionada en el panel
    let selectedLocId = null;

    // =========================================================================
    // ARRANQUE
    // =========================================================================

    function init() {
        // Leer configuración desde bloques <script type="application/json">
        // Estos NO son bloqueados por la CSP de GLPI 11 (no son JS ejecutable)
        try {
            const cfgEl  = document.getElementById('fm-config-data');
            const locsEl = document.getElementById('fm-locations-data');
            if (cfgEl)  CFG       = JSON.parse(cfgEl.textContent);
            if (locsEl) locations = JSON.parse(locsEl.textContent);
        } catch (e) {
            console.error('[FloorMap] Error al leer configuración:', e);
        }

        console.log('[FloorMap] init() — CFG:', CFG, '| locations:', locations.length);

        if (!CFG.mapId) {
            console.warn('[FloorMap] CFG.mapId no encontrado, saliendo.');
            return;
        }

        // Esperar a que la imagen esté cargada para dimensionar correctamente
        const img = document.getElementById('fm-map-image');
        if (img) {
            if (img.complete) {
                loadStatusesAndRender();
            } else {
                img.addEventListener('load', loadStatusesAndRender);
            }
        }

        setupMapControls();
        setupToolbarButtons();
        setupSearch();
    }

    // =========================================================================
    // BOTONES DE TOOLBAR (addEventListener en lugar de onclick inline)
    // GLPI 11 usa CSP estricta que bloquea atributos onclick="..."
    // =========================================================================

    function setupToolbarButtons() {
        function bind(id, fn) {
            const el = document.getElementById(id);
            if (el) el.addEventListener('click', fn);
        }
        bind('fm-btn-zoom-out',    function () { setScale(Math.max(0.25, scale - 0.2)); });
        bind('fm-btn-zoom-in',     function () { setScale(Math.min(4, scale + 0.2)); });
        bind('fm-btn-zoom-reset',  function () { setScale(1); });
        bind('fm-btn-edit',        function () { floormapToggleEditMode(); });
        bind('fm-btn-add',         function () { floormapToggleAddMode(); });
        bind('fm-btn-close-panel', function () { floormapClosePanel(); });
        bind('fm-panel-edit-btn',  function () { floormapEditLocation(); });
    }

    // =========================================================================
    // CARGA DE ESTADOS Y RENDERIZADO
    // =========================================================================

    function loadStatusesAndRender() {
        if (!CFG.mapId) return;

        fetch(CFG.ajaxBase + 'get_statuses.php?map_id=' + CFG.mapId + '&stats=1')
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    statuses = data.statuses || {};
                    if (data.stats) updateStats(data.stats);
                }
                renderLocations();
            })
            .catch(() => renderLocations());
    }

    // =========================================================================
    // RENDERIZADO DE UBICACIONES
    // =========================================================================

    function renderLocations() {
        const layer = document.getElementById('fm-locations-layer');
        if (!layer) return;
        layer.innerHTML = '';

        locations.forEach(loc => {
            const el = buildLocationElement(loc);
            layer.appendChild(el);
        });

        layer.style.pointerEvents = 'none';
    }

    function buildLocationElement(loc) {
        const info    = statuses[loc.id] || {};
        const status  = info.status  || 'grey';
        const tickets = info.tickets || 0;

        const el = document.createElement('div');
        el.className  = `fm-location fm-status-${status}${isEditMode ? ' fm-editable' : ''}`;
        el.id         = 'fm-loc-' + loc.id;
        el.dataset.id          = loc.id;
        el.dataset.locName     = loc.name;
        el.dataset.locType     = loc.type;
        el.dataset.locationsId = loc.locations_id;

        el.style.left   = loc.pos_x  + '%';
        el.style.top    = loc.pos_y  + '%';
        el.style.width  = loc.width  + '%';
        el.style.height = loc.height + '%';
        el.style.pointerEvents = 'auto';

        const typeIcon  = getTypeEmoji(loc.type);
        const safeName  = escHtml(loc.name);
        const safeCode  = loc.code ? escHtml(loc.code) : '';
        const ticketBadge = tickets > 0
            ? `<span class="fm-ticket-badge" title="${tickets} ticket${tickets !== 1 ? 's' : ''} abierto${tickets !== 1 ? 's' : ''}">${tickets}</span>`
            : '';

        const editControls = (isEditMode && CFG.isAdmin)
            ? `<button class="fm-delete-btn" data-id="${loc.id}" title="Eliminar ubicación">×</button>
               <div class="fm-resize-handle" data-id="${loc.id}"></div>`
            : '';

        el.innerHTML = `
            <div class="fm-location-inner">
                <span class="fm-loc-icon" aria-hidden="true">${typeIcon}</span>
                <span class="fm-loc-name">${safeName}</span>
                ${safeCode ? `<span class="fm-loc-code">${safeCode}</span>` : ''}
                ${ticketBadge}
            </div>
            ${editControls}
        `;

        // Click en el elemento (no en controles de edición)
        el.addEventListener('click', function (e) {
            if (e.target.classList.contains('fm-delete-btn') ||
                e.target.classList.contains('fm-resize-handle') ||
                isDragging || isResizing) {
                return;
            }
            e.stopPropagation();
            showLocationPanel(loc);
        });

        // Botón eliminar
        const delBtn = el.querySelector('.fm-delete-btn');
        if (delBtn) {
            delBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                deleteLocation(loc.id);
            });
        }

        // Drag & resize
        if (isEditMode && CFG.isAdmin) {
            setupDrag(el, loc);
            const handle = el.querySelector('.fm-resize-handle');
            if (handle) setupResize(handle, el, loc);
        }

        return el;
    }

    // =========================================================================
    // DRAG & DROP (reposicionar)
    // =========================================================================

    function setupDrag(el, loc) {
        el.addEventListener('mousedown', function (e) {
            if (e.target.classList.contains('fm-resize-handle') ||
                e.target.classList.contains('fm-delete-btn')) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();

            const wrapper = document.getElementById('fm-map-wrapper');
            if (!wrapper) return;

            isDragging = true;
            el.classList.add('fm-dragging');

            const wRect  = wrapper.getBoundingClientRect();
            const startMX = e.clientX;
            const startMY = e.clientY;
            const startPX = loc.pos_x;
            const startPY = loc.pos_y;

            function onMove(ev) {
                const dx = ((ev.clientX - startMX) / wRect.width)  * 100;
                const dy = ((ev.clientY - startMY) / wRect.height) * 100;

                loc.pos_x = clamp(startPX + dx, 0, 100 - loc.width);
                loc.pos_y = clamp(startPY + dy, 0, 100 - loc.height);

                el.style.left = loc.pos_x + '%';
                el.style.top  = loc.pos_y + '%';
            }

            function onUp() {
                isDragging = false;
                el.classList.remove('fm-dragging');
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                savePosition(loc);
            }

            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        });
    }

    // =========================================================================
    // RESIZE
    // =========================================================================

    function setupResize(handle, el, loc) {
        handle.addEventListener('mousedown', function (e) {
            e.preventDefault();
            e.stopPropagation();

            const wrapper = document.getElementById('fm-map-wrapper');
            if (!wrapper) return;

            isResizing = true;
            el.classList.add('fm-resizing');

            const wRect  = wrapper.getBoundingClientRect();
            const startMX = e.clientX;
            const startMY = e.clientY;
            const startW  = loc.width;
            const startH  = loc.height;

            function onMove(ev) {
                const dw = ((ev.clientX - startMX) / wRect.width)  * 100;
                const dh = ((ev.clientY - startMY) / wRect.height) * 100;

                loc.width  = clamp(startW + dw, 2, 100 - loc.pos_x);
                loc.height = clamp(startH + dh, 2, 100 - loc.pos_y);

                el.style.width  = loc.width  + '%';
                el.style.height = loc.height + '%';
            }

            function onUp() {
                isResizing = false;
                el.classList.remove('fm-resizing');
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                savePosition(loc);
            }

            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        });
    }

    // =========================================================================
    // GUARDAR POSICIÓN (AJAX)
    // =========================================================================

    function savePosition(loc) {
        const body = new URLSearchParams({
            id:     loc.id,
            pos_x:  loc.pos_x.toFixed(4),
            pos_y:  loc.pos_y.toFixed(4),
            width:  loc.width.toFixed(4),
            height: loc.height.toFixed(4),
        });

        fetch(CFG.ajaxBase + 'save_location.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    body,
        })
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    console.warn('[FloorMap] No se pudo guardar la posición:', data.error);
                }
            })
            .catch(err => console.warn('[FloorMap] Error al guardar posición:', err));
    }

    // =========================================================================
    // PANEL DE INFORMACIÓN (activos)
    // =========================================================================

    function showLocationPanel(loc) {
        selectedLocId = loc.id;

        // Resaltar ubicación seleccionada
        document.querySelectorAll('.fm-location').forEach(el => el.classList.remove('fm-selected'));
        const locEl = document.getElementById('fm-loc-' + loc.id);
        if (locEl) locEl.classList.add('fm-selected');

        // Abrir panel
        openPanel();

        // Cabecera
        const title    = document.getElementById('fm-panel-title');
        const subtitle = document.getElementById('fm-panel-subtitle');
        const badge    = document.getElementById('fm-panel-status-badge');
        const body     = document.getElementById('fm-panel-body');

        if (title)    title.textContent    = loc.name;
        if (subtitle) subtitle.textContent = (loc.code ? loc.code + ' · ' : '') + getTypeLabel(loc.type);
        if (badge) {
            const statusInfo = statuses[loc.id] || {};
            badge.innerHTML  = renderStatusBadge(statusInfo.status || 'grey', statusInfo.tickets || 0);
        }
        if (body) body.innerHTML = '<div class="d-flex align-items-center gap-2 text-muted py-4"><div class="spinner-border spinner-border-sm"></div>Cargando activos...</div>';

        // Guardar ID para edición
        const editBtn = document.getElementById('fm-panel-edit-btn');
        if (editBtn) editBtn.dataset.locId = loc.id;

        // Llamada AJAX
        if (loc.locations_id && loc.locations_id > 0) {
            fetch(CFG.ajaxBase + 'get_assets.php?locations_id=' + loc.locations_id + '&maploc_id=' + loc.id)
                .then(r => r.json())
                .then(data => {
                    if (body) body.innerHTML = renderAssetsHtml(data);
                })
                .catch(() => {
                    if (body) body.innerHTML = '<div class="alert alert-danger">Error al cargar activos.</div>';
                });
        } else {
            if (body) body.innerHTML = renderNoGlpiLocation();
        }
    }

    function openPanel() {
        const wrapper = document.getElementById('fm-info-panel-wrapper');
        if (wrapper) wrapper.style.transform = 'translateX(0)';
    }

    function floormapClosePanel() {
        const wrapper = document.getElementById('fm-info-panel-wrapper');
        if (wrapper) wrapper.style.transform = 'translateX(100%)';
        document.querySelectorAll('.fm-location').forEach(el => el.classList.remove('fm-selected'));
        selectedLocId = null;
    }

    function floormapEditLocation() {
        if (!selectedLocId) return;
        window.location.href = CFG.frontBase + 'location.form.php?id=' + selectedLocId + '&maps_id=' + CFG.mapId;
    }

    // =========================================================================
    // RENDERIZADO DEL PANEL
    // =========================================================================

    function renderAssetsHtml(data) {
        if (!data.success) {
            return `<div class="alert alert-warning">${escHtml(data.error || 'Error desconocido')}</div>`;
        }

        const assets  = data.assets  || [];
        const tickets = data.tickets || [];
        const stats   = data.stats   || {};
        let html = '';

        // Estadísticas de activos
        if (Object.keys(stats).length > 0) {
            html += '<div class="d-flex flex-wrap gap-2 mb-3">';
            for (const [label, count] of Object.entries(stats)) {
                html += `<span class="badge bg-light text-dark border"><strong>${count}</strong> ${escHtml(label)}</span>`;
            }
            html += '</div>';
        }

        // Alerta de tickets
        if (tickets.length > 0) {
            html += `<div class="alert alert-warning alert-sm d-flex align-items-center gap-2 py-2 mb-3">
                <i class="ti ti-alert-triangle"></i>
                <span><strong>${tickets.length}</strong> ticket${tickets.length !== 1 ? 's' : ''} abierto${tickets.length !== 1 ? 's' : ''}</span>
            </div>`;
            tickets.forEach(t => {
                const pClass = t.priority >= 5 ? 'text-danger' : 'text-warning';
                html += `<div class="fm-ticket-item d-flex align-items-start gap-2 mb-1 small">
                    <i class="ti ti-ticket ${pClass} mt-1 flex-shrink-0"></i>
                    <span>${escHtml(t.name || '(sin título)')}</span>
                </div>`;
            });
            html += '<hr>';
        }

        if (assets.length === 0) {
            html += '<div class="text-center text-muted py-3"><i class="ti ti-device-desktop-off fs-3 d-block mb-1"></i>Sin activos en esta ubicación.</div>';
            return html;
        }

        // Agrupar por tipo
        const groups = {};
        assets.forEach(a => {
            if (!groups[a.type_label]) groups[a.type_label] = { icon: a.icon, items: [] };
            groups[a.type_label].items.push(a);
        });

        for (const [typeLabel, group] of Object.entries(groups)) {
            // Destacar grupos de red con un estilo diferente
            const isNetwork = ['Equipos de red', 'Equipos pasivos DC', 'Dispositivos no gestionados'].includes(typeLabel);
            html += `<div class="fm-asset-group mb-3${isNetwork ? ' fm-asset-group--network' : ''}">
                <h6 class="fm-asset-group-title d-flex align-items-center gap-1 mb-2${isNetwork ? ' text-primary' : ''}">
                    <i class="${escHtml(group.icon)}"></i>
                    ${escHtml(typeLabel)}
                    <span class="badge ${isNetwork ? 'bg-primary' : 'bg-secondary'} ms-auto">${group.items.length}</span>
                </h6>`;

            group.items.forEach(a => {
                const statusClass = getStatusBadgeClass(a.status_label);
                // Tarjeta completa clicable → abre activo en pestaña nueva
                html += `<a href="${escHtml(a.link)}" target="_blank" rel="noopener"
                    class="fm-asset-card${isNetwork ? ' fm-asset-card--network' : ''} fm-asset-card--link d-block text-decoration-none text-dark">
                    <div class="d-flex align-items-start justify-content-between gap-1 mb-1">
                        <span class="fw-semibold fm-asset-name">${escHtml(a.name)}</span>
                        <span class="d-flex align-items-center gap-1 flex-shrink-0">
                            ${a.status_label ? `<span class="badge ${statusClass} text-nowrap">${escHtml(a.status_label)}</span>` : ''}
                            <i class="ti ti-external-link text-muted" style="font-size:.75rem;"></i>
                        </span>
                    </div>
                    ${a.serial    ? `<div class="small mt-1 fm-serial"><i class="ti ti-barcode me-1"></i><span class="text-muted">S/N:</span> <strong>${escHtml(a.serial)}</strong></div>` : '<div class="small text-muted mt-1 fst-italic">Sin número de serie</div>'}
                    ${a.extra     ? `<div class="small text-muted mt-1"><i class="ti ti-network me-1 text-primary"></i><code class="text-primary">${escHtml(a.extra)}</code></div>` : ''}
                    ${a.user_name ? `<div class="small text-muted mt-1"><i class="ti ti-user-circle me-1"></i>${escHtml(a.user_name)}</div>` : ''}
                </a>`;
            });

            html += '</div>';
        }

        return html;
    }

    function renderNoGlpiLocation() {
        const addUrl = CFG.frontBase + 'location.form.php?id=' + (selectedLocId || 0) + '&maps_id=' + CFG.mapId;
        return `<div class="text-center text-muted py-4">
            <i class="ti ti-link-off fs-2 d-block mb-2"></i>
            <p class="small">Esta área no tiene vinculada una ubicación GLPI.</p>
            ${CFG.isAdmin ? `<a href="${escHtml(addUrl)}" class="btn btn-sm btn-outline-primary"><i class="ti ti-pencil me-1"></i>Editar y vincular</a>` : ''}
        </div>`;
    }

    function renderStatusBadge(status, tickets) {
        const cfg = {
            green:  { cls: 'bg-success',              label: 'Operativo' },
            yellow: { cls: 'bg-warning text-dark',    label: `${tickets} incidencia${tickets !== 1 ? 's' : ''}` },
            red:    { cls: 'bg-danger',               label: 'Crítico' },
            grey:   { cls: 'bg-secondary',            label: 'Sin activos' },
        };
        const { cls, label } = cfg[status] || cfg.grey;
        return `<span class="badge ${cls}">${label}</span>`;
    }

    // =========================================================================
    // ELIMINAR UBICACIÓN (desde modo edición)
    // =========================================================================

    function deleteLocation(id) {
        if (!confirm('¿Eliminar esta ubicación del plano?')) return;

        fetch(CFG.ajaxBase + 'delete_location.php', {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    new URLSearchParams({ id }),
        })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const el = document.getElementById('fm-loc-' + id);
                    if (el) el.remove();
                    locations = locations.filter(l => l.id !== id);
                    if (selectedLocId === id) floormapClosePanel();
                } else {
                    alert('Error al eliminar: ' + (data.error || ''));
                }
            })
            .catch(() => alert('Error de conexión.'));
    }

    // =========================================================================
    // MODO EDICIÓN
    // =========================================================================

    function floormapToggleEditMode() {
        isEditMode = !isEditMode;
        const btn        = document.getElementById('fm-btn-edit');
        const addWrapper = document.getElementById('fm-add-btn-wrapper');

        if (btn) {
            btn.innerHTML = isEditMode
                ? '<i class="ti ti-pencil-off me-1"></i>Desactivar edición'
                : '<i class="ti ti-pencil me-1"></i>Editar plano';
            btn.classList.toggle('btn-primary', isEditMode);
            btn.classList.toggle('btn-outline-primary', !isEditMode);
        }

        if (addWrapper) addWrapper.style.display = isEditMode ? '' : 'none';

        // Desactivar modo añadir si estaba activo
        if (!isEditMode && isAddMode) {
            floormapToggleAddMode();
        }

        renderLocations();
    }

    // =========================================================================
    // MODO AÑADIR UBICACIÓN  (dibujar recuadro con arrastre)
    // =========================================================================

    // Rectángulo de preview creado en el DOM mientras se arrastra
    let drawPreview = null;
    // Datos del dibujo en curso
    let drawData    = null;

    function floormapToggleAddMode() {
        isAddMode = !isAddMode;
        const btn     = document.getElementById('fm-btn-add');
        const wrapper = document.getElementById('fm-map-wrapper');
        const hint    = document.getElementById('fm-add-hint');

        if (btn) {
            btn.innerHTML = isAddMode
                ? '<i class="ti ti-x me-1"></i>Cancelar'
                : '<i class="ti ti-plus me-1"></i>Añadir ubicación';
            btn.classList.toggle('btn-warning', isAddMode);
            btn.classList.toggle('btn-outline-success', !isAddMode);
        }

        if (wrapper) wrapper.style.cursor = isAddMode ? 'crosshair' : '';
        if (hint)    hint.style.display   = isAddMode ? 'flex' : 'none';

        if (isAddMode) {
            wrapper && wrapper.addEventListener('mousedown', onDrawStart);
        } else {
            wrapper && wrapper.removeEventListener('mousedown', onDrawStart);
            cancelDraw();
        }
    }

    /**
     * Inicia el dibujo del recuadro al hacer mousedown sobre el wrapper.
     */
    function onDrawStart(e) {
        // Ignorar si clic en ubicación existente o botón
        if (e.target.closest('.fm-location')) return;
        if (e.button !== 0) return;               // solo botón izquierdo

        e.preventDefault();
        e.stopPropagation();

        const wrapper = document.getElementById('fm-map-wrapper');
        if (!wrapper) return;

        const wRect = wrapper.getBoundingClientRect();

        // Coordenadas de inicio en % respecto al wrapper (sin escala)
        const startX = clamp((e.clientX - wRect.left) / wRect.width  * 100, 0, 100);
        const startY = clamp((e.clientY - wRect.top)  / wRect.height * 100, 0, 100);

        drawData = { startX, startY, wRect };

        // Crear el div de preview
        drawPreview = document.createElement('div');
        drawPreview.id = 'fm-draw-preview';
        drawPreview.style.left   = startX + '%';
        drawPreview.style.top    = startY + '%';
        drawPreview.style.width  = '0';
        drawPreview.style.height = '0';
        wrapper.appendChild(drawPreview);

        document.addEventListener('mousemove', onDrawMove);
        document.addEventListener('mouseup',   onDrawEnd);
    }

    /**
     * Actualiza el rectángulo de preview mientras se mueve el ratón.
     */
    function onDrawMove(e) {
        if (!drawData || !drawPreview) return;

        const { startX, startY, wRect } = drawData;

        const curX = clamp((e.clientX - wRect.left) / wRect.width  * 100, 0, 100);
        const curY = clamp((e.clientY - wRect.top)  / wRect.height * 100, 0, 100);

        const x = Math.min(startX, curX);
        const y = Math.min(startY, curY);
        const w = Math.abs(curX - startX);
        const h = Math.abs(curY - startY);

        drawPreview.style.left   = x + '%';
        drawPreview.style.top    = y + '%';
        drawPreview.style.width  = w + '%';
        drawPreview.style.height = h + '%';

        // Etiqueta con dimensiones
        drawPreview.setAttribute('data-label', w.toFixed(1) + '% × ' + h.toFixed(1) + '%');
    }

    /**
     * Al soltar el ratón: si el recuadro es suficientemente grande, redirige
     * al formulario con pos_x, pos_y, width y height pre-rellenados.
     * Si es un simple clic (sin arrastre), lo ignora.
     */
    function onDrawEnd(e) {
        document.removeEventListener('mousemove', onDrawMove);
        document.removeEventListener('mouseup',   onDrawEnd);

        if (!drawData || !drawPreview) return;

        const { startX, startY, wRect } = drawData;

        const curX = clamp((e.clientX - wRect.left) / wRect.width  * 100, 0, 100);
        const curY = clamp((e.clientY - wRect.top)  / wRect.height * 100, 0, 100);

        const px = Math.min(startX, curX);
        const py = Math.min(startY, curY);
        const pw = Math.abs(curX - startX);
        const ph = Math.abs(curY - startY);

        cancelDraw();

        // Umbral mínimo de 1% para considerarlo un recuadro real
        if (pw < 1 || ph < 1) return;

        window.location.href = CFG.addLocUrl
            + '&pos_x='  + px.toFixed(2)
            + '&pos_y='  + py.toFixed(2)
            + '&width='  + pw.toFixed(2)
            + '&height=' + ph.toFixed(2);
    }

    /**
     * Limpia el estado de dibujo y elimina el preview del DOM.
     */
    function cancelDraw() {
        if (drawPreview) {
            drawPreview.remove();
            drawPreview = null;
        }
        drawData = null;
    }

    // =========================================================================
    // ZOOM
    // =========================================================================

    function setScale(newScale) {
        scale = newScale;
        const wrapper = document.getElementById('fm-map-wrapper');
        if (wrapper) {
            wrapper.style.transform       = `scale(${scale})`;
            wrapper.style.transformOrigin = 'top left';
        }
        const label = document.getElementById('fm-zoom-label');
        if (label) label.textContent = Math.round(scale * 100) + '%';
    }

    function setupMapControls() {
        const container = document.getElementById('fm-map-container');
        if (!container) return;
        container.addEventListener('wheel', function (e) {
            e.preventDefault();
            if (e.deltaY < 0) setScale(Math.min(4, scale + 0.2));
            else              setScale(Math.max(0.25, scale - 0.2));
        }, { passive: false });
    }

    // =========================================================================
    // BÚSQUEDA
    // =========================================================================

    function setupSearch() {
        const input = document.getElementById('fm-search-input');
        if (!input) return;

        input.addEventListener('input', debounce(function () {
            const q = this.value.trim();
            if (q.length < 2) { clearSearch(); return; }
            fetch(CFG.ajaxBase + 'search.php?q=' + encodeURIComponent(q) + '&map_id=' + CFG.mapId)
                .then(r => r.json())
                .then(data => showSearchResults(data.results || []))
                .catch(() => { });
        }, 300));

        document.addEventListener('click', function (e) {
            if (!e.target.closest('#fm-search-container')) clearSearch();
        });
    }

    function showSearchResults(results) {
        const box = document.getElementById('fm-search-results');
        if (!box) return;

        if (results.length === 0) {
            box.innerHTML    = '<div class="dropdown-item text-muted py-2">Sin resultados</div>';
            box.style.display = 'block';
            return;
        }

        box.innerHTML = results.map(r => `
            <a href="#" class="dropdown-item d-flex align-items-center gap-2 py-2"
               data-loc-id="${r.loc_id || ''}" data-type="${r.type}" data-id="${r.id}">
                <i class="${escHtml(r.icon)} flex-shrink-0"></i>
                <div>
                    <div class="fw-semibold">${escHtml(r.name)}</div>
                    ${r.context ? `<div class="small text-muted">${escHtml(r.context)}</div>` : ''}
                </div>
            </a>
        `).join('');

        box.querySelectorAll('a').forEach(a => {
            a.addEventListener('click', function (e) {
                e.preventDefault();
                const locId = parseInt(this.dataset.locId, 10);
                if (locId > 0) {
                    const loc = locations.find(l => l.id === locId);
                    if (loc) {
                        centerOnLocation(loc);
                        showLocationPanel(loc);
                    }
                }
                clearSearch();
            });
        });

        box.style.display = 'block';
    }

    function clearSearch() {
        const box = document.getElementById('fm-search-results');
        if (box) { box.innerHTML = ''; box.style.display = 'none'; }
    }

    function centerOnLocation(loc) {
        const container = document.getElementById('fm-map-container');
        const wrapper   = document.getElementById('fm-map-wrapper');
        if (!container || !wrapper) return;

        const wRect = wrapper.getBoundingClientRect();
        const cx = (loc.pos_x + loc.width  / 2) / 100 * wRect.width  * scale;
        const cy = (loc.pos_y + loc.height / 2) / 100 * wRect.height * scale;

        container.scrollTo({
            left:     cx - container.clientWidth  / 2,
            top:      cy - container.clientHeight / 2,
            behavior: 'smooth',
        });

        // Parpadeo de resaltado
        const el = document.getElementById('fm-loc-' + loc.id);
        if (el) {
            el.classList.add('fm-highlight');
            setTimeout(() => el.classList.remove('fm-highlight'), 2000);
        }
    }

    // =========================================================================
    // ACTUALIZACIÓN DE ESTADÍSTICAS
    // =========================================================================

    function updateStats(stats) {
        const set = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };
        set('fm-stat-total-locs',   stats.total_locations ?? 0);
        set('fm-stat-total-assets', stats.total_assets    ?? 0);
        set('fm-stat-with-tickets', stats.with_tickets    ?? 0);
        set('fm-stat-green',  stats.green  ?? 0);
        set('fm-stat-yellow', stats.yellow ?? 0);
        set('fm-stat-red',    stats.red    ?? 0);
        set('fm-stat-grey',   stats.grey   ?? 0);
    }

    // =========================================================================
    // UTILIDADES
    // =========================================================================

    function escHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g,  '&amp;')
            .replace(/</g,  '&lt;')
            .replace(/>/g,  '&gt;')
            .replace(/"/g,  '&quot;')
            .replace(/'/g,  '&#039;');
    }

    function clamp(val, min, max) {
        return Math.min(max, Math.max(min, val));
    }

    function debounce(fn, delay) {
        let t;
        return function (...args) {
            clearTimeout(t);
            t = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    function getTypeEmoji(type) {
        const map = {
            aula:        '🏫',
            laboratorio: '🔬',
            despacho:    '🪑',
            biblioteca:  '📚',
            salon:       '🎭',
            almacen:     '📦',
            pasillo:     '🚶',
            servicio:    '🚻',
            comedor:     '🍽️',
            gimnasio:    '🏋️',
            otro:        '📍',
        };
        return map[type] || '📍';
    }

    function getTypeLabel(type) {
        const map = {
            aula:        'Aula',
            laboratorio: 'Laboratorio',
            despacho:    'Despacho',
            biblioteca:  'Biblioteca',
            salon:       'Salón de actos',
            almacen:     'Almacén',
            pasillo:     'Pasillo / Vestíbulo',
            servicio:    'Servicios',
            comedor:     'Comedor',
            gimnasio:    'Gimnasio / Pabellón',
            otro:        'Otro',
        };
        return map[type] || type;
    }

    function getStatusBadgeClass(statusLabel) {
        if (!statusLabel) return 'bg-secondary';
        const s = statusLabel.toLowerCase();
        if (s.includes('activ') || s.includes('ok') || s.includes('operativ')) return 'bg-success text-white';
        if (s.includes('avería') || s.includes('roto') || s.includes('fuera')) return 'bg-danger text-white';
        if (s.includes('reparac') || s.includes('proceso'))                    return 'bg-warning text-dark';
        return 'bg-secondary text-white';
    }

    // =========================================================================
    // ARRANCAR
    // =========================================================================

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}());
</script>

<?php Html::footer(); ?>