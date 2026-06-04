<?php

/**
 * FloorMap – Página de administración principal.
 * Muestra el árbol de Edificios > Plantas > Planos y estadísticas globales.
 */

include(dirname(__DIR__, 3) . '/inc/includes.php');

use GlpiPlugin\Floormap\Building;
use GlpiPlugin\Floormap\Floor;
use GlpiPlugin\Floormap\FloorMap;
use GlpiPlugin\Floormap\MapLocation;

Session::checkLoginUser();

$webDir = Plugin::getWebDir('floormap', true);
$selfUrl = $webDir . '/front/admin.php';
$isAdmin = Session::haveRight('config', UPDATE)
    || Session::haveRight(Building::$rightname, UPDATE);

Html::header('FloorMap', $selfUrl, 'management');

$buildings = [];
$totalFloors = 0;
$totalMaps = 0;
$totalLocs = 0;
$dbError = null;

try {
    $buildings = Building::getAllForCurrentEntity();
    $totalFloors = Floor::countAll();
    $totalMaps = FloorMap::countAll();
    $totalLocs = MapLocation::countAll();
} catch (\Throwable $e) {
    $dbError = $e->getMessage();
}

?>
<div class="container-fluid py-3">

    <!-- ===== Cabecera ===== -->
    <div class="d-flex align-items-center justify-content-between mb-4">
        <h2 class="mb-0">
            <i class="ti ti-building me-2 text-primary"></i>FloorMap
            <small class="text-muted fs-6 fw-normal ms-2">Planos interactivos</small>
        </h2>
        <?php if ($isAdmin): ?>
            <a href="<?= htmlspecialchars($webDir . '/front/building.form.php', ENT_QUOTES, 'UTF-8') ?>"
                class="btn btn-primary">
                <i class="ti ti-plus me-1"></i>Nuevo edificio
            </a>
        <?php endif; ?>
    </div>

    <?php Html::displayMessageAfterRedirect(); ?>

    <?php if ($dbError !== null): ?>
        <div class="alert alert-danger">
            <strong>Error al cargar datos:</strong>
            <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- ===== Tarjetas de estadísticas ===== -->
    <div class="row g-3 mb-4">
        <?php
        $stats = [
            ['ti ti-building', 'Edificios', count($buildings), 'primary'],
            ['ti ti-stairs', 'Plantas', $totalFloors, 'info'],
            ['ti ti-map', 'Planos', $totalMaps, 'success'],
            ['ti ti-layout-2', 'Ubicaciones', $totalLocs, 'warning'],
        ];
        foreach ($stats as [$icon, $label, $value, $color]):
            ?>
            <div class="col-6 col-md-3">
                <div class="card h-100">
                    <div class="card-body text-center py-3">
                        <i class="<?= $icon ?> text-<?= $color ?>" style="font-size:2rem;"></i>
                        <div class="display-6 fw-bold mt-1"><?= $value ?></div>
                        <div class="text-muted small"><?= $label ?></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- ===== Árbol de edificios ===== -->
    <?php if (empty($buildings)): ?>
        <div class="card">
            <div class="card-body text-center py-5 text-muted">
                <i class="ti ti-building-off fs-1 d-block mb-3"></i>
                <p class="mb-1">No hay edificios configurados.</p>
                <?php if ($isAdmin): ?>
                    <a href="<?= htmlspecialchars($webDir . '/front/building.form.php', ENT_QUOTES, 'UTF-8') ?>"
                        class="btn btn-outline-primary btn-sm mt-2">
                        <i class="ti ti-plus me-1"></i>Crear primer edificio
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="accordion" id="buildings-accordion">
            <?php foreach ($buildings as $bIdx => $building):
                $floors = Floor::getAllForBuilding((int) $building['id']);
                $bName = htmlspecialchars($building['name'], ENT_QUOTES, 'UTF-8');
                $bId = (int) $building['id'];
                $collapseId = 'building-collapse-' . $bId;
                ?>
                <div class="accordion-item mb-2 border rounded">

                    <!-- Cabecera del edificio -->
                    <div class="accordion-header d-flex align-items-center px-3 py-2 gap-2">
                        <button
                            class="accordion-button collapsed fw-semibold flex-grow-1 bg-transparent border-0 p-0 text-start"
                            type="button" data-bs-toggle="collapse" data-bs-target="#<?= $collapseId ?>">
                            <i class="ti ti-building me-2 text-primary"></i>
                            <?= $bName ?>
                            <span class="badge bg-secondary ms-2"><?= count($floors) ?>
                                planta<?= count($floors) !== 1 ? 's' : '' ?></span>
                        </button>

                        <?php if ($isAdmin): ?>
                            <a href="<?= htmlspecialchars($webDir . '/front/floor.form.php?buildings_id=' . $bId, ENT_QUOTES, 'UTF-8') ?>"
                                class="btn btn-sm btn-outline-success" title="Añadir planta">
                                <i class="ti ti-stairs"></i> Añadir planta
                            </a>
                            <a href="<?= htmlspecialchars($webDir . '/front/building.form.php?id=' . $bId, ENT_QUOTES, 'UTF-8') ?>"
                                class="btn btn-sm btn-outline-secondary" title="Editar edificio">
                                <i class="ti ti-pencil"></i>
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- Plantas del edificio -->
                    <div id="<?= $collapseId ?>" class="accordion-collapse collapse">
                        <div class="accordion-body ps-4 pt-0">

                            <?php if (empty($floors)): ?>
                                <p class="text-muted small py-2">No hay plantas en este edificio.</p>
                            <?php else: ?>
                                <?php foreach ($floors as $floor):
                                    $maps = FloorMap::getAllForFloor((int) $floor['id']);
                                    $fName = htmlspecialchars($floor['name'], ENT_QUOTES, 'UTF-8');
                                    $fId = (int) $floor['id'];
                                    ?>
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center gap-2 py-1 border-bottom mb-2">
                                            <i class="ti ti-stairs text-info"></i>
                                            <span class="fw-semibold"><?= $fName ?></span>
                                            <span class="badge bg-light text-dark border"><?= count($maps) ?>
                                                plano<?= count($maps) !== 1 ? 's' : '' ?></span>
                                            <?php if ($isAdmin): ?>
                                                <a href="<?= htmlspecialchars($webDir . '/front/floormap.form.php?floors_id=' . $fId, ENT_QUOTES, 'UTF-8') ?>"
                                                    class="btn btn-sm btn-outline-success ms-auto" title="Añadir plano">
                                                    <i class="ti ti-map-plus"></i> Añadir plano
                                                </a>
                                                <a href="<?= htmlspecialchars($webDir . '/front/floor.form.php?id=' . $fId . '&buildings_id=' . $bId, ENT_QUOTES, 'UTF-8') ?>"
                                                    class="btn btn-sm btn-outline-secondary" title="Editar planta">
                                                    <i class="ti ti-pencil"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>

                                        <?php if (empty($maps)): ?>
                                            <p class="text-muted small ms-2">No hay planos en esta planta.</p>
                                        <?php else: ?>
                                            <div class="row g-2 ms-1">
                                                <?php foreach ($maps as $map):
                                                    $mName = htmlspecialchars($map['name'], ENT_QUOTES, 'UTF-8');
                                                    $mId = (int) $map['id'];
                                                    $locCount = MapLocation::countForMap($mId);
                                                    $hasImg = !empty($map['image_filename']);
                                                    $imgThumb = $hasImg
                                                        ? htmlspecialchars(FloorMap::getImageUrl($map['image_filename']), ENT_QUOTES, 'UTF-8')
                                                        : '';
                                                    $viewUrl = htmlspecialchars($webDir . '/front/map.php?id=' . $mId, ENT_QUOTES, 'UTF-8');
                                                    $editUrl = htmlspecialchars($webDir . '/front/floormap.form.php?id=' . $mId, ENT_QUOTES, 'UTF-8');
                                                    ?>
                                                    <div class="col-12 col-md-6 col-xl-4">
                                                        <div class="card h-100 shadow-sm">
                                                            <?php if ($hasImg): ?>
                                                                <img src="<?= $imgThumb ?>" class="card-img-top" alt="<?= $mName ?>"
                                                                    style="height:120px; object-fit:cover; background:#f8f9fa;">
                                                            <?php else: ?>
                                                                <div class="card-img-top d-flex align-items-center justify-content-center bg-light"
                                                                    style="height:120px;">
                                                                    <i class="ti ti-map-off text-muted" style="font-size:2.5rem;"></i>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="card-body py-2 px-3">
                                                                <h6 class="card-title mb-1"><?= $mName ?></h6>
                                                                <p class="text-muted small mb-2">
                                                                    <i class="ti ti-layout-2 me-1"></i><?= $locCount ?>
                                                                    ubicacione<?= $locCount !== 1 ? 's' : '' ?>
                                                                </p>
                                                                <div class="d-flex gap-2">
                                                                    <a href="<?= $viewUrl ?>" class="btn btn-sm btn-primary flex-grow-1">
                                                                        <i class="ti ti-eye me-1"></i>Ver plano
                                                                    </a>
                                                                    <?php if ($isAdmin): ?>
                                                                        <a href="<?= $editUrl ?>" class="btn btn-sm btn-outline-secondary"
                                                                            title="Configurar plano">
                                                                            <i class="ti ti-settings"></i>
                                                                        </a>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>
<?php Html::footer(); ?>