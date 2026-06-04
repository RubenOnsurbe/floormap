<?php

/**
 * FloorMap – Formulario de Plano (Crear / Editar / Eliminar + subida de imagen).
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\FloorMap;

Session::checkLoginUser();

$webDir = Plugin::getWebDir('floormap', true);
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$floorsId = (int) ($_GET['floors_id'] ?? $_POST['floors_id'] ?? 0);
$action = $_POST['action'] ?? '';

// ──────────────────────────────────────────────────────────────────────────────
// Acciones POST
// ──────────────────────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $fId = (int) ($_POST['floors_id'] ?? 0);
        $isRecursive = isset($_POST['is_recursive']) ? 1 : 0;

        if ($name === '' || $fId <= 0) {
            Session::addMessageAfterRedirect('El nombre y la planta son obligatorios.', false, ERROR);
            Html::redirect($webDir . '/front/floormap.form.php?id=' . $id . '&floors_id=' . $fId);
            exit;
        }

        global $DB;

        // Obtener entidad de la planta
        $fRow = $DB->request(['SELECT' => ['entities_id', 'buildings_id'], 'FROM' => 'glpi_plugin_floormap_floors', 'WHERE' => ['id' => $fId]])->current();
        $entityId = $fRow ? (int) $fRow['entities_id'] : 0;
        $now = date('Y-m-d H:i:s');

        // Gestión de imagen
        $imageFilename = '';
        $oldFilename = '';

        if ($id > 0) {
            $existing = $DB->request(['SELECT' => 'image_filename', 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $id]])->current();
            $oldFilename = $existing ? ($existing['image_filename'] ?? '') : '';
            $imageFilename = $oldFilename; // mantener imagen anterior por defecto
        }

        if (!empty($_FILES['image']['name'])) {
            try {
                $imageFilename = FloorMap::uploadImage($_FILES['image']);
                // Borrar imagen anterior si se reemplaza
                if ($oldFilename && $oldFilename !== $imageFilename) {
                    FloorMap::deleteImage($oldFilename);
                }
            } catch (\RuntimeException $e) {
                Session::addMessageAfterRedirect('Error al subir imagen: ' . $e->getMessage(), false, ERROR);
                Html::redirect($webDir . '/front/floormap.form.php?id=' . $id . '&floors_id=' . $fId);
                exit;
            }
        }

        if ($id > 0) {
            $fields = [
                'name' => $name,
                'description' => $description ?: null,
                'floors_id' => $fId,
                'entities_id' => $entityId,
                'is_recursive' => $isRecursive,
                'date_modification' => $now,
            ];
            if ($imageFilename) {
                $fields['image_filename'] = $imageFilename;
            }
            $DB->update('glpi_plugin_floormap_maps', $fields, ['id' => $id]);
            Session::addMessageAfterRedirect('Plano actualizado correctamente.', false, INFO);
        } else {
            $DB->insert('glpi_plugin_floormap_maps', [
                'name' => $name,
                'description' => $description ?: null,
                'floors_id' => $fId,
                'entities_id' => $entityId,
                'is_recursive' => $isRecursive,
                'image_filename' => $imageFilename,
                'date_creation' => $now,
                'date_modification' => $now,
            ]);
            $newId = $DB->insertId();
            Session::addMessageAfterRedirect('Plano creado. Ahora puedes añadir ubicaciones.', false, INFO);
            Html::redirect($webDir . '/front/map.php?id=' . $newId);
            exit;
        }

        Html::redirect($webDir . '/front/admin.php');
        exit;
    }

    if ($action === 'delete' && $id > 0) {
        global $DB;
        $row = $DB->request(['SELECT' => 'image_filename', 'FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $id]])->current();
        $DB->delete('glpi_plugin_floormap_maplocs', ['maps_id' => $id]);
        FloorMap::deleteImage($row['image_filename'] ?? '');
        $DB->delete('glpi_plugin_floormap_maps', ['id' => $id]);

        Session::addMessageAfterRedirect('Plano eliminado.', false, INFO);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// Cargar datos
// ──────────────────────────────────────────────────────────────────────────────

global $DB;

$map = ['id' => 0, 'name' => '', 'description' => '', 'floors_id' => $floorsId, 'image_filename' => '', 'is_recursive' => 0, 'entities_id' => 0];

if ($id > 0) {
    $row = $DB->request(['FROM' => 'glpi_plugin_floormap_maps', 'WHERE' => ['id' => $id]])->current();
    if (!$row) {
        Session::addMessageAfterRedirect('Plano no encontrado.', false, ERROR);
        Html::redirect($webDir . '/front/admin.php');
        exit;
    }
    $map = $row;
    $floorsId = (int) $row['floors_id'];
}

// Datos de la planta y edificio para breadcrumb
$floor = ['id' => $floorsId, 'name' => '(sin planta)', 'buildings_id' => 0];
$building = ['id' => 0, 'name' => '(sin edificio)'];
if ($floorsId > 0) {
    $fRow = $DB->request(['FROM' => 'glpi_plugin_floormap_floors', 'WHERE' => ['id' => $floorsId]])->current();
    if ($fRow) {
        $floor = $fRow;
        $bRow = $DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_plugin_floormap_buildings', 'WHERE' => ['id' => (int) $fRow['buildings_id']]])->current();
        if ($bRow) {
            $building = $bRow;
        }
    }
}

$pageTitle = $id > 0 ? 'Editar plano' : 'Nuevo plano';
Html::header($pageTitle, $webDir . '/front/floormap.form.php', 'management');

$adminUrl = htmlspecialchars($webDir . '/front/admin.php', ENT_QUOTES, 'UTF-8');
$formUrl = htmlspecialchars($webDir . '/front/floormap.form.php', ENT_QUOTES, 'UTF-8');
$viewUrl = $id > 0 ? htmlspecialchars($webDir . '/front/map.php?id=' . $id, ENT_QUOTES, 'UTF-8') : '';
$imgUrl = !empty($map['image_filename']) ? htmlspecialchars(FloorMap::getImageUrl($map['image_filename']), ENT_QUOTES, 'UTF-8') : '';

?>
<div class="container py-4" style="max-width:700px;">

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= $adminUrl ?>">FloorMap</a></li>
            <li class="breadcrumb-item"><?= htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8') ?></li>
            <li class="breadcrumb-item"><?= htmlspecialchars($floor['name'], ENT_QUOTES, 'UTF-8') ?></li>
            <li class="breadcrumb-item active"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></li>
        </ol>
    </nav>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="ti ti-map me-2"></i><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h5>
            <?php if ($viewUrl): ?>
                <a href="<?= $viewUrl ?>" class="btn btn-sm btn-outline-primary">
                    <i class="ti ti-eye me-1"></i>Ver plano
                </a>
            <?php endif; ?>
        </div>
        <div class="card-body">

            <?php Html::displayMessageAfterRedirect(); ?>

            <form method="POST" action="<?= $formUrl ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int) $map['id'] ?>">
                <input type="hidden" name="floors_id" value="<?= $floorsId ?>">
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Nombre del plano <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control"
                        value="<?= htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8') ?>" required maxlength="255"
                        placeholder="Ej: Plano Planta Baja">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Descripción</label>
                    <textarea name="description" class="form-control"
                        rows="2"><?= htmlspecialchars($map['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Imagen del plano
                        <?= $id > 0 ? '<span class="text-muted small">(dejar vacío para mantener la actual)</span>' : '<span class="text-danger">*</span>' ?>
                    </label>
                    <input type="file" name="image" class="form-control" accept="image/png,image/jpeg,image/svg+xml"
                        <?= $id === 0 ? 'required' : '' ?>>
                    <div class="form-text">Formatos: PNG, JPG, SVG. Tamaño máximo: 20 MB.</div>
                </div>

                <?php if ($imgUrl): ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted">Imagen actual</label>
                        <div class="border rounded overflow-hidden" style="max-height:200px;">
                            <img src="<?= $imgUrl ?>" alt="Plano actual"
                                style="max-width:100%; max-height:200px; object-fit:contain; display:block;">
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_recursive" id="is_recursive" value="1"
                            <?= $map['is_recursive'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_recursive">
                            Visible en subentidades (recursivo)
                        </label>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy me-1"></i>
                        <?= $id > 0 ? 'Guardar cambios' : 'Crear plano' ?>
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
                    <p class="mb-0 text-muted small">Eliminar el plano borrará todas las ubicaciones configuradas sobre él.
                    </p>
                </div>
                <form method="POST" action="<?= $formUrl ?>"
                    onsubmit="return confirm('¿Eliminar el plano y todas sus ubicaciones?');">
                    <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="ti ti-trash me-1"></i>Eliminar plano
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>
<?php Html::footer(); ?>