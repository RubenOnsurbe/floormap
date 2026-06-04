<?php

/**
 * FloorMap – Formulario de Planta (Crear / Editar / Eliminar).
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

Session::checkLoginUser();

$webDir = Plugin::getWebDir('floormap', true);
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$buildingsId = (int) ($_GET['buildings_id'] ?? $_POST['buildings_id'] ?? 0);
$action = $_POST['action'] ?? '';

// ──────────────────────────────────────────────────────────────────────────────
// Acciones POST
// ──────────────────────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $levelOrder = (int) ($_POST['level_order'] ?? 0);
        $bId = (int) ($_POST['buildings_id'] ?? 0);

        if ($name === '' || $bId <= 0) {
            Session::addMessageAfterRedirect('El nombre y el edificio son obligatorios.', false, ERROR);
            Html::redirect($webDir . '/front/floor.form.php?id=' . $id . '&buildings_id=' . $bId);
            exit;
        }

        global $DB;
        // Obtener entidad del edificio
        $bRow = $DB->request(['SELECT' => 'entities_id', 'FROM' => 'glpi_plugin_floormap_buildings', 'WHERE' => ['id' => $bId]])->current();
        $entityId = $bRow ? (int) $bRow['entities_id'] : 0;
        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            $DB->update('glpi_plugin_floormap_floors', [
                'name' => $name,
                'level_order' => $levelOrder,
                'buildings_id' => $bId,
                'entities_id' => $entityId,
                'date_modification' => $now,
            ], ['id' => $id]);
            Session::addMessageAfterRedirect('Planta actualizada correctamente.', false, INFO);
        } else {
            $DB->insert('glpi_plugin_floormap_floors', [
                'name' => $name,
                'level_order' => $levelOrder,
                'buildings_id' => $bId,
                'entities_id' => $entityId,
                'date_creation' => $now,
                'date_modification' => $now,
            ]);
            Session::addMessageAfterRedirect('Planta creada correctamente.', false, INFO);
        }

        Html::redirect($webDir . '/front/admin.php');
        exit;
    }

    if ($action === 'delete' && $id > 0) {
        global $DB;
        $maps = $DB->request(['SELECT' => ['id', 'image_filename'], 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['floors_id' => $id]]);
        foreach ($maps as $map) {
            $DB->delete('glpi_plugin_floormap_maplocs', ['maps_id' => (int) $map['id']]);
            \GlpiPlugin\Floormap\FloorMap::deleteImage($map['image_filename'] ?? '');
            $DB->delete('glpi_plugin_floormap_maps', ['id' => (int) $map['id']]);
        }
        $DB->delete('glpi_plugin_floormap_floors', ['id' => $id]);

        Session::addMessageAfterRedirect('Planta eliminada.', false, INFO);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// Cargar datos
// ──────────────────────────────────────────────────────────────────────────────

global $DB;

$floor = ['id' => 0, 'name' => '', 'level_order' => 0, 'buildings_id' => $buildingsId, 'entities_id' => 0];

if ($id > 0) {
    $row = $DB->request(['FROM' => 'glpi_plugin_floormap_floors', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        Session::addMessageAfterRedirect('Planta no encontrada.', false, ERROR);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
    $floor = $row;
    $buildingsId = (int) $row['buildings_id'];
}

// Cargar edificio para mostrar en el formulario
$building = ['id' => $buildingsId, 'name' => '(sin edificio)'];
if ($buildingsId > 0) {
    $bRow = $DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_plugin_floormap_buildings', 'WHERE' => ['id' => $buildingsId]])->current();
    if ($bRow) {
        $building = $bRow;
    }
}

$pageTitle = $id > 0 ? 'Editar planta' : 'Nueva planta';
Html::header($pageTitle, $webDir . '/front/floor.form.php', 'management');

$adminUrl = htmlspecialchars($webDir . '/front/admin.php', ENT_QUOTES, 'UTF-8');
$formUrl = htmlspecialchars($webDir . '/front/floor.form.php', ENT_QUOTES, 'UTF-8');

?>
<div class="container py-4" style="max-width:600px;">

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $adminUrl ?>">FloorMap</a></li>
            <li class="breadcrumb-item"><?= htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8') ?></li>
            <li class="breadcrumb-item active"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="ti ti-stairs me-2"></i><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
            </h5>
        </div>
        <div class="card-body">

            <?php Html::displayMessageAfterRedirect(); ?>

            <form method="POST" action="<?= $formUrl ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) $floor['id'] ?>">
                <input type="hidden" name="buildings_id" value="<?= $buildingsId ?>">
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Edificio</label>
                    <input type="text" class="form-control" readonly
                        value="<?= htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Nombre de la planta <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control"
                        value="<?= htmlspecialchars($floor['name'], ENT_QUOTES, 'UTF-8') ?>" required maxlength="255"
                        placeholder="Ej: Planta Baja, Primera Planta...">
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Orden de visualización</label>
                    <input type="number" name="level_order" class="form-control"
                        value="<?= (int) $floor['level_order'] ?>" min="0" step="1" style="max-width:120px;">
                    <div class="form-text">Número para ordenar las plantas (0 = primero).</div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>
                        <?= $id > 0 ? 'Guardar cambios' : 'Crear planta' ?>
                    </button>
                    <a href="<?= $adminUrl ?>" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>

        </div>
    </div>

    <?php if ($id > 0): ?>
        <div class="card mt-3 border-danger">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <strong class="text-danger">Zona peligrosa</strong>
                    <p class="mb-0 text-muted small">Eliminar la planta borrará sus planos y ubicaciones.</p>
                </div>
                <form method="POST" action="<?= $formUrl ?>"
                    onsubmit="return confirm('¿Eliminar la planta y todos sus datos?');">
                    <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="ti ti-trash me-1"></i>Eliminar planta
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>
<?php Html::footer(); ?>