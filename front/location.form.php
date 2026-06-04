<?php

/**
 * FloorMap – Formulario de Ubicación sobre plano (Crear / Editar / Eliminar).
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\MapLocation;

Session::checkLoginUser();

$webDir  = Plugin::getWebDir('floormap', true);
$id      = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$mapsId  = (int) ($_GET['maps_id'] ?? $_POST['maps_id'] ?? 0);
$posX    = (float) ($_GET['pos_x'] ?? 0);
$posY    = (float) ($_GET['pos_y'] ?? 0);
$posW    = (float) ($_GET['width']  ?? 10);
$posH    = (float) ($_GET['height'] ?? 8);
$action  = $_POST['action'] ?? '';

// ──────────────────────────────────────────────────────────────────────────────
// Acciones POST
// ──────────────────────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($action === 'save') {
        $name        = trim($_POST['name'] ?? '');
        $code        = trim($_POST['code'] ?? '');
        $type        = $_POST['type'] ?? 'aula';
        $locationsId = (int) ($_POST['locations_id'] ?? 0);
        $mId         = (int) ($_POST['maps_id'] ?? 0);
        $px          = (float) ($_POST['pos_x'] ?? 0);
        $py          = (float) ($_POST['pos_y'] ?? 0);
        $pw          = max(3.0, (float) ($_POST['width'] ?? 10));
        $ph          = max(2.0, (float) ($_POST['height'] ?? 8));

        $validTypes = array_keys(MapLocation::getTypes());
        if (!in_array($type, $validTypes, true)) {
            $type = 'otro';
        }

        if ($name === '' || $mId <= 0) {
            Session::addMessageAfterRedirect('El nombre y el plano son obligatorios.', false, ERROR);
            Html::redirect($webDir . '/front/location.form.php?id=' . $id . '&maps_id=' . $mId);
            exit;
        }

        global $DB;

        // Obtener entidad del mapa
        $mRow     = $DB->request(['SELECT' => 'entities_id', 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $mId]])->current();
        $entityId = $mRow ? (int) $mRow['entities_id'] : 0;
        $now      = date('Y-m-d H:i:s');

        if ($id > 0) {
            $DB->update('glpi_plugin_floormap_maplocs', [
                'name'              => $name,
                'code'              => $code,
                'type'              => $type,
                'locations_id'      => $locationsId,
                'pos_x'             => $px,
                'pos_y'             => $py,
                'width'             => $pw,
                'height'            => $ph,
                'date_modification' => $now,
            ], ['id' => $id]);
            Session::addMessageAfterRedirect('Ubicación actualizada.', false, INFO);
        } else {
            $DB->insert('glpi_plugin_floormap_maplocs', [
                'name'              => $name,
                'code'              => $code,
                'type'              => $type,
                'locations_id'      => $locationsId,
                'maps_id'           => $mId,
                'entities_id'       => $entityId,
                'pos_x'             => $px,
                'pos_y'             => $py,
                'width'             => $pw,
                'height'            => $ph,
                'date_creation'     => $now,
                'date_modification' => $now,
            ]);
            Session::addMessageAfterRedirect('Ubicación añadida al plano.', false, INFO);
        }

        Html::redirect($webDir . '/front/map.php?id=' . $mId);
        exit;
    }

    if ($action === 'delete' && $id > 0) {
        global $DB;
        $row = $DB->request(['SELECT' => 'maps_id', 'FROM' => 'glpi_plugin_floormap_maplocs', 'WHERE' => ['id' => $id]])->current();
        $returnMapId = $row ? (int) $row['maps_id'] : $mapsId;
        $DB->delete('glpi_plugin_floormap_maplocs', ['id' => $id]);

        Session::addMessageAfterRedirect('Ubicación eliminada.', false, INFO);
        Html::redirect($webDir . '/front/map.php?id=' . $returnMapId);
        exit;
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// Cargar datos
// ──────────────────────────────────────────────────────────────────────────────

global $DB;

$loc = [
    'id' => 0, 'name' => '', 'code' => '', 'type' => 'aula',
    'locations_id' => 0, 'maps_id' => $mapsId,
    'pos_x' => $posX, 'pos_y' => $posY, 'width' => $posW, 'height' => $posH,
];

if ($id > 0) {
    $row = $DB->request(['FROM' => 'glpi_plugin_floormap_maplocs', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        Session::addMessageAfterRedirect('Ubicación no encontrada.', false, ERROR);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
    $loc    = $row;
    $mapsId = (int) $row['maps_id'];
}

// Datos del mapa para breadcrumb
$map = ['id' => $mapsId, 'name' => '(sin plano)'];
if ($mapsId > 0) {
    $mRow = $DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $mapsId]])->current();
    if ($mRow) {
        $map = $mRow;
    }
}

$pageTitle = $id > 0 ? 'Editar ubicación' : 'Nueva ubicación';
Html::header($pageTitle, $webDir . '/front/location.form.php', 'management');

$mapUrl  = htmlspecialchars($webDir . '/front/map.php?id=' . $mapsId, ENT_QUOTES, 'UTF-8');
$formUrl = htmlspecialchars($webDir . '/front/location.form.php', ENT_QUOTES, 'UTF-8');
$types   = MapLocation::getTypes();

?>
<div class="container py-4" style="max-width:640px;">

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= htmlspecialchars($webDir . '/front/admin.php', ENT_QUOTES, 'UTF-8') ?>">FloorMap</a></li>
            <li class="breadcrumb-item"><a href="<?= $mapUrl ?>"><?= htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') ?></a></li>
            <li class="breadcrumb-item active"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="ti ti-layout-2 me-2"></i><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h5>
        </div>
        <div class="card-body">

            <?php Html::displayMessageAfterRedirect(); ?>

            <form method="POST" action="<?= $formUrl ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                <input type="hidden" name="maps_id" value="<?= $mapsId ?>">
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>

                <div class="row g-3 mb-3">
                    <div class="col-8">
                        <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control"
                               value="<?= htmlspecialchars($loc['name'], ENT_QUOTES, 'UTF-8') ?>"
                               required maxlength="255"
                               placeholder="Ej: Aula 1.1">
                    </div>
                    <div class="col-4">
                        <label class="form-label fw-semibold">Código</label>
                        <input type="text" name="code" class="form-control"
                               value="<?= htmlspecialchars($loc['code'], ENT_QUOTES, 'UTF-8') ?>"
                               maxlength="100"
                               placeholder="Ej: A1.1">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Tipo</label>
                    <select name="type" class="form-select">
                        <?php foreach ($types as $val => $label): ?>
                        <option value="<?= htmlspecialchars($val, ENT_QUOTES, 'UTF-8') ?>"
                                <?= ($loc['type'] ?? 'aula') === $val ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Ubicación GLPI asociada</label>
                    <?php
                    Location::dropdown([
                        'name'   => 'locations_id',
                        'value'  => (int) ($loc['locations_id'] ?? 0),
                        'entity' => $_SESSION['glpiactiveentities'] ?? [],
                    ]);
                    ?>
                    <div class="form-text">Vincula esta área del plano con una ubicación real de GLPI para obtener los activos automáticamente.</div>
                </div>

                <!-- Posición y tamaño -->
                <div class="card bg-light mb-4">
                    <div class="card-body py-2">
                        <div class="fw-semibold small text-muted mb-2">Posición y tamaño (% sobre el plano)</div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small mb-1">Posición X (%)</label>
                                <input type="number" name="pos_x" class="form-control form-control-sm"
                                       value="<?= round((float) $loc['pos_x'], 2) ?>" step="0.01" min="0" max="100">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Posición Y (%)</label>
                                <input type="number" name="pos_y" class="form-control form-control-sm"
                                       value="<?= round((float) $loc['pos_y'], 2) ?>" step="0.01" min="0" max="100">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Ancho (%)</label>
                                <input type="number" name="width" class="form-control form-control-sm"
                                       value="<?= round((float) ($loc['width'] ?? 10), 2) ?>" step="0.01" min="1" max="100">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">Alto (%)</label>
                                <input type="number" name="height" class="form-control form-control-sm"
                                       value="<?= round((float) ($loc['height'] ?? 8), 2) ?>" step="0.01" min="1" max="100">
                            </div>
                        </div>
                        <div class="form-text mt-1">También puedes ajustar la posición arrastrando directamente sobre el plano.</div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>
                        <?= $id > 0 ? 'Guardar cambios' : 'Añadir ubicación' ?>
                    </button>
                    <a href="<?= $mapUrl ?>" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>

        </div>
    </div>

    <?php if ($id > 0): ?>
    <div class="card mt-3 border-danger">
        <div class="card-body d-flex align-items-center justify-content-between">
            <div>
                <strong class="text-danger">Eliminar ubicación</strong>
                <p class="mb-0 text-muted small">Se eliminará el área del plano (no la ubicación GLPI).</p>
            </div>
            <form method="POST" action="<?= $formUrl ?>"
                  onsubmit="return confirm('¿Eliminar esta ubicación del plano?');">
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="maps_id" value="<?= $mapsId ?>">
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="ti ti-trash me-1"></i>Eliminar
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

</div>
<?php Html::footer(); ?>
