import { Capacitor, CapacitorHttp } from '@capacitor/core';
import './style.css';

const $ = (id) => document.getElementById(id);
let token = null;
let baseUrl = '';
let user = null;

const status = (message = '', error = false) => {
    $('status').textContent = message;
    $('status').className = message ? (error ? 'error' : 'success') : '';
};

const churchNames = new Map();
const churchName = (id) => churchNames.get(Number(id)) || `Iglesia ${id}`;

let circularEvidenceUrl = null;
function clearCircularDetail() {
    if (circularEvidenceUrl) URL.revokeObjectURL(circularEvidenceUrl);
    circularEvidenceUrl = null;
    const detail = $('circularDetail');
    detail.replaceChildren();
    detail.hidden = true;
}

async function loadCircularEvidence(rowId) {
    const result = await fetch(`${baseUrl}/circulares/${encodeURIComponent(rowId)}/evidencia`, {
        headers: { Accept: 'image/*', Authorization: `Bearer ${token}` },
        cache: 'no-store',
        credentials: 'omit',
        redirect: 'error',
    });
    if (!result.ok) throw new Error('No fue posible cargar la imagen adjunta.');
    const image = await result.blob();
    if (!image.type.startsWith('image/')) throw new Error('El archivo adjunto no es una imagen.');
    return URL.createObjectURL(image);
}

async function api(path, { method = 'GET', data } = {}) {
    const isFormData = typeof FormData !== 'undefined' && data instanceof FormData;
    const headers = { Accept: 'application/json' };
    if (!isFormData) headers['Content-Type'] = 'application/json';
    if (token) headers.Authorization = `Bearer ${token}`;
    let response;
    if (Capacitor.isNativePlatform() && !isFormData) {
        response = await CapacitorHttp.request({ url: `${baseUrl}/${path}`, method, headers, data, connectTimeout: 15000, readTimeout: 20000 });
    } else {
        const result = await fetch(`${baseUrl}/${path}`, {
            method,
            headers,
            body: data ? (isFormData ? data : JSON.stringify(data)) : undefined,
            cache: 'no-store',
            credentials: 'omit',
        });
        response = { status: result.status, data: result.status === 204 ? null : await result.json() };
    }
    if (response.status >= 400) {
        if (response.status === 401 && token) clearSession();
        const details = response.data?.errors ? Object.values(response.data.errors).flat().join('\n') : response.data?.message;
        throw new Error(details || `La solicitud no se completó (${response.status}).`);
    }
    return response.data;
}

function setPasswordVisible(visible) {
    $('password').type = visible ? 'text' : 'password';
    const button = $('togglePassword');
    button.textContent = visible ? 'Ocultar' : 'Mostrar';
    button.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
}

function clearSession() {
    token = null; user = null; $('appPanel').hidden = true; $('loginPanel').hidden = false; $('greeting').hidden = true;
    resetMonthlyForms();
    churchNames.clear();
    for (const select of document.querySelectorAll('.churchSelect')) select.replaceChildren();
    $('password').value = '';
    setPasswordVisible(false);
    for (const id of ['summaryData', 'membershipList', 'attendanceList', 'circularList']) $(id).replaceChildren();
    clearCircularDetail();
}

function resetMonthlyForms() {
    const today = new Date();
    for (const id of ['membershipForm', 'attendanceForm']) {
        const form = $(id); form.reset();
        form.elements.anio.value = today.getFullYear();
        form.elements.mes.value = today.getMonth() + 1;
    }
    updateAttendanceMeetingMinimum();
}

function updateAttendanceMeetingMinimum() {
    const { total_asistencias, numero_reuniones } = $('attendanceForm').elements;
    numero_reuniones.min = Number(total_asistencias.value) > 0 ? '1' : '0';
}

function setActiveSection(id) {
    for (const tab of document.querySelectorAll('[data-section]')) tab.setAttribute('aria-current', tab.dataset.section === id ? 'page' : 'false');
}

function stat(label, value, variantClass = 'stat wide') {
    const tile = document.createElement('div'); tile.className = variantClass;
    const strong = document.createElement('strong'); strong.textContent = value;
    const span = document.createElement('span'); span.textContent = label;
    tile.append(strong, span);
    return tile;
}

function record(lines, button, badges = []) {
    const item = document.createElement('div'); item.className = 'record';
    for (const line of lines) { const p = document.createElement('p'); p.textContent = line; item.append(p); }
    if (badges.length) {
        const row = document.createElement('div'); row.className = 'badge-row';
        for (const badge of badges) {
            const span = document.createElement('span');
            span.className = `pill-badge ${badge.type || 'pill-normal'}`;
            span.textContent = badge.text;
            row.append(span);
        }
        item.append(row);
    }
    if (button) item.append(button);
    return item;
}

function pagination(target, result, load) {
    if (result.last_page <= 1) return;
    const nav = document.createElement('div'); nav.className = 'pagination';
    nav.setAttribute('aria-label', 'Páginas de registros');
    for (const [label, page] of [['Anterior', result.current_page - 1], ['Siguiente', result.current_page + 1]]) {
        const button = document.createElement('button'); button.className = 'secondary'; button.textContent = label;
        button.disabled = page < 1 || page > result.last_page;
        button.addEventListener('click', () => run(() => load(page))); nav.append(button);
    }
    const label = document.createElement('small'); label.textContent = `Página ${result.current_page} de ${result.last_page}`; nav.append(label); target.append(nav);
}

async function loadSummary() {
    const { data } = await api('resumen'); const target = $('summaryData'); target.replaceChildren();
    const note = document.createElement('p'); note.className = 'summary-note'; note.textContent = data.criterio;
    target.append(
        stat('Miembros activos registrados', data.miembros_registrados === null ? 'Sin dato' : String(data.miembros_registrados), 'stat stat-navy'),
        stat('Iglesias con corte validado', `${data.iglesias_con_corte} / ${data.iglesias_del_ambito}`, 'stat stat-emerald'),
        stat(data.demostracion ? 'Último periodo de demostración' : 'Último periodo real validado', data.periodo || 'Sin cortes validados', 'stat wide'),
        note,
    );
}

async function loadMembership(page = 1) {
    const result = await api(`conteos?page=${page}`); const target = $('membershipList'); target.replaceChildren();
    for (const row of result.data) {
        const stateLabel = {
            validado: row.es_sintetico ? 'Validado en demostración' : 'Validado institucional',
            cerrado: 'Cerrado',
            borrador: 'Borrador pendiente',
        }[row.estado] || 'Estado sin clasificar';
        target.append(record(
            [
                `${String(row.mes).padStart(2, '0')}/${row.anio} · ${churchName(row.iglesia_id)}`,
                `${row.total_activos} miembros activos · Estado: ${row.estado}`,
                row.es_sintetico ? 'Datos de prueba funcional' : `Fuente: ${row.fuente_datos || 'Sin identificar'}`,
            ],
            null,
            [{ text: stateLabel, type: row.estado === 'borrador' ? 'pill-evidence' : 'pill-valid' }],
        ));
    }
    if (!result.data.length) target.textContent = 'No hay cortes registrados en tu ámbito.';
    pagination(target, result, loadMembership);
}

async function loadAttendance(page = 1) {
    const result = await api(`asistencias?page=${page}`); const target = $('attendanceList'); target.replaceChildren();
    for (const row of result.data) {
        target.append(record([
            `${String(row.mes).padStart(2, '0')}/${row.anio} · ${churchName(row.iglesia_id)}`,
            `${row.total_asistencias} asistencias acumuladas en ${row.numero_reuniones} reuniones`,
            row.es_sintetico ? 'Datos de prueba funcional' : `Fuente: ${row.fuente_datos || 'Sin identificar'}`,
        ]));
    }
    if (!result.data.length) target.textContent = 'No hay registros de asistencia.';
    pagination(target, result, loadAttendance);
}

async function renderCircularDetail(data, rowId) {
    clearCircularDetail();
    const article = $('circularDetail');

    const badges = document.createElement('div');
    badges.className = 'badge-row';
    const prio = document.createElement('span');
    prio.className = `pill-badge ${data.prioridad === 'urgente' ? 'pill-urgent' : 'pill-normal'}`;
    prio.textContent = data.prioridad === 'urgente' ? 'Prioridad urgente' : 'Prioridad normal';
    badges.append(prio);

    const hasImage = Boolean(data.tiene_imagen || data.imagen_evidencia);
    if (hasImage) {
        const evBadge = document.createElement('span');
        evBadge.className = 'pill-badge pill-evidence';
        evBadge.textContent = 'Nota con firmas adjunta';
        badges.append(evBadge);
    }

    const h = document.createElement('h2');
    h.textContent = data.titulo;

    const meta = document.createElement('div');
    meta.className = 'circular-meta';
    const senderText = data.remitente_nombre ? `Emitido por: ${data.remitente_nombre}` : 'Comunicado oficial IEMB';
    const dateText = data.fecha_envio ? ` · Fecha: ${String(data.fecha_envio).slice(0, 10)}` : '';
    meta.textContent = `${senderText}${dateText}`;

    const content = document.createElement('div');
    content.className = 'circularBody';
    content.textContent = data.contenido;

    article.append(badges, h, meta, content);

    if (hasImage && data.imagen_url) {
        const evBox = document.createElement('div');
        evBox.className = 'evidence-box';

        const evTitle = document.createElement('div');
        evTitle.className = 'evidence-title';
        evTitle.textContent = 'Evidencia Documental: Nota con Firmas Autorizadas';

        evBox.append(evTitle);
        try {
            circularEvidenceUrl = await loadCircularEvidence(rowId);

            const imgWrap = document.createElement('div');
            imgWrap.className = 'evidence-img-wrap';
            const img = document.createElement('img');
            img.className = 'evidence-img';
            img.src = circularEvidenceUrl;
            img.alt = `Nota firmada: ${data.titulo}`;

            const link = document.createElement('a');
            link.className = 'evidence-link';
            link.href = circularEvidenceUrl;
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = 'Ver nota firmada en tamaño completo';
            imgWrap.append(img, link);
            evBox.append(imgWrap);
        } catch (error) {
            const message = document.createElement('p');
            message.textContent = 'No fue posible cargar la imagen adjunta.';
            evBox.append(message);
        }
        article.append(evBox);
    }

    if (user?.acceso_distrital) {
        const uploadWrap = document.createElement('form');
        uploadWrap.className = 'evidence-upload-form';
        const label = document.createElement('label');
        label.textContent = hasImage
            ? 'Actualizar imagen de la nota firmada (JPG, PNG, WEBP)'
            : 'Adjuntar foto o escaneo de la nota con firmas (Evidencia)';
        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.name = 'imagen_evidencia';
        fileInput.accept = 'image/jpeg,image/png,image/webp';
        fileInput.required = true;
        label.append(fileInput);

        const uploadBtn = document.createElement('button');
        uploadBtn.type = 'submit';
        uploadBtn.className = 'btn-sm';
        uploadBtn.textContent = hasImage ? 'Reemplazar nota firmada' : 'Subir nota firmada';

        uploadWrap.append(label, uploadBtn);
        uploadWrap.addEventListener('submit', (ev) => {
            ev.preventDefault();
            if (!fileInput.files || !fileInput.files[0]) return;
            run(async () => {
                const formData = new FormData();
                formData.append('imagen_evidencia', fileInput.files[0]);
                const res = await api(`circulares/${rowId}/evidencia`, { method: 'POST', data: formData });
                const refreshed = await api(`circulares/${rowId}`);
                await loadCirculars();
                await renderCircularDetail(refreshed.data, rowId);
                status(res.message || 'Nota firmada actualizada.');
            });
        });
        article.append(uploadWrap);
    }

    article.hidden = false;
}

async function loadCirculars(page = 1) {
    clearCircularDetail();
    const result = await api(`circulares?page=${page}`); const target = $('circularList'); target.replaceChildren();
    for (const row of result.data) {
        const hasImage = Boolean(row.tiene_imagen || row.imagen_evidencia);
        const button = document.createElement('button');
        button.className = 'secondary btn-sm';
        button.textContent = hasImage ? 'Leer circular y ver nota firmada' : 'Leer circular';
        button.addEventListener('click', () => run(async () => {
            const { data } = await api(`circulares/${row.id}`);
            await renderCircularDetail(data, row.id);
            await api(`circulares/${row.id}/lectura`, { method: 'POST' });
        }));
        const badges = [
            {
                text: row.prioridad === 'urgente' ? 'Prioridad urgente' : 'Prioridad normal',
                type: row.prioridad === 'urgente' ? 'pill-urgent' : 'pill-normal',
            },
        ];
        if (hasImage) {
            badges.push({ text: 'Con nota firmada adjunta', type: 'pill-evidence' });
        }
        target.append(record([row.titulo], button, badges));
    }
    if (!result.data.length) target.textContent = 'No hay circulares disponibles para tu ámbito.';
    pagination(target, result, loadCirculars);
}

let busy = false;
async function run(action) {
    if (busy) return;
    busy = true;
    status();
    const enabled = [...document.querySelectorAll('button:not(:disabled)')];
    for (const button of enabled) button.disabled = true;
    try { await action(); } catch (error) { status(error.message || 'No fue posible conectar con la plataforma. Comprueba la conexión y la dirección.', true); }
    finally { for (const button of enabled) if (button.isConnected) button.disabled = false; busy = false; }
}

const configuredApiOrigin = import.meta.env.VITE_PLATFORM_API_URL?.replace(/\/api\/v1\/?$/, '');
$('server').value = Capacitor.isNativePlatform() ? (configuredApiOrigin || '') : location.origin;
$('togglePassword').addEventListener('click', () => setPasswordVisible($('password').type === 'password'));
$('loginForm').addEventListener('submit', (event) => {
    event.preventDefault();
    setPasswordVisible(false);
    run(async () => {
        const url = new URL($('server').value);
        const localWebPreview = !Capacitor.isNativePlatform() && url.protocol === 'http:' && ['localhost', '127.0.0.1'].includes(url.hostname);
        if (url.protocol !== 'https:' && !localWebPreview) throw new Error('Utiliza la dirección HTTPS de la plataforma.');
        baseUrl = `${url.origin}/api/v1`;
        const result = await api('login', { method: 'POST', data: { email: $('email').value, password: $('password').value } });
        token = result.token; user = result.user; $('password').value = '';
        resetMonthlyForms();
        $('userName').textContent = user.name; $('userRole').textContent = user.rol_display;
        $('userInitial').textContent = String(user.name || '?').charAt(0).toUpperCase();
        const churches = await api('iglesias');
        churchNames.clear();
        for (const church of churches.data) churchNames.set(church.id, church.nombre);
        for (const select of document.querySelectorAll('.churchSelect')) {
            select.replaceChildren();
            for (const church of churches.data) { const option = document.createElement('option'); option.value = church.id; option.textContent = church.nombre; select.append(option); }
        }
        for (const form of document.querySelectorAll('.writeForm')) form.hidden = !user.puede_registrar;
        for (const hint of document.querySelectorAll('.readOnly')) hint.hidden = user.puede_registrar;
        for (const section of document.querySelectorAll('.section')) section.hidden = section.id !== 'summary';
        $('loginPanel').hidden = true; $('appPanel').hidden = false; $('greeting').hidden = false; setActiveSection('summary');
        await loadSummary();
    });
});

$('logout').addEventListener('click', () => run(async () => { try { await api('logout', { method: 'POST' }); } finally { clearSession(); } }));
$('refreshSummary').addEventListener('click', () => run(() => loadSummary()));
const loaders = { summary: loadSummary, membership: loadMembership, attendance: loadAttendance, circulars: loadCirculars };
async function openSection(sectionId) {
    if (sectionId !== 'circulars') clearCircularDetail();
    for (const section of document.querySelectorAll('.section')) section.hidden = section.id !== sectionId;
    setActiveSection(sectionId);
    await loaders[sectionId]();
}
for (const button of document.querySelectorAll('[data-section]')) button.addEventListener('click', () => run(() => openSection(button.dataset.section)));
$('quickMembershipBtn')?.addEventListener('click', () => run(() => openSection('membership')));
$('quickCircularsBtn')?.addEventListener('click', () => run(() => openSection('circulars')));
$('attendanceForm').elements.total_asistencias.addEventListener('input', updateAttendanceMeetingMinimum);
resetMonthlyForms();
for (const [id, endpoint, load] of [['membershipForm', 'conteos', loadMembership], ['attendanceForm', 'asistencias', loadAttendance]]) {
    const form = $(id);
    form.addEventListener('submit', (event) => {
        event.preventDefault(); run(async () => {
            const data = Object.fromEntries(new FormData(form)); data.es_sintetico = data.es_sintetico === '1';
            const result = await api(endpoint, { method: 'POST', data });
            try {
                await load();
                status(result.message);
            } catch {
                const nextStep = token ? 'Vuelve a abrir la sección para consultarlo.' : 'Vuelve a iniciar sesión para consultarlo.';
                status(`${result.message} No se pudo actualizar el historial. ${nextStep}`, true);
            }
        });
    });
}
