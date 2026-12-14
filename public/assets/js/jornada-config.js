'use strict';

/*
 * Interatividade progressiva e simulação em tempo real das configurações de jornada.
 * Compatível com CSP estrita (sem handlers inline).
 */
(() => {
    const form = document.querySelector('form[data-jornada-form]');
    if (!form) {
        return;
    }

    const DIAS_CURTOS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    const PADROES_DIAS = {
        '5x2': [1, 2, 3, 4, 5],
        '4x3': [1, 2, 3, 4],
        '6x1': [1, 2, 3, 4, 5, 6],
    };
    const QUANTIDADE_DIAS = { '5x2': 5, '4x3': 4, '6x1': 6 };

    const hoje = form.dataset.hoje || new Date().toISOString().slice(0, 10);
    const editandoId = Number(form.dataset.editandoId || 0);
    let vigenciasAtivas = [];
    try {
        vigenciasAtivas = JSON.parse(form.dataset.vigencias || '[]');
    } catch {
        vigenciasAtivas = [];
    }

    const inputInicio = form.querySelector('#vigencia_inicio');
    const inputFim = form.querySelector('#vigencia_fim');
    const blocoMotivo = form.querySelector('[data-bloco-motivo]');
    const painel6x1 = form.querySelector('[data-painel-6x1]');
    const bloco6x1Alt = form.querySelector('[data-6x1-alternada]');
    const selectSemanasCiclo = form.querySelector('#semanas_ciclo');
    const painelDiasSemana = form.querySelector('[data-painel-dias-semana]');
    const resumoDiasSemana = form.querySelector('[data-resumo-dias-semana]');
    const painelAncora = form.querySelector('[data-painel-ancora]');
    const rotuloAncora = form.querySelector('[data-rotulo-ancora]');
    const inputAncora = form.querySelector('#data_referencia_ciclo');
    const painelPersonalizada = form.querySelector('[data-painel-personalizada]');
    const listaCiclo = form.querySelector('[data-lista-ciclo]');
    const painelIntervalo = form.querySelector('[data-painel-intervalo]');
    const inputIntervalo = form.querySelector('#intervalo_previsto');
    const inputCargaDiaria = form.querySelector('#carga_diaria_padrao');
    const inputEntrada = form.querySelector('#entrada_prevista');
    const inputSaida = form.querySelector('#saida_prevista');
    const chkMeiaNoite = form.querySelector('#atravessa_meia_noite');
    const inputCargaSemanal = form.querySelector('#carga_semanal_prevista');
    const chkSemanalManual = form.querySelector('#carga_semanal_manual');
    const wrapToggleDist = form.querySelector('[data-toggle-distribuicao-wrap]');
    const chkDistPorDia = form.querySelector('#modo_distribuicao_por_dia');
    const painelDist = form.querySelector('[data-painel-distribuicao]');
    const painelSimCliente = form.querySelector('[data-simulacao-cliente]');

    const paraMinutos = (texto) => {
        if (!texto || typeof texto !== 'string') {
            return null;
        }
        const limpo = texto.trim();
        const m = /^(\d{1,3}):([0-5]\d)$/.exec(limpo);
        if (!m) {
            return null;
        }
        return (Number(m[1]) * 60) + Number(m[2]);
    };

    const fmtHHMM = (min) => {
        const abs = Math.max(0, Math.round(min));
        const h = Math.floor(abs / 60);
        const m = abs % 60;
        return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    };

    const fmtHorasMin = (min) => {
        const abs = Math.max(0, Math.round(min));
        return `${String(Math.floor(abs / 60)).padStart(2, '0')}h ${String(abs % 60).padStart(2, '0')}min`;
    };

    const fmtDataBr = (iso) => {
        if (!iso || iso.length < 10) {
            return 'em aberto';
        }
        const [a, m, d] = iso.split('-');
        return `${d}/${m}/${a}`;
    };

    const obterEscala = () => form.querySelector('input[name="tipo_escala"]:checked')?.value || '5x2';
    const obterModo6x1 = () => form.querySelector('input[name="modo_6x1"]:checked')?.value || 'fixa';
    const obterFormato = () => form.querySelector('input[name="formato_marcacao"]:checked')?.value || 'com_intervalo';

    const obterDiasSelecionados = () => Array.from(form.querySelectorAll('input[name="dias_trabalho[]"]:checked'))
        .map((el) => Number(el.value))
        .sort((a, b) => a - b);

    const atualizarVisibilidade = (escalaMudou = false) => {
        const escala = obterEscala();
        const modo6x1 = obterModo6x1();
        const formato = obterFormato();
        const semanal = ['5x2', '4x3', '6x1'].includes(escala);
        const eh6x1Alt = escala === '6x1' && modo6x1 === 'alternada';

        if (escalaMudou && PADROES_DIAS[escala]) {
            const padrao = PADROES_DIAS[escala];
            form.querySelectorAll('input[name="dias_trabalho[]"]').forEach((chk) => {
                chk.checked = padrao.includes(Number(chk.value));
            });
        }

        if (escalaMudou && escala === '12x36' && inputCargaDiaria && (paraMinutos(inputCargaDiaria.value) || 0) <= 480) {
            inputCargaDiaria.value = '12:00';
        }

        painel6x1?.classList.toggle('hidden', escala !== '6x1');
        bloco6x1Alt?.classList.toggle('hidden', !eh6x1Alt);
        painelDiasSemana?.classList.toggle('hidden', !(semanal && !eh6x1Alt));
        painelAncora?.classList.toggle('hidden', !(escala === '12x36' || escala === 'personalizada' || eh6x1Alt));
        painelPersonalizada?.classList.toggle('hidden', escala !== 'personalizada');
        painelIntervalo?.classList.toggle('hidden', formato !== 'com_intervalo');
        wrapToggleDist?.classList.toggle('hidden', !semanal);
        painelDist?.classList.toggle('hidden', !(semanal && chkDistPorDia?.checked));

        if (rotuloAncora) {
            rotuloAncora.textContent = escala === '12x36'
                ? 'Data de um plantão trabalhado (âncora do ciclo 12x36)'
                : 'Data de início do ciclo (âncora)';
        }

        const nSemanas = Number(selectSemanasCiclo?.value || 2);
        form.querySelectorAll('[data-folga-semana-box]').forEach((box) => {
            box.classList.toggle('hidden', Number(box.dataset.folgaSemanaBox) >= nSemanas);
        });

        if (inputCargaSemanal && chkSemanalManual) {
            inputCargaSemanal.readOnly = !chkSemanalManual.checked;
        }

        // Motivo obrigatório se edição de vigência já iniciada ou criação retroativa
        const inicioVal = inputInicio?.value || '';
        const editandoExistente = vigenciasAtivas.find((v) => Number(v.id) === editandoId);
        const exigeMotivo = (editandoExistente && editandoExistente.inicio <= hoje)
            || (inicioVal !== '' && inicioVal < hoje);
        blocoMotivo?.classList.toggle('hidden', !exigeMotivo);

        if (resumoDiasSemana && QUANTIDADE_DIAS[escala]) {
            const qtd = obterDiasSelecionados().length;
            const esperado = QUANTIDADE_DIAS[escala];
            resumoDiasSemana.textContent = qtd === esperado
                ? `${qtd} dias de trabalho e ${7 - qtd} de descanso selecionados`
                : `Atenção: a escala ${escala} requer ${esperado} dias de trabalho (selecionados: ${qtd})`;
            resumoDiasSemana.className = qtd === esperado ? 'text-xs text-muted' : 'text-xs font-semibold text-danger-ink';
        }
    };

    const recalcularCargaPorHorarios = () => {
        const ent = paraMinutos(inputEntrada?.value || '');
        const sai = paraMinutos(inputSaida?.value || '');
        if (ent === null || sai === null) {
            return;
        }

        if (sai <= ent && chkMeiaNoite) {
            chkMeiaNoite.checked = true;
        }

        const virada = Boolean(chkMeiaNoite?.checked);
        const permanencia = (virada && sai <= ent) ? (sai + 1440 - ent) : (sai - ent);
        const intervalo = obterFormato() === 'com_intervalo'
            ? (paraMinutos(inputIntervalo?.value || '') || 0)
            : 0;
        const liquido = permanencia - intervalo;

        if (liquido >= 15 && liquido <= 1440 && inputCargaDiaria) {
            inputCargaDiaria.value = fmtHHMM(liquido);
        }
    };

    const obterEtapasPersonalizadas = () => {
        if (!listaCiclo) {
            return [];
        }
        return Array.from(listaCiclo.querySelectorAll('[data-etapa-ciclo]')).map((row, idx) => {
            const trabalha = Boolean(row.querySelector('input[type="checkbox"]')?.checked);
            const carga = paraMinutos(row.querySelector('input[type="time"]')?.value || '') || 0;
            return {
                rotulo: `Dia ${idx + 1}`,
                trabalha,
                cargaMin: trabalha ? Math.max(15, carga || 480) : 0,
            };
        });
    };

    const calcularSemanalMinutos = () => {
        const escala = obterEscala();
        const cargaDia = paraMinutos(inputCargaDiaria?.value || '') || 480;

        if (escala === '12x36') {
            return Math.round((cargaDia / 2) * 7);
        }

        if (escala === 'personalizada') {
            const etapas = obterEtapasPersonalizadas();
            if (etapas.length === 0) {
                return cargaDia * 5;
            }
            const soma = etapas.reduce((acc, e) => acc + e.cargaMin, 0);
            return Math.round((soma / etapas.length) * 7);
        }

        const porDia = Boolean(chkDistPorDia?.checked);
        if (escala === '6x1' && obterModo6x1() === 'alternada') {
            const nSem = Number(selectSemanasCiclo?.value || 2);
            let total = 0;
            for (let s = 0; s < nSem; s++) {
                const folga = Number(form.querySelector(`#folga_semana_${s}`)?.value || 0);
                for (let d = 0; d <= 6; d++) {
                    if (d === folga) {
                        continue;
                    }
                    const minD = porDia ? (paraMinutos(form.querySelector(`#carga_dia_${d}`)?.value || '') || cargaDia) : cargaDia;
                    total += minD;
                }
            }
            return Math.round(total / nSem);
        }

        const dias = obterDiasSelecionados();
        if (!porDia) {
            return dias.length * cargaDia;
        }
        return dias.reduce((acc, d) => {
            const minD = paraMinutos(form.querySelector(`#carga_dia_${d}`)?.value || '') || cargaDia;
            return acc + minD;
        }, 0);
    };

    const diaEhTrabalhoSimulado = (iso) => {
        const escala = obterEscala();
        const cargaDia = paraMinutos(inputCargaDiaria?.value || '') || 480;
        const porDia = Boolean(chkDistPorDia?.checked);
        const dt = new Date(`${iso}T12:00:00Z`);
        const dow = dt.getUTCDay();
        const ancoraIso = (inputAncora?.value || inputInicio?.value || hoje);
        const dtAnc = new Date(`${ancoraIso}T12:00:00Z`);
        const deltaDias = Math.round((dt - dtAnc) / 86400000);

        if (escala === '12x36') {
            const idx = ((deltaDias % 2) + 2) % 2;
            return idx === 0 ? { trabalha: true, min: cargaDia } : { trabalha: false, min: 0 };
        }

        if (escala === 'personalizada') {
            const etapas = obterEtapasPersonalizadas();
            if (etapas.length === 0) {
                return { trabalha: false, min: 0 };
            }
            const idx = ((deltaDias % etapas.length) + etapas.length) % etapas.length;
            return { trabalha: etapas[idx].trabalha, min: etapas[idx].cargaMin };
        }

        if (escala === '6x1' && obterModo6x1() === 'alternada') {
            const nSem = Number(selectSemanasCiclo?.value || 2);
            const segAnc = new Date(dtAnc);
            segAnc.setUTCDate(segAnc.getUTCDate() - ((segAnc.getUTCDay() + 6) % 7));
            const segAlvo = new Date(dt);
            segAlvo.setUTCDate(segAlvo.getUTCDate() - ((segAlvo.getUTCDay() + 6) % 7));
            const deltaSem = Math.round((segAlvo - segAnc) / (7 * 86400000));
            const idxSem = ((deltaSem % nSem) + nSem) % nSem;
            const folga = Number(form.querySelector(`#folga_semana_${idxSem}`)?.value || 0);
            if (dow === folga) {
                return { trabalha: false, min: 0 };
            }
            const minD = porDia ? (paraMinutos(form.querySelector(`#carga_dia_${dow}`)?.value || '') || cargaDia) : cargaDia;
            return { trabalha: true, min: minD };
        }

        const dias = obterDiasSelecionados();
        if (!dias.includes(dow)) {
            return { trabalha: false, min: 0 };
        }
        const minD = porDia ? (paraMinutos(form.querySelector(`#carga_dia_${dow}`)?.value || '') || cargaDia) : cargaDia;
        return { trabalha: true, min: minD };
    };

    const avaliarConflitoCliente = (inicio, fim) => {
        if (!inicio) {
            return null;
        }
        const fimCmp = fim || '9999-12-31';
        let encerrarAnterior = null;

        for (const v of vigenciasAtivas) {
            if (editandoId > 0 && Number(v.id) === editandoId) {
                continue;
            }
            const vFimCmp = v.fim || '9999-12-31';
            if (inicio <= vFimCmp && v.inicio <= fimCmp) {
                if (editandoId === 0 && !v.fim && v.inicio < inicio && !encerrarAnterior) {
                    const dt = new Date(`${inicio}T12:00:00Z`);
                    dt.setUTCDate(dt.getUTCDate() - 1);
                    encerrarAnterior = dt.toISOString().slice(0, 10);
                    continue;
                }
                return {
                    erro: `Conflito de vigência com "${v.nome}" (${fmtDataBr(v.inicio)} até ${fmtDataBr(v.fim)}).`,
                };
            }
        }

        return encerrarAnterior ? { encerrarAnterior } : { ok: true };
    };

    const renderizarSimulacao = () => {
        if (!painelSimCliente) {
            return;
        }

        const semanalAuto = calcularSemanalMinutos();
        if (inputCargaSemanal && !chkSemanalManual?.checked) {
            inputCargaSemanal.value = fmtHHMM(semanalAuto);
        }
        const semanalEfetivo = chkSemanalManual?.checked
            ? (paraMinutos(inputCargaSemanal?.value || '') || semanalAuto)
            : semanalAuto;

        const inicio = inputInicio?.value || hoje;
        const fim = inputFim?.value || '';
        const formato = obterFormato();
        const escala = obterEscala();

        // Projeção mensal (mês de inicio)
        const [anoStr, mesStr] = inicio.split('-');
        const ano = Number(anoStr || 2026);
        const mes = Number(mesStr || 12);
        const totalDiasMes = new Date(Date.UTC(ano, mes, 0)).getUTCDate();
        let minutosMes = 0;
        let diasTrabMes = 0;
        for (let d = 1; d <= totalDiasMes; d++) {
            const iso = `${ano}-${String(mes).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
            const r = diaEhTrabalhoSimulado(iso);
            if (r.trabalha) {
                diasTrabMes++;
                minutosMes += r.min;
            }
        }

        // 14 dias a partir do início
        const dtBase = new Date(`${inicio}T12:00:00Z`);
        const cards14 = [];
        for (let i = 0; i < 14; i++) {
            const d = new Date(dtBase);
            d.setUTCDate(d.getUTCDate() + i);
            const iso = d.toISOString().slice(0, 10);
            const r = diaEhTrabalhoSimulado(iso);
            cards14.push({
                dow: DIAS_CURTOS[d.getUTCDay()],
                curta: `${String(d.getUTCDate()).padStart(2, '0')}/${String(d.getUTCMonth() + 1).padStart(2, '0')}`,
                trabalha: r.trabalha,
                min: r.min,
            });
        }

        const conflito = avaliarConflitoCliente(inicio, fim);
        const marcacoes = formato === 'sem_intervalo'
            ? '01 Entrada · 02 Saída (2 marcações)'
            : '01 Entrada · 02 Saída int. · 03 Retorno · 04 Saída (4 marcações)';

        // Alertas legais rápidos (informativos)
        const avisosLegais = [];
        const limiteSemanalMarco = inicio >= '2027-12-16' ? 2400 : (inicio >= '2026-12-16' ? 2520 : 2640);
        if (semanalEfetivo > limiteSemanalMarco) {
            avisosLegais.push(`Carga semanal (${fmtHorasMin(semanalEfetivo)}) acima do teto constitucional vigente na data de início (${fmtHorasMin(limiteSemanalMarco)}).`);
        }
        if (escala === '6x1' && (inicio >= '2026-12-16' || !fim || fim >= '2026-12-16')) {
            avisosLegais.push('EC nº 141/2026 prevê 2 dias de repouso semanal a partir de 16/12/2026 (admitido regime compensatório mensal via ACT/CCT — art. 7º, § 2º CF).');
        }
        if (escala === '12x36' && (!fim || fim >= '2027-12-16')) {
            avisosLegais.push('Na escala 12x36 (média de 42h/sem), o Decreto nº 13.173/2026 (art. 3º) prevê compensação ou pagamento de horas extras sobre o excedente ao teto de 40h a partir de 16/12/2027, conforme ACT/CCT.');
        }

        painelSimCliente.replaceChildren();

        if (conflito?.erro) {
            const p = document.createElement('p');
            p.className = 'rounded-lg border border-danger-line bg-danger-soft px-3 py-2 text-xs font-semibold text-danger-ink';
            p.textContent = conflito.erro;
            painelSimCliente.appendChild(p);
        } else if (conflito?.encerrarAnterior) {
            const p = document.createElement('p');
            p.className = 'rounded-lg border border-info-line bg-info-soft px-3 py-2 text-xs font-medium text-info-ink';
            p.textContent = `A configuração aberta anterior será encerrada automaticamente em ${fmtDataBr(conflito.encerrarAnterior)}, mantendo o histórico dos meses anteriores intacto.`;
            painelSimCliente.appendChild(p);
        }

        const gridResumo = document.createElement('div');
        gridResumo.className = 'grid grid-cols-1 gap-2.5 sm:grid-cols-3';

        const criarCard = (rotulo, valor, detalhe) => {
            const div = document.createElement('div');
            div.className = 'rounded-lg border border-line bg-surface p-3';
            const span = document.createElement('span');
            span.className = 'block text-xs text-muted';
            span.textContent = rotulo;
            const strong = document.createElement('strong');
            strong.className = 'mt-0.5 block font-mono text-sm font-bold text-ink tabular-nums';
            strong.textContent = valor;
            div.append(span, strong);
            if (detalhe) {
                const small = document.createElement('span');
                small.className = 'block text-xs text-muted';
                small.textContent = detalhe;
                div.appendChild(small);
            }
            return div;
        };

        gridResumo.append(
            criarCard('Carga semanal prevista', fmtHorasMin(semanalEfetivo), chkSemanalManual?.checked ? 'Ajustada manualmente' : 'Calculada pela escala'),
            criarCard(`Projeção mensal (${String(mes).padStart(2, '0')}/${ano})`, fmtHorasMin(minutosMes), `${diasTrabMes} dias de trabalho na escala (sem descontar feriados)`),
            criarCard('Marcações exigidas no Registrar', formato === 'sem_intervalo' ? '2 batidas' : '4 batidas', marcacoes)
        );
        painelSimCliente.appendChild(gridResumo);

        const titulo14 = document.createElement('span');
        titulo14.className = 'block text-xs font-semibold text-ink-soft';
        titulo14.textContent = `Prévia dos 14 primeiros dias a partir de ${fmtDataBr(inicio)}`;
        painelSimCliente.appendChild(titulo14);

        const grid14 = document.createElement('div');
        grid14.className = 'grid grid-cols-2 gap-1.5 sm:grid-cols-7';
        cards14.forEach((c) => {
            const item = document.createElement('div');
            item.className = c.trabalha
                ? 'rounded-lg border border-accent/40 bg-surface px-2 py-1.5 text-center'
                : 'rounded-lg border border-line bg-surface-muted px-2 py-1.5 text-center text-muted';
            const d1 = document.createElement('span');
            d1.className = 'block text-xs font-semibold';
            d1.textContent = `${c.dow} ${c.curta}`;
            const d2 = document.createElement('span');
            d2.className = c.trabalha ? 'block font-mono text-xs font-bold text-accent' : 'block text-xs text-faint';
            d2.textContent = c.trabalha ? fmtHHMM(c.min) : 'Descanso';
            item.append(d1, d2);
            grid14.appendChild(item);
        });
        painelSimCliente.appendChild(grid14);

        if (avisosLegais.length > 0) {
            const boxAvisos = document.createElement('div');
            boxAvisos.className = 'space-y-1.5 rounded-lg border border-warning-line bg-warning-soft/60 p-3 text-xs text-warning-ink';
            avisosLegais.forEach((txt) => {
                const p = document.createElement('p');
                p.textContent = `• ${txt}`;
                boxAvisos.appendChild(p);
            });
            painelSimCliente.appendChild(boxAvisos);
        }
    };

    const renumerarCiclo = () => {
        if (!listaCiclo) {
            return;
        }
        listaCiclo.querySelectorAll('[data-etapa-ciclo]').forEach((row, idx) => {
            const num = row.querySelector('[data-etapa-numero]');
            if (num) {
                num.textContent = `Dia ${idx + 1}`;
            }
            const hiddenRotulo = row.querySelector('input[type="hidden"]');
            if (hiddenRotulo) {
                hiddenRotulo.name = `ciclo_personalizado[${idx}][rotulo]`;
                hiddenRotulo.value = `Dia ${idx + 1}`;
            }
            const chk = row.querySelector('input[type="checkbox"]');
            if (chk) {
                chk.name = `ciclo_personalizado[${idx}][trabalha]`;
            }
            const hora = row.querySelector('input[type="time"]');
            if (hora) {
                hora.name = `ciclo_personalizado[${idx}][carga]`;
                hora.setAttribute('aria-label', `Carga do dia ${idx + 1}`);
            }
        });
    };

    const adicionarEtapaCiclo = (trabalha = true, carga = '08:00') => {
        if (!listaCiclo) {
            return;
        }
        const idx = listaCiclo.querySelectorAll('[data-etapa-ciclo]').length;
        if (idx >= 56) {
            return;
        }
        const row = document.createElement('div');
        row.className = 'grid grid-cols-12 items-center gap-2 rounded-lg border border-line bg-surface p-2.5';
        row.dataset.etapaCiclo = '';
        row.innerHTML = `
            <span class="col-span-3 font-mono text-xs font-semibold text-ink" data-etapa-numero>Dia ${idx + 1}</span>
            <input type="hidden" name="ciclo_personalizado[${idx}][rotulo]" value="Dia ${idx + 1}">
            <label class="col-span-4 inline-flex cursor-pointer items-center gap-1.5 text-xs font-medium text-ink">
                <input type="checkbox" name="ciclo_personalizado[${idx}][trabalha]" value="1" ${trabalha ? 'checked' : ''} class="size-4 accent-teal-600">
                <span>Trabalho</span>
            </label>
            <input type="time" step="60" name="ciclo_personalizado[${idx}][carga]" value="${carga}" aria-label="Carga do dia ${idx + 1}" class="col-span-3 rounded-lg border border-line-strong bg-surface px-2 py-1 font-mono text-xs font-semibold text-ink tabular-nums">
            <button type="button" data-remover-etapa class="col-span-2 cursor-pointer rounded-lg px-2 py-1 text-xs font-semibold text-danger-ink hover:bg-danger-soft">Remover</button>
        `;
        listaCiclo.appendChild(row);
        renumerarCiclo();
        renderizarSimulacao();
    };

    // Eventos do formulário
    form.querySelectorAll('input[name="tipo_escala"]').forEach((el) => {
        el.addEventListener('change', () => {
            atualizarVisibilidade(true);
            renderizarSimulacao();
        });
    });

    form.addEventListener('change', (evento) => {
        const alvo = evento.target;
        if (alvo === inputEntrada || alvo === inputSaida || alvo === inputIntervalo || alvo === chkMeiaNoite) {
            recalcularCargaPorHorarios();
        }
        if (alvo === inputInicio && inputAncora && !inputAncora.dataset.editadoManual) {
            inputAncora.value = inputInicio.value;
        }
        if (alvo === inputAncora) {
            inputAncora.dataset.editadoManual = '1';
        }
        atualizarVisibilidade(false);
        renderizarSimulacao();
    });

    form.addEventListener('input', () => {
        renderizarSimulacao();
    });

    form.querySelector('[data-adicionar-etapa]')?.addEventListener('click', () => {
        adicionarEtapaCiclo(true, inputCargaDiaria?.value || '08:00');
    });

    listaCiclo?.addEventListener('click', (evento) => {
        const btn = evento.target.closest('[data-remover-etapa]');
        if (!btn) {
            return;
        }
        if (listaCiclo.querySelectorAll('[data-etapa-ciclo]').length <= 2) {
            return;
        }
        btn.closest('[data-etapa-ciclo]')?.remove();
        renumerarCiclo();
        renderizarSimulacao();
    });

    form.querySelectorAll('[data-preset-ciclo]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!listaCiclo) {
                return;
            }
            const [trab, desc] = String(btn.dataset.presetCiclo || '5x1').split('x').map(Number);
            const carga = inputCargaDiaria?.value || '08:00';
            listaCiclo.replaceChildren();
            for (let i = 0; i < trab; i++) {
                adicionarEtapaCiclo(true, carga);
            }
            for (let i = 0; i < desc; i++) {
                adicionarEtapaCiclo(false, '00:00');
            }
        });
    });

    atualizarVisibilidade(false);
    renderizarSimulacao();
})();
