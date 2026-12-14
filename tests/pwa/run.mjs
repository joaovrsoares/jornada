import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const raiz = path.resolve(__dirname, '../..');
const scriptFila = fs.readFileSync(path.join(raiz, 'public/assets/js/fila-ponto.js'), 'utf8');

let total = 0;
let falhas = 0;

function verificar(condicao, mensagem) {
    total++;
    if (condicao) {
        console.log(`ok - ${mensagem}`);
    } else {
        falhas++;
        console.log(`FALHA - ${mensagem}`);
    }
}

function extrairTextoRecursivo(no) {
    if (!no) return '';
    if (typeof no === 'string') return no;
    const proprio = no.textContent || '';
    const filhos = Array.isArray(no.children) ? no.children.map(extrairTextoRecursivo).join(' ') : '';
    return `${proprio} ${filhos}`.trim();
}

function buscarPorTag(no, tag) {
    const encontrados = [];
    if (!no || typeof no === 'string') return encontrados;
    if (no.tag === tag) encontrados.push(no);
    if (Array.isArray(no.children)) {
        for (const c of no.children) {
            encontrados.push(...buscarPorTag(c, tag));
        }
    }
    return encontrados;
}

async function executarFila({
    usuarioId = 1,
    itensIniciais = [],
    conflitosIniciais = [],
    estadoBancoInicial = {},
    simularConflito = null,
}) {
    const store = new Map();
    const localStorageMock = {
        getItem: (k) => (store.has(k) ? store.get(k) : null),
        setItem: (k, v) => store.set(k, String(v)),
        removeItem: (k) => store.delete(k),
    };
    store.set('jornada.filaPonto', JSON.stringify(itensIniciais));
    if (conflitosIniciais.length > 0) {
        store.set('jornada.filaPontoConflitos', JSON.stringify(conflitosIniciais));
    }

    const ordemEnviada = [];
    const estadoBanco = JSON.parse(JSON.stringify(estadoBancoInicial));
    const elementosBody = [];

    async function fetchMock(_url, opts) {
        const params = new URLSearchParams(opts.body);
        const data = params.get('data');
        const campo = params.get('campo');
        const hora = params.get('hora');
        ordemEnviada.push(`${data} ${campo}=${hora}`);

        if (typeof simularConflito === 'function') {
            const custom = simularConflito({ data, campo, hora, estadoBanco });
            if (custom) {
                return {
                    status: custom.status,
                    redirected: false,
                    headers: { get: () => 'application/json; charset=UTF-8' },
                    json: async () => custom.corpo,
                };
            }
        }

        const reg = estadoBanco[data] || { entrada: null, saida_intervalo: null, retorno_intervalo: null, saida: null };
        if (reg[campo] === hora) {
            return {
                status: 200,
                redirected: false,
                headers: { get: () => 'application/json; charset=UTF-8' },
                json: async () => ({ ok: true, status: 'ja_aplicado', data, campo, hora }),
            };
        }

        const cand = { ...reg, [campo]: hora };
        let erro = null;
        if ((cand.saida_intervalo || cand.retorno_intervalo || cand.saida) && !cand.entrada) {
            erro = 'Registre o horário de Entrada antes de lançar as demais batidas do dia.';
        } else if (cand.retorno_intervalo && !cand.saida_intervalo) {
            erro = 'Registre a Saída para intervalo antes de lançar o Retorno do intervalo.';
        } else if (cand.saida && cand.saida_intervalo && !cand.retorno_intervalo) {
            erro = 'Registre o Retorno do intervalo antes de lançar a Saída final.';
        }

        if (!erro) estadoBanco[data] = cand;
        return {
            status: erro ? 422 : 200,
            redirected: false,
            headers: { get: () => 'application/json; charset=UTF-8' },
            json: async () => (erro ? { ok: false, erro } : { ok: true, status: 'aplicado', data, campo, hora }),
        };
    }

    function makeEl(tag) {
        const listeners = {};
        const el = {
            tag,
            id: '',
            className: '',
            textContent: '',
            href: '',
            children: [],
            dataset: {},
            setAttribute() {},
            remove() {
                const idx = elementosBody.indexOf(el);
                if (idx >= 0) elementosBody.splice(idx, 1);
            },
            addEventListener(ev, fn) {
                listeners[ev] = listeners[ev] || [];
                listeners[ev].push(fn);
            },
            click() {
                (listeners.click || []).forEach((fn) => fn());
            },
            append(...args) {
                this.children.push(...args);
            },
            appendChild(c) {
                this.children.push(c);
            },
        };
        return el;
    }

    const ctx = {
        Date,
        Number,
        String,
        Array,
        JSON,
        URLSearchParams,
        FormData: class {},
        console,
        localStorage: localStorageMock,
        navigator: { onLine: true },
        location: { pathname: '/registrar', reload() {} },
        crypto: { randomUUID: () => 'uuid-teste' },
        fetch: fetchMock,
        window: {
            addEventListener() {},
            setTimeout() {},
            crypto: { randomUUID: () => 'uuid-teste' },
            location: { reload() {} },
        },
        document: {
            body: {
                dataset: { usuarioId: String(usuarioId), usuarioNome: `Usuario${usuarioId}`, formatoMarcacao: 'com_intervalo' },
                appendChild(c) {
                    elementosBody.push(c);
                },
            },
            getElementById: (id) => elementosBody.find((e) => e.id === id) || null,
            createElement: makeEl,
            querySelector: (sel) => (sel === 'input[name="_csrf"]' ? { value: 'csrf-ok' } : null),
            querySelectorAll: () => [],
        },
    };
    ctx.window.document = ctx.document;

    vm.runInNewContext(scriptFila, ctx);
    await new Promise((r) => setTimeout(r, 30));

    return {
        ordemEnviada,
        estadoBanco,
        filaRestante: JSON.parse(store.get('jornada.filaPonto') || '[]'),
        conflitos: JSON.parse(store.get('jornada.filaPontoConflitos') || '[]'),
        elementosBody,
        bannerConflito: elementosBody.find((e) => e.id === 'fila-ponto-conflitos') || null,
    };
}

// T1.1: 4 batidas noturnas offline na mesma data (22:00 -> 02:00 -> 03:00 -> 06:00)
const t11 = await executarFila({
    usuarioId: 1,
    itensIniciais: [
        { id: '1', usuarioId: 1, data: '2026-12-13', campo: 'entrada', hora: '22:00', criadoEm: '2026-12-13T22:00:00-03:00', origem: 'registrar' },
        { id: '2', usuarioId: 1, data: '2026-12-13', campo: 'saida_intervalo', hora: '02:00', criadoEm: '2026-12-14T02:00:00-03:00', origem: 'registrar' },
        { id: '3', usuarioId: 1, data: '2026-12-13', campo: 'retorno_intervalo', hora: '03:00', criadoEm: '2026-12-14T03:00:00-03:00', origem: 'registrar' },
        { id: '4', usuarioId: 1, data: '2026-12-13', campo: 'saida', hora: '06:00', criadoEm: '2026-12-14T06:00:00-03:00', origem: 'registrar' },
    ],
});
verificar(
    JSON.stringify(t11.ordemEnviada) === JSON.stringify([
        '2026-12-13 entrada=22:00',
        '2026-12-13 saida_intervalo=02:00',
        '2026-12-13 retorno_intervalo=03:00',
        '2026-12-13 saida=06:00',
    ]),
    'T1.1: envia batidas noturnas na ordem cronológica real (entrada -> intervalo -> saída)'
);
verificar(t11.conflitos.length === 0 && t11.filaRestante.length === 0, 'T1.1: aplica as 4 batidas noturnas sem conflitos e limpa a fila');
verificar(
    t11.estadoBanco['2026-12-13']?.entrada === '22:00' && t11.estadoBanco['2026-12-13']?.saida === '06:00',
    'T1.1: servidor recebe entrada 22:00 e saída 06:00 no plantão 2026-12-13'
);

// T1.1b: fallback sem criadoEm válido ainda respeita ordem das etapas (entrada antes de saída)
const t11b = await executarFila({
    usuarioId: 1,
    itensIniciais: [
        { id: 'b2', usuarioId: 1, data: '2026-12-13', campo: 'saida', hora: '07:00', origem: 'registrar' },
        { id: 'b1', usuarioId: 1, data: '2026-12-13', campo: 'entrada', hora: '19:00', origem: 'registrar' },
    ],
});
verificar(
    t11b.ordemEnviada[0] === '2026-12-13 entrada=19:00' && t11b.ordemEnviada[1] === '2026-12-13 saida=07:00' && t11b.conflitos.length === 0,
    'T1.1b: desempate por ordem de etapa garante entrada antes de saída sem criadoEm'
);

// T1.3a: conflito de outra conta (usuarioId=2) não aparece para usuarioId=1
const t13a = await executarFila({
    usuarioId: 1,
    conflitosIniciais: [
        { id: 'c-u2', usuarioId: 2, data: '2026-12-10', campo: 'saida', hora: '18:00', erro: 'Saída já registrada às 17:50.' },
    ],
});
verificar(t13a.bannerConflito === null, 'T1.3: conflito de outro usuário não é exibido para o usuário logado');
verificar(t13a.conflitos.length === 1 && t13a.conflitos[0].usuarioId === 2, 'T1.3: conflito do outro usuário permanece preservado no localStorage');

// T1.3b: conflito do usuário logado exibe campo, hora, data DD/MM e motivo; descartar preserva outros usuários
const t13b = await executarFila({
    usuarioId: 1,
    conflitosIniciais: [
        { id: 'c-u2', usuarioId: 2, data: '2026-12-10', campo: 'saida', hora: '18:00', erro: 'Outro usuário' },
    ],
    itensIniciais: [
        { id: 'c-u1', usuarioId: 1, data: '2026-12-14', campo: 'saida', hora: '07:00', criadoEm: '2026-12-14T10:00:00Z', origem: 'offline-page' },
    ],
    simularConflito: () => ({
        status: 409,
        corpo: { ok: false, conflito: true, erro: 'Saída já registrada às 06:55.' },
    }),
});
const textoBanner = extrairTextoRecursivo(t13b.bannerConflito);
verificar(t13b.bannerConflito !== null, 'T1.3: exibe banner de conflito para o usuário logado');
verificar(
    textoBanner.includes('Saída') && textoBanner.includes('07:00') && textoBanner.includes('14/12') && textoBanner.includes('06:55'),
    'T1.3: banner de conflito exibe rótulo do campo, horário, data DD/MM e motivo do erro'
);
const botoesBanner = buscarPorTag(t13b.bannerConflito, 'button');
botoesBanner[0]?.click();
// Recarrega via novo contexto? Não precisa: o handler altera o store interno; vamos verificar re-checando via t13b?
// Para validar o store após clique, fazemos asserção direta em um helper dedicado abaixo:
const storeIsolado = new Map();
storeIsolado.set('jornada.filaPontoConflitos', JSON.stringify([
    { id: 'c-u2', usuarioId: 2, data: '2026-12-10', campo: 'saida', hora: '18:00', erro: 'Outro usuário' },
    { id: 'c-u1', usuarioId: 1, data: '2026-12-14', campo: 'saida', hora: '07:00', erro: 'Saída já registrada às 06:55.' },
]));
const elsIso = [];
const makeElIso = (tag) => {
    const l = {};
    const el = {
        tag, id: '', className: '', textContent: '', children: [],
        setAttribute() {}, remove() {},
        addEventListener(e, fn) { (l[e] = l[e] || []).push(fn); },
        click() { (l.click || []).forEach((fn) => fn()); },
        append(...a) { this.children.push(...a); },
        appendChild(c) { this.children.push(c); },
    };
    return el;
};
vm.runInNewContext(scriptFila, {
    Date, Number, String, Array, JSON, URLSearchParams, FormData: class {}, console,
    localStorage: {
        getItem: (k) => (storeIsolado.has(k) ? storeIsolado.get(k) : null),
        setItem: (k, v) => storeIsolado.set(k, String(v)),
        removeItem: (k) => storeIsolado.delete(k),
    },
    navigator: { onLine: false },
    location: { pathname: '/' },
    window: { addEventListener() {}, setTimeout() {} },
    document: {
        body: { dataset: { usuarioId: '1', usuarioNome: 'U1', formatoMarcacao: 'com_intervalo' }, appendChild(c) { elsIso.push(c); } },
        getElementById: () => null,
        createElement: makeElIso,
        querySelector: () => null,
        querySelectorAll: () => [],
    },
});
const btnDescartar = buscarPorTag(elsIso.find((e) => e.id === 'fila-ponto-conflitos'), 'button')[0];
btnDescartar?.click();
const aposDescarte = JSON.parse(storeIsolado.get('jornada.filaPontoConflitos') || '[]');
verificar(
    aposDescarte.length === 1 && aposDescarte[0].usuarioId === 2,
    'T1.3: descartar conflitos do usuário 1 preserva os conflitos do usuário 2'
);

// Regressão diurna + idempotência ja_aplicado
const tDiurno = await executarFila({
    usuarioId: 1,
    estadoBancoInicial: {
        '2026-12-11': { entrada: '08:00', saida_intervalo: null, retorno_intervalo: null, saida: null },
    },
    itensIniciais: [
        { id: 'd1', usuarioId: 1, data: '2026-12-11', campo: 'entrada', hora: '08:00', criadoEm: '2026-12-11T11:00:00Z', origem: 'registrar' },
        { id: 'd2', usuarioId: 1, data: '2026-12-11', campo: 'saida_intervalo', hora: '12:00', criadoEm: '2026-12-11T15:00:00Z', origem: 'registrar' },
        { id: 'd3', usuarioId: 1, data: '2026-12-11', campo: 'retorno_intervalo', hora: '13:00', criadoEm: '2026-12-11T16:00:00Z', origem: 'registrar' },
        { id: 'd4', usuarioId: 1, data: '2026-12-11', campo: 'saida', hora: '17:00', criadoEm: '2026-12-11T20:00:00Z', origem: 'registrar' },
    ],
});
verificar(
    tDiurno.conflitos.length === 0 && tDiurno.filaRestante.length === 0 && tDiurno.estadoBanco['2026-12-11']?.saida === '17:00',
    'Regressão diurna: sincroniza 4 batidas diurnas e aceita idempotência ja_aplicado'
);

console.log(`\n${total} verificações, ${falhas} falha(s).`);
process.exit(falhas > 0 ? 1 : 0);
