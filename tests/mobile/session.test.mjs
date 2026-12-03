import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

async function client({ native = false, apiUrl, failMembershipRefresh = false, allowEvidence = true } = {}) {
    const elements = new Map();
    const make = (id = '') => ({
        id, value: '', textContent: '', hidden: false, disabled: false, isConnected: true, children: [], listeners: {}, attributes: {},
        addEventListener(name, action) { this.listeners[name] = action; },
        replaceChildren(...children) { this.children = children; if (this.isSelect) this.value = ''; },
        append(...children) { this.children.push(...children); if (this.isSelect && !this.value && children[0]) this.value = children[0].value; },
        setAttribute(name, value) { this.attributes[name] = value; },
    });
    const get = (id) => {
        if (!elements.has(id)) elements.set(id, make(id));
        return elements.get(id);
    };
    get('password').type = 'password';
    for (const [id, fields] of [
        ['membershipForm', ['anio', 'mes', 'total_activos', 'fecha_corte', 'es_sintetico', 'fuente_datos', 'iglesia_id']],
        ['attendanceForm', ['anio', 'mes', 'total_asistencias', 'numero_reuniones', 'es_sintetico', 'fuente_datos', 'iglesia_id']],
    ]) {
        const form = get(id); form.elements = {};
        for (const field of fields) form.elements[field] = make(field);
        form.elements.iglesia_id.isSelect = true;
        form.reset = () => {
            for (const field of fields) form.elements[field].value = field === 'es_sintetico' ? '1' : '';
        };
    }
    const sections = ['summary', 'membership', 'attendance', 'circulars'].map(get);
    const navigation = sections.map((section) => ({ ...make(), dataset: { section: section.id } }));
    const buttons = [...navigation, get('logout'), get('refreshSummary')];
    const forms = [get('membershipForm'), get('attendanceForm')];
    const document = {
        getElementById: get,
        createElement: () => make(),
        querySelectorAll(selector) {
            return {
                '.churchSelect': forms.map((form) => form.elements.iglesia_id),
                '.writeForm': forms,
                '.readOnly': [],
                '.section': sections,
                '[data-section]': navigation,
                'button:not(:disabled)': buttons.filter((button) => !button.disabled),
            }[selector] || [];
        },
    };
    const requests = [];
    const downloads = [];
    const revoked = [];
    const request = async (url, { method = 'GET', headers, cache, redirect } = {}) => {
        requests.push(url);
        if (failMembershipRefresh && url.endsWith('/conteos?page=1')) throw new Error('Conexión interrumpida');
        if (url.endsWith('/evidencia') && method === 'GET') {
            downloads.push({ url, headers, cache, redirect });
            return {
                ok: allowEvidence,
                blob: async () => new Blob(['imagen'], { type: 'image/png' }),
            };
        }
        const data = url.endsWith('/login')
            ? { token: 'new-session', user: { name: 'Pastor B', rol_display: 'Pastor local', puede_registrar: true } }
            : url.endsWith('/iglesias')
                ? { data: [{ id: 2, nombre: 'Iglesia B' }] }
                : url.endsWith('/conteos') && method === 'POST'
                    ? { message: 'Borrador guardado.' }
                    : { data: { periodo: null, miembros_registrados: null, iglesias_con_corte: 0, iglesias_del_ambito: 1, criterio: 'Sin dato' } };
        return { status: 200, json: async () => data, data };
    };
    const context = vm.createContext({
        document, Date, Map,
        URL: class BrowserURL extends URL {
            static revokeObjectURL(url) {
                revoked.push(url);
                super.revokeObjectURL(url);
            }
        },
        FormData: class TestFormData extends Map {
            constructor(form) {
                super(Object.entries(form.elements).map(([key, input]) => [key, input.value]));
            }
        },
        location: { origin: 'http://127.0.0.1:8000' },
        Capacitor: { isNativePlatform: () => native },
        CapacitorHttp: { request: ({ url, method }) => request(url, { method }) },
        fetch: request,
    });
    const original = await readFile(new URL('../../resources/mobile/main.js', import.meta.url), 'utf8');
    const source = original.replace(/^import .*;\r?\n/gm, '').replace('import.meta.env.VITE_PLATFORM_API_URL', apiUrl === undefined ? 'undefined' : JSON.stringify(apiUrl));
    vm.runInContext(source, context);
    return { get, requests, context, forms, downloads, revoked };
}

test('logout clears the previous pastor’s membership and attendance fields', async () => {
    const { get, context, forms } = await client();
    for (const form of forms) {
        for (const [field, element] of Object.entries(form.elements)) element.value = field === 'es_sintetico' ? '0' : 'previous-private-value';
    }
    get('password').value = 'previous-password';
    get('togglePassword').listeners.click();
    vm.runInContext('clearSession()', context);
    for (const form of forms) {
        assert.equal(form.elements.fuente_datos.value, '');
        assert.equal(form.elements.iglesia_id.value, '');
        assert.equal(form.elements.es_sintetico.value, '1');
        assert.equal(form.elements.anio.value, new Date().getFullYear());
    }
    assert.equal(get('membershipForm').elements.total_activos.value, '');
    assert.equal(get('membershipForm').elements.fecha_corte.value, '');
    assert.equal(get('attendanceForm').elements.total_asistencias.value, '');
    assert.equal(get('attendanceForm').elements.numero_reuniones.value, '');
    assert.equal(get('password').value, '');
    assert.equal(get('password').type, 'password');
    assert.equal(get('appPanel').hidden, true);
});

test('the login password toggle changes visibility without clearing the value', async () => {
    const { get, requests } = await client();
    const password = get('password');
    const toggle = get('togglePassword');
    password.value = 'test-only';
    assert.equal(password.type, 'password');

    toggle.listeners.click();
    assert.equal(password.type, 'text');
    assert.equal(password.value, 'test-only');
    assert.equal(toggle.attributes['aria-label'], 'Ocultar contraseña');

    toggle.listeners.click();
    assert.equal(password.type, 'password');
    assert.equal(password.value, 'test-only');
    assert.equal(toggle.attributes['aria-label'], 'Mostrar contraseña');
    assert.deepEqual(requests, []);
});

test('a new login starts with empty forms and only its newly authorized church', async () => {
    const { get, forms } = await client();
    for (const form of forms) form.elements.fuente_datos.value = 'Previous church source';
    get('membershipForm').elements.total_activos.value = '999';
    get('attendanceForm').elements.total_asistencias.value = '888';
    get('server').value = 'http://127.0.0.1:8000';
    get('email').value = 'pastor-b@example.test'; get('password').value = 'test-only';
    get('togglePassword').listeners.click();
    get('loginForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);
    assert.equal(get('appPanel').hidden, false);
    assert.equal(get('password').type, 'password');
    assert.equal(get('membershipForm').elements.total_activos.value, '');
    assert.equal(get('attendanceForm').elements.total_asistencias.value, '');
    for (const form of forms) {
        assert.equal(form.elements.fuente_datos.value, '');
        assert.equal(form.elements.iglesia_id.value, 2);
        assert.equal(form.elements.iglesia_id.children.length, 1);
    }
});

test('a saved membership draft remains confirmed when refreshing the list fails', async () => {
    const { get, requests } = await client({ failMembershipRefresh: true });
    get('loginForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);

    get('membershipForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);

    assert.equal(requests.filter((url) => url.endsWith('/conteos')).length, 1);
    assert.equal(requests.filter((url) => url.endsWith('/conteos?page=1')).length, 1);
    assert.equal(get('status').className, 'error');
    assert.match(get('status').textContent, /Borrador guardado\. No se pudo actualizar el historial/);
});

test('zero meetings are allowed only when there is no attendance', async () => {
    const { get, context } = await client();
    const { total_asistencias, numero_reuniones } = get('attendanceForm').elements;
    assert.equal(numero_reuniones.min, '0');

    total_asistencias.value = '8';
    total_asistencias.listeners.input();
    assert.equal(numero_reuniones.min, '1');

    total_asistencias.value = '0';
    total_asistencias.listeners.input();
    assert.equal(numero_reuniones.min, '0');

    total_asistencias.value = '10';
    total_asistencias.listeners.input();
    vm.runInContext('clearSession()', context);
    assert.equal(numero_reuniones.min, '0');
});

test('mobile circular images use the authenticated API and are released when the session closes', async () => {
    const { get, context, downloads, revoked } = await client();
    get('loginForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);

    await vm.runInContext(`renderCircularDetail({
        titulo: 'Circular de prueba',
        tiene_imagen: true,
        imagen_url: '/api/v1/circulares/7/evidencia',
    }, 7)`, context);

    assert.equal(downloads.length, 1);
    assert.equal(downloads[0].url, 'http://127.0.0.1:8000/api/v1/circulares/7/evidencia');
    assert.equal(downloads[0].cache, 'no-store');
    assert.equal(downloads[0].redirect, 'error');
    assert.equal(downloads[0].headers.Authorization, 'Bearer new-session');
    const image = get('circularDetail').children[4].children[1].children[0];
    assert.match(image.src, /^blob:/);

    vm.runInContext('clearSession()', context);
    assert.deepEqual(revoked, [image.src]);
    assert.deepEqual(get('circularDetail').children, []);
});

test('when an image cannot load, the authorized circular text remains visible', async () => {
    const { get, context, revoked } = await client({ allowEvidence: false });
    get('loginForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);

    await vm.runInContext(`renderCircularDetail({
        titulo: 'Circular de prueba',
        contenido: 'Texto autorizado.',
        tiene_imagen: true,
        imagen_url: '/api/v1/circulares/7/evidencia',
    }, 7)`, context);

    assert.equal(get('circularDetail').hidden, false);
    assert.equal(get('circularDetail').children[3].textContent, 'Texto autorizado.');
    assert.match(get('circularDetail').children[4].children[1].textContent, /No fue posible cargar/);
    assert.deepEqual(revoked, []);
});

test('the native client refuses cleartext HTTP before sending credentials', async () => {
    const { get, requests } = await client({ native: true });
    get('server').value = 'http://192.0.2.10:8000';
    get('loginForm').listeners.submit({ preventDefault() {} });
    await new Promise(setImmediate);
    assert.deepEqual(requests, []);
    assert.match(get('status').textContent, /HTTPS/);
});

test('the native client prefills its configured HTTPS server without replacing the bundled UI', async () => {
    const { get } = await client({ native: true, apiUrl: 'https://kollasuyo.example.test:8443/api/v1' });
    assert.equal(get('server').value, 'https://kollasuyo.example.test:8443');
});

test('web preview keeps its current origin when the native build defines a local HTTPS server', async () => {
    const { get } = await client({ apiUrl: 'https://kollasuyo.example.test:8443' });
    assert.equal(get('server').value, 'http://127.0.0.1:8000');
});
