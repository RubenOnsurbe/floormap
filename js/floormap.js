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
    let isAddMode = false;
    let isDragging = false;
    let isResizing = false;
    let scale = 1;

    // ID de la ubicación actualmente seleccionada en el panel
    let selectedLocId = null;

    // =========================================================================
    // ARRANQUE
    // =========================================================================

    function init() {
        // Leer configuración desde bloques <script type="application/json">
        // Estos NO son bloqueados por la CSP de GLPI 11 (no son JS ejecutable)
        try {
            const cfgEl = document.getElementById('fm-config-data');
            const locsEl = document.getElementById('fm-locations-data');
            if (cfgEl) CFG = JSON.parse(cfgEl.textContent);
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
        bind('fm-btn-zoom-out', function () { setScale(Math.max(0.25, scale - 0.2)); });
        bind('fm-btn-zoom-in', function () { setScale(Math.min(4, scale + 0.2)); });
        bind('fm-btn-zoom-reset', function () { setScale(1); });
        bind('fm-btn-edit', function () { window.floormapToggleEditMode(); });
        bind('fm-btn-add', function () { window.floormapToggleAddMode(); });
        bind('fm-btn-close-panel', function () { window.floormapClosePanel(); });
        bind('fm-panel-edit-btn', function () { window.floormapEditLocation(); });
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

        // Habilitar pointer events en el layer
        layer.style.pointerEvents = 'none';
    }

    function buildLocationElement(loc) {
        const info = statuses[loc.id] || {};
        const status = info.status || 'grey';
        const tickets = info.tickets || 0;

        const el = document.createElement('div');
        el.className = `fm-location fm-status-${status}${isEditMode ? ' fm-editable' : ''}`;
        el.id = 'fm-loc-' + loc.id;
        el.dataset.id = loc.id;
        el.dataset.locName = loc.name;
        el.dataset.locType = loc.type;
        el.dataset.locationsId = loc.locations_id;

        el.style.left = loc.pos_x + '%';
        el.style.top = loc.pos_y + '%';
        el.style.width = loc.width + '%';
        el.style.height = loc.height + '%';
        el.style.pointerEvents = 'auto';

        const typeIcon = getTypeEmoji(loc.type);
        const safeName = escHtml(loc.name);
        const safeCode = loc.code ? escHtml(loc.code) : '';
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

        // Drag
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

            const wRect = wrapper.getBoundingClientRect();
            const startMX = e.clientX;
            const startMY = e.clientY;
            const startPX = loc.pos_x;
            const startPY = loc.pos_y;

            function onMove(ev) {
                const dx = ((ev.clientX - startMX) / wRect.width) * 100;
                const dy = ((ev.clientY - startMY) / wRect.height) * 100;

                loc.pos_x = clamp(startPX + dx, 0, 100 - loc.width);
                loc.pos_y = clamp(startPY + dy, 0, 100 - loc.height);

                el.style.left = loc.pos_x + '%';
                el.style.top = loc.pos_y + '%';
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

            const wRect = wrapper.getBoundingClientRect();
            const startMX = e.clientX;
            const startMY = e.clientY;
            const startW = loc.width;
            const startH = loc.height;

            function onMove(ev) {
                const dw = ((ev.clientX - startMX) / wRect.width) * 100;
                const dh = ((ev.clientY - startMY) / wRect.height) * 100;

                loc.width = clamp(startW + dw, 2, 100 - loc.pos_x);
                loc.height = clamp(startH + dh, 2, 100 - loc.pos_y);

                el.style.width = loc.width + '%';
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
            id: loc.id,
            pos_x: loc.pos_x.toFixed(4),
            pos_y: loc.pos_y.toFixed(4),
            width: loc.width.toFixed(4),
            height: loc.height.toFixed(4),
        });

        fetch(CFG.ajaxBase + 'save_location.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body,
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
        const title = document.getElementById('fm-panel-title');
        const subtitle = document.getElementById('fm-panel-subtitle');
        const badge = document.getElementById('fm-panel-status-badge');
        const body = document.getElementById('fm-panel-body');

        if (title) title.textContent = loc.name;
        if (subtitle) subtitle.textContent = (loc.code ? loc.code + ' · ' : '') + getTypeLabel(loc.type);
        if (badge) {
            const statusInfo = statuses[loc.id] || {};
            badge.innerHTML = renderStatusBadge(statusInfo.status || 'grey', statusInfo.tickets || 0);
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
        if (wrapper) wrapper.style.width = '360px';
    }

    window.floormapClosePanel = function () {
        const wrapper = document.getElementById('fm-info-panel-wrapper');
        if (wrapper) wrapper.style.width = '0';
        document.querySelectorAll('.fm-location').forEach(el => el.classList.remove('fm-selected'));
        selectedLocId = null;
    };

    window.floormapEditLocation = function () {
        if (!selectedLocId) return;
        window.location.href = CFG.frontBase + 'location.form.php?id=' + selectedLocId + '&maps_id=' + CFG.mapId;
    };

    // =========================================================================
    // RENDERIZADO DEL PANEL
    // =========================================================================

    function renderAssetsHtml(data) {
        if (!data.success) {
            return `<div class="alert alert-warning">${escHtml(data.error || 'Error desconocido')}</div>`;
        }

        const assets = data.assets || [];
        const tickets = data.tickets || [];
        const stats = data.stats || {};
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
            html += `<div class="fm-asset-group mb-3">
                <h6 class="fm-asset-group-title d-flex align-items-center gap-1 mb-2">
                    <i class="${escHtml(group.icon)}"></i>
                    ${escHtml(typeLabel)}
                    <span class="badge bg-secondary ms-auto">${group.items.length}</span>
                </h6>`;

            group.items.forEach(a => {
                const statusClass = getStatusBadgeClass(a.status_label);
                html += `<div class="fm-asset-card">
                    <div class="d-flex align-items-start justify-content-between gap-1">
                        <a href="${escHtml(a.link)}" target="_blank" class="fw-semibold text-decoration-none fm-asset-name">${escHtml(a.name)}</a>
                        ${a.status_label ? `<span class="badge ${statusClass} text-nowrap">${escHtml(a.status_label)}</span>` : ''}
                    </div>
                    ${a.serial ? `<div class="small text-muted mt-1"><i class="ti ti-barcode me-1"></i>${escHtml(a.serial)}</div>` : ''}
                    ${a.user_name ? `<div class="small text-muted mt-1"><i class="ti ti-user-circle me-1"></i>${escHtml(a.user_name)}</div>` : ''}
                    ${a.date_mod ? `<div class="small text-muted mt-1"><i class="ti ti-clock me-1"></i>${escHtml(a.date_mod)}</div>` : ''}
                </div>`;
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
            green: { cls: 'bg-success', label: 'Operativo' },
            yellow: { cls: 'bg-warning text-dark', label: `${tickets} incidencia${tickets !== 1 ? 's' : ''}` },
            red: { cls: 'bg-danger', label: 'Crítico' },
            grey: { cls: 'bg-secondary', label: 'Sin activos' },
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
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ id }),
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

    window.floormapToggleEditMode = function () {
        isEditMode = !isEditMode;
        const btn = document.getElementById('fm-btn-edit');
        const addWrapper = document.getElementById('fm-add-btn-wrapper');

        if (btn) {
            btn.innerHTML = isEditMode
                ? '<i class="ti ti-pencil-off me-1"></i>Desactivar edición'
                : '<i class="ti ti-pencil me-1"></i>Editar plano';
            btn.classList.toggle('btn-primary', isEditMode);
            btn.classList.toggle('btn-outline-primary', !isEditMode);
        }

        if (addWrapper) addWrapper.style.display = isEditMode ? '' : 'none';

        // Reemplazar si estaba en modo añadir
        if (!isEditMode && isAddMode) {
            window.floormapToggleAddMode();
        }

        renderLocations();
    };

    // =========================================================================
    // MODO AÑADIR UBICACIÓN
    // =========================================================================

    window.floormapToggleAddMode = function () {
        isAddMode = !isAddMode;
        const btn = document.getElementById('fm-btn-add');
        const wrapper = document.getElementById('fm-map-wrapper');
        const hint = document.getElementById('fm-add-hint');

        if (btn) {
            btn.innerHTML = isAddMode
                ? '<i class="ti ti-x me-1"></i>Cancelar'
                : '<i class="ti ti-plus me-1"></i>Añadir ubicación';
            btn.classList.toggle('btn-warning', isAddMode);
            btn.classList.toggle('btn-outline-success', !isAddMode);
        }

        if (wrapper) wrapper.style.cursor = isAddMode ? 'crosshair' : '';
        if (hint) hint.style.display = isAddMode ? 'flex' : 'none';

        if (isAddMode) {
            wrapper && wrapper.addEventListener('click', onMapClickAdd);
        } else {
            wrapper && wrapper.removeEventListener('click', onMapClickAdd);
        }
    };

    function onMapClickAdd(e) {
        // No activar si se hizo clic en una ubicación existente
        if (e.target.closest('.fm-location')) return;

        const wrapper = document.getElementById('fm-map-wrapper');
        if (!wrapper) return;

        const rect = wrapper.getBoundingClientRect();
        const px = (((e.clientX - rect.left) / rect.width) * 100).toFixed(2);
        const py = (((e.clientY - rect.top) / rect.height) * 100).toFixed(2);

        // Redirigir al formulario de nueva ubicación con coordenadas pre-rellenadas
        window.location.href = CFG.addLocUrl
            + '&pos_x=' + px
            + '&pos_y=' + py;
    }

    // =========================================================================
    // ZOOM
    // =========================================================================

    window.floormapZoomIn = function () { setScale(Math.min(4, scale + 0.2)); };
    window.floormapZoomOut = function () { setScale(Math.max(0.25, scale - 0.2)); };
    window.floormapZoomReset = function () { setScale(1); };

    function setScale(newScale) {
        scale = newScale;
        const wrapper = document.getElementById('fm-map-wrapper');
        if (wrapper) {
            wrapper.style.transform = `scale(${scale})`;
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
            if (e.deltaY < 0) floormapZoomIn();
            else floormapZoomOut();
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
            box.innerHTML = '<div class="dropdown-item text-muted py-2">Sin resultados</div>';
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
        const wrapper = document.getElementById('fm-map-wrapper');
        if (!container || !wrapper) return;

        const wRect = wrapper.getBoundingClientRect();
        const cx = (loc.pos_x + loc.width / 2) / 100 * wRect.width * scale;
        const cy = (loc.pos_y + loc.height / 2) / 100 * wRect.height * scale;

        container.scrollTo({
            left: cx - container.clientWidth / 2,
            top: cy - container.clientHeight / 2,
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
        set('fm-stat-total-locs', stats.total_locations ?? 0);
        set('fm-stat-total-assets', stats.total_assets ?? 0);
        set('fm-stat-with-tickets', stats.with_tickets ?? 0);
        set('fm-stat-green', stats.green ?? 0);
        set('fm-stat-yellow', stats.yellow ?? 0);
        set('fm-stat-red', stats.red ?? 0);
        set('fm-stat-grey', stats.grey ?? 0);
    }

    // =========================================================================
    // UTILIDADES
    // =========================================================================

    function escHtml(str) {
        if (str == null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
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
            aula: '🏫',
            laboratorio: '🔬',
            despacho: '🪑',
            biblioteca: '📚',
            salon: '🎭',
            almacen: '📦',
            pasillo: '🚶',
            servicio: '🚻',
            comedor: '🍽️',
            gimnasio: '🏋️',
            otro: '📍',
        };
        return map[type] || '📍';
    }

    function getTypeLabel(type) {
        const map = {
            aula: 'Aula',
            laboratorio: 'Laboratorio',
            despacho: 'Despacho',
            biblioteca: 'Biblioteca',
            salon: 'Salón de actos',
            almacen: 'Almacén',
            pasillo: 'Pasillo / Vestíbulo',
            servicio: 'Servicios',
            comedor: 'Comedor',
            gimnasio: 'Gimnasio / Pabellón',
            otro: 'Otro',
        };
        return map[type] || type;
    }

    function getStatusBadgeClass(statusLabel) {
        if (!statusLabel) return 'bg-secondary';
        const s = statusLabel.toLowerCase();
        if (s.includes('activ') || s.includes('ok') || s.includes('operativ')) return 'bg-success text-white';
        if (s.includes('avería') || s.includes('roto') || s.includes('fuera')) return 'bg-danger text-white';
        if (s.includes('reparac') || s.includes('proceso')) return 'bg-warning text-dark';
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
