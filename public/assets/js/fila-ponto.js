'use strict';

/*
 * Fila de pontos registrados sem conexão.
 *
 * O offline.html grava os pontos no localStorage quando a navegação falha; se
 * a conexão cair com o Registrar aberto, o submit é interceptado e o ponto
 * entra na mesma fila. Quando o app volta a carregar online, esta fila é
 * enviada em ordem para /registrar/offline (endpoint idempotente).
 */
(() => {
    const CHAVE_FILA = 'jornada.filaPonto';
    const CHAVE_CONFLITOS = 'jornada.filaPontoConflitos';
    const CHAVE_USUARIO = 'jornada.usuario';
    const CAMPOS = ['entrada', 'saida_intervalo', 'retorno_intervalo', 'saida'];
    const ROTULOS = {
        entrada: 'Entrada',
        saida_intervalo: 'Saída p/ intervalo',
        retorno_intervalo: 'Retorno do intervalo',
        saida: 'Saída',
    };

    const fmtDataCurta = (iso) => {
        const texto = String(iso || '');
        if (!/^\d{4}-\d{2}-\d{2}$/.test(texto)) {
            return texto;
        }
        return `${texto.slice(8, 10)}/${texto.slice(5, 7)}`;
    };

    const tsItem = (item) => {
        const ts = Date.parse(String(item?.criadoEm || ''));
        return Number.isFinite(ts) ? ts : 0;
    };

    const ler = (chave, padrao) => {
        try {
            const valor = localStorage.getItem(chave);
            return valor ? (JSON.parse(valor) ?? padrao) : padrao;
        } catch {
            return padrao;
        }
    };

    const gravar = (chave, valor) => {
        try {
            localStorage.setItem(chave, JSON.stringify(valor));
            return true;
        } catch {
            return false;
        }
    };

    const fila = () => {
        const itens = ler(CHAVE_FILA, []);
        return Array.isArray(itens) ? itens : [];
    };

    const usuarioAtual = {
        id: Number(document.body?.dataset?.usuarioId || 0),
        nome: document.body?.dataset?.usuarioNome || '',
        formatoMarcacao: document.body?.dataset?.formatoMarcacao || 'com_intervalo',
    };

    if (usuarioAtual.id > 0) {
        const anterior = ler(CHAVE_USUARIO, {});
        const selectCampo = document.querySelector('form[action="/registrar"] select[name="campo"]');
        gravar(CHAVE_USUARIO, {
            id: usuarioAtual.id,
            nome: usuarioAtual.nome,
            formatoMarcacao: usuarioAtual.formatoMarcacao,
            proxima: selectCampo?.value || anterior?.proxima || null,
            atualizadoEm: new Date().toISOString(),
        });
    }

    const novoId = () => (typeof window.crypto?.randomUUID === 'function'
        ? window.crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(16).slice(2)}`);

    const horaAgora = () => new Date().toLocaleTimeString('pt-BR', {
        timeZone: 'America/Sao_Paulo',
        hour12: false,
        hourCycle: 'h23',
        hour: '2-digit',
        minute: '2-digit',
    });

    const dataAgora = () => new Date().toLocaleDateString('sv-SE', {
        timeZone: 'America/Sao_Paulo',
    });

    const mostrarAviso = (mensagem, tipo = 'sucesso', link = null) => {
        document.getElementById('fila-ponto-aviso')?.remove();

        const caixa = document.createElement('div');
        caixa.id = 'fila-ponto-aviso';
        caixa.setAttribute('role', tipo === 'erro' ? 'alert' : 'status');
        caixa.className = tipo === 'erro'
            ? 'fixed inset-x-4 bottom-20 z-50 rounded-xl border border-danger-line bg-danger-soft px-4 py-3 text-sm font-medium text-danger-ink shadow-lg md:bottom-6 md:left-auto md:right-6 md:max-w-sm'
            : 'fixed inset-x-4 bottom-20 z-50 rounded-xl border border-success-line bg-success-soft px-4 py-3 text-sm font-medium text-success-ink shadow-lg md:bottom-6 md:left-auto md:right-6 md:max-w-sm';
        caixa.textContent = mensagem;

        if (link) {
            const ancora = document.createElement('a');
            ancora.href = link.href;
            ancora.textContent = link.texto;
            ancora.className = 'ml-1 font-semibold underline';
            caixa.append(' ', ancora);
        }

        document.body.appendChild(caixa);
        window.setTimeout(() => caixa.remove(), 7000);
    };

    const enfileirar = ({ data, campo, hora, origem }) => {
        if (usuarioAtual.id <= 0) {
            return { ok: false, erro: 'Abra o Jornada com internet ao menos uma vez para ativar o registro offline.' };
        }

        if (!CAMPOS.includes(campo)) {
            return { ok: false, erro: 'Selecione uma batida válida para guardar offline.' };
        }

        const itens = fila();
        itens.push({
            id: novoId(),
            usuarioId: usuarioAtual.id,
            data,
            campo,
            hora,
            criadoEm: new Date().toISOString(),
            origem,
        });

        if (!gravar(CHAVE_FILA, itens)) {
            return { ok: false, erro: 'Não foi possível guardar o ponto neste navegador.' };
        }

        return { ok: true };
    };

    const removerDaFila = (id) => {
        gravar(CHAVE_FILA, fila().filter((item) => item.id !== id));
    };

    const moverParaConflitos = (item, erro) => {
        const conflitos = ler(CHAVE_CONFLITOS, []);
        const lista = Array.isArray(conflitos) ? conflitos : [];
        lista.push({ ...item, erro, registradoEm: new Date().toISOString() });
        gravar(CHAVE_CONFLITOS, lista);
    };

    const mostrarConflitosPendentes = () => {
        document.getElementById('fila-ponto-conflitos')?.remove();

        if (usuarioAtual.id <= 0) {
            return;
        }

        const todos = ler(CHAVE_CONFLITOS, []);
        const conflitos = Array.isArray(todos)
            ? todos.filter((item) => Number(item?.usuarioId) === usuarioAtual.id)
            : [];
        if (conflitos.length === 0) {
            return;
        }

        const ultimo = conflitos[conflitos.length - 1];
        const caixa = document.createElement('div');
        caixa.id = 'fila-ponto-conflitos';
        caixa.setAttribute('role', 'alert');
        caixa.className = 'fixed inset-x-4 top-20 z-50 space-y-2 rounded-xl border border-danger-line bg-danger-soft px-4 py-3 text-sm font-medium text-danger-ink shadow-lg md:left-auto md:right-6 md:max-w-sm';

        const titulo = document.createElement('p');
        titulo.textContent = `${conflitos.length} ponto(s) offline não puderam ser aplicados.`;

        const lista = document.createElement('ul');
        lista.className = 'space-y-1 text-xs leading-snug';
        conflitos.slice(-4).forEach((item) => {
            const li = document.createElement('li');
            const rotulo = ROTULOS[item.campo] || String(item.campo || 'Batida');
            const hora = String(item.hora || '--:--');
            const dataCurta = fmtDataCurta(item.data);
            const motivo = item.erro ? ` — ${item.erro}` : '';
            li.textContent = `• ${rotulo} às ${hora} (${dataCurta})${motivo}`;
            lista.appendChild(li);
        });

        const acoes = document.createElement('div');
        acoes.className = 'flex items-center gap-3 text-xs';

        const revisar = document.createElement('a');
        revisar.href = '/jornada/editar?data=' + encodeURIComponent(String(ultimo.data || ''));
        revisar.textContent = 'Revisar dia';
        revisar.className = 'font-semibold underline';

        const descartar = document.createElement('button');
        descartar.type = 'button';
        descartar.textContent = 'Descartar';
        descartar.className = 'cursor-pointer font-semibold underline';
        descartar.addEventListener('click', () => {
            const atuais = ler(CHAVE_CONFLITOS, []);
            const restantes = Array.isArray(atuais)
                ? atuais.filter((item) => Number(item?.usuarioId) !== usuarioAtual.id)
                : [];
            gravar(CHAVE_CONFLITOS, restantes);
            caixa.remove();
        });

        acoes.append(revisar, descartar);
        caixa.append(titulo, lista, acoes);
        document.body.appendChild(caixa);
    };

    let sincronizando = false;

    const sincronizar = async () => {
        if (sincronizando || !navigator.onLine) {
            return;
        }

        const token = document.querySelector('input[name="_csrf"]')?.value || '';
        if (!token || usuarioAtual.id <= 0) {
            return;
        }

        const itens = fila();
        const meus = itens
            .filter((item) => Number(item.usuarioId) === usuarioAtual.id)
            .sort((a, b) => {
                const diffTs = tsItem(a) - tsItem(b);
                if (diffTs !== 0) {
                    return diffTs;
                }
                const diffData = String(a.data || '').localeCompare(String(b.data || ''));
                if (diffData !== 0) {
                    return diffData;
                }
                return CAMPOS.indexOf(a.campo) - CAMPOS.indexOf(b.campo);
            });

        if (meus.length === 0) {
            return;
        }

        const outros = itens.filter((item) => Number(item.usuarioId) !== usuarioAtual.id);
        if (outros.length > 0) {
            console.warn('[Jornada] Há pontos offline de outra conta neste dispositivo; eles ficam na fila.');
        }

        sincronizando = true;
        let aplicados = 0;
        let conflitos = 0;
        let precisaLogin = false;

        for (const item of meus) {
            if (!navigator.onLine) {
                break;
            }

            try {
                const resposta = await fetch('/registrar/offline', {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new URLSearchParams({
                        _csrf: token,
                        data: item.data,
                        campo: item.campo,
                        hora: item.hora,
                    }),
                });

                const tipo = resposta.headers.get('content-type') || '';
                if (resposta.redirected) {
                    precisaLogin = true;
                    break;
                }

                if (!tipo.includes('application/json')) {
                    if ([401, 403, 419].includes(resposta.status)) {
                        precisaLogin = true;
                    }
                    break;
                }

                const dados = await resposta.json();

                if (dados.ok) {
                    removerDaFila(item.id);
                    aplicados++;
                    continue;
                }

                // Validação/conflito não melhora repetindo: guarda para revisão.
                moverParaConflitos(item, dados.erro || 'Não foi possível aplicar o ponto.');
                removerDaFila(item.id);
                conflitos++;
            } catch {
                // Sem conexão de verdade: mantém a fila para a próxima tentativa.
                break;
            }
        }

        sincronizando = false;

        if (aplicados > 0) {
            mostrarAviso(`${aplicados} ponto(s) offline sincronizado(s).`);

            if (conflitos === 0
                && (location.pathname === '/'
                    || location.pathname === '/registrar'
                    || location.pathname.startsWith('/jornada'))
            ) {
                window.setTimeout(() => window.location.reload(), 1500);
            }
        }

        if (conflitos > 0) {
            mostrarConflitosPendentes();
        }

        if (precisaLogin) {
            mostrarAviso('Sua sessão expirou. Entre novamente para sincronizar os pontos offline.', 'erro');
        }
    };

    document.querySelectorAll('form[action="/registrar"]').forEach((form) => {
        form.addEventListener('submit', (evento) => {
            if (navigator.onLine) {
                return;
            }

            evento.preventDefault();

            const dados = new FormData(form);
            const data = String(dados.get('data') || '') || dataAgora();
            const campo = String(dados.get('campo') || '');
            const hora = String(dados.get('hora') || '') || horaAgora();
            const resultado = enfileirar({ data, campo, hora, origem: 'registrar' });

            if (!resultado.ok) {
                mostrarAviso(resultado.erro, 'erro');
                return;
            }

            const temFoto = (form.querySelector('input[type="file"]')?.files?.length || 0) > 0;
            mostrarAviso(
                'Sem conexão: ponto guardado no dispositivo e será sincronizado.'
                    + (temFoto ? ' A foto não foi anexada; adicione depois em Meu mês.' : '')
            );
        });
    });

    // Ao sair, não deixa o nome da conta em cache para a tela offline.
    document.querySelectorAll('form[action="/logout"]').forEach((form) => {
        form.addEventListener('submit', () => {
            try {
                localStorage.removeItem(CHAVE_USUARIO);
            } catch {
                // Sem localStorage: nada a limpar.
            }
        });
    });

    window.addEventListener('online', sincronizar);
    mostrarConflitosPendentes();
    sincronizar();
})();
