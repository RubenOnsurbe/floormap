<?php

/**
 * FloorMap – Formulario de Edificio (Crear / Editar / Eliminar).
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\Building;

Session::checkLoginUser();

$webDir = Plugin::getWebDir('floormap', true);
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

// ──────────────────────────────────────────────────────────────────────────────
// Acciones POST
// ──────────────────────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $entityId = (int) ($_POST['entities_id'] ?? $_SESSION['glpiactive_entity'] ?? 0);
        $isRecursive = isset($_POST['is_recursive']) ? 1 : 0;

        if ($name === '') {
            Session::addMessageAfterRedirect('El nombre del edificio es obligatorio.', false, ERROR);
            Html::redirect($webDir . '/front/building.form.php' . ($id ? '?id=' . $id : ''));
            exit;
        }

        global $DB;
        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            $DB->update('glpi_plugin_floormap_buildings', [
                'name' => $name,
                'description' => $description ?: null,
                'entities_id' => $entityId,
                'is_recursive' => $isRecursive,
                'date_modification' => $now,
            ], ['id' => $id]);
            Session::addMessageAfterRedirect('Edificio actualizado correctamente.', false, INFO);
        } else {
            $DB->insert('glpi_plugin_floormap_buildings', [
                'name' => $name,
                'description' => $description ?: null,
                'entities_id' => $entityId,
                'is_recursive' => $isRecursive,
                'date_creation' => $now,
                'date_modification' => $now,
            ]);
            Session::addMessageAfterRedirect('Edificio creado correctamente.', false, INFO);
        }

        Html::redirect($webDir . '/front/admin.php');
        exit;
    }

    if ($action === 'delete' && $id > 0) {
        global $DB;
        // Eliminar en cascada: ubicaciones → mapas → plantas → edificio
        $floors = $DB->request(['SELECT' => 'id', 'FROM' => 'glpi_plugin_floormap_floors', 'WHERE' => ['buildings_id' => $id]]);
        foreach ($floors as $floor) {
            $maps = $DB->request(['SELECT' => ['id', 'image_filename'], 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['floors_id' => (int) $floor['id']]]);
            foreach ($maps as $map) {
                $DB->delete('glpi_plugin_floormap_maplocs', ['maps_id' => (int) $map['id']]);
                \GlpiPlugin\Floormap\FloorMap::deleteImage($map['image_filename'] ?? '');
                $DB->delete('glpi_plugin_floormap_maps', ['id' => (int) $map['id']]);
            }
            $DB->delete('glpi_plugin_floormap_floors', ['id' => (int) $floor['id']]);
        }
        $DB->delete('glpi_plugin_floormap_buildings', ['id' => $id]);

        Session::addMessageAfterRedirect('Edificio eliminado.', false, INFO);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// Cargar registro existente
// ──────────────────────────────────────────────────────────────────────────────

$building = ['id' => 0, 'name' => '', 'description' => '', 'entities_id' => $_SESSION['glpiactive_entity'] ?? 0, 'is_recursive' => 0];

if ($id > 0) {
    global $DB;
    $row = $DB->request(['FROM' => 'glpi_plugin_floormap_buildings', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        Session::addMessageAfterRedirect('Edificio no encontrado.', false, ERROR);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
    $building = $row;
}

$pageTitle = $id > 0 ? 'Editar edificio' : 'Nuevo edificio';
Html::header($pageTitle, $webDir . '/front/building.form.php', 'management');

$adminUrl = htmlspecialchars($webDir . '/front/admin.php', ENT_QUOTES, 'UTF-8');
$formUrl = htmlspecialchars($webDir . '/front/building.form.php', ENT_QUOTES, 'UTF-8');

?>
<div class="container py-4" style="max-width:640px;">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $adminUrl ?>">FloorMap</a></li>
            <li class="breadcrumb-item active"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="ti ti-building me-2"></i><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
            </h5>
        </div>
        <div class="card-body">

            <?php Html::displayMessageAfterRedirect(); ?>

            <form method="POST" action="<?= $formUrl ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) $building['id'] ?>">
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control"
                        value="<?= htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8') ?>" required maxlength="255"
                        placeholder="Ej: Edificio Principal">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Descripción</label>
                    <textarea name="description" class="form-control" rows="3"
                        placeholder="Descripción opcional..."><?= htmlspecialchars($building['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Entidad</label>
                    <?php
                    Entity::dropdown([
                        'name' => 'entities_id',
                        'value' => (int) $building['entities_id'],
                        'entity' => $_SESSION['glpiactiveentities'] ?? [],
                    ]);
                    ?>
                </div>

                <div class="mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_recursive" id="is_recursive" value="1"
                            <?= $building['is_recursive'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_recursive">
                            Visible en subentidades (recursivo)
                        </label>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>
                        <?= $id > 0 ? 'Guardar cambios' : 'Crear edificio' ?>
                    </button>
                    <a href="<?= $adminUrl ?>" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </form>

        </div>
    </div>

    <!-- Eliminar -->
    <?php if ($id > 0): ?>
        <div class="card mt-3 border-danger">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <strong class="text-danger">Zona peligrosa</strong>
                    <p class="mb-0 text-muted small">Eliminar el edificio borrará también todas sus plantas, planos y
                        ubicaciones.</p>
                </div>
                <form method="POST" action="<?= $formUrl ?>"
                    onsubmit="return confirm('¿Eliminar el edificio y todos sus datos? Esta acción no se puede deshacer.');">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="ti ti-trash me-1"></i>Eliminar edificio
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>
<?php Html::footer(); ?>