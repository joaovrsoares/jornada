/*
 * Leitura automática da foto do comprovante no Registrar.
 * A imagem é enviada à IA somente depois da compressão feita pelo app.js.
 */
(() => {
    const input = document.querySelector('input[data-ia-comprovante]');
    if (!input) {
        return;
    }

    const form = input.closest('form');
    const status = form ? form.querySelector('[data-ia-comprovante-status]') : null;
    const dataInput = form ? form.querySelector('#input-data') : null;
    const horaInput = form ? form.querySelector('#input-hora') : null;
    const csrf = form ? form.querySelector('input[name="_csrf"]') : null;
    const dataOriginal = dataInput ? dataInput.value : '';

    const estiloBase = 'mt-1.5 block rounded-lg border px-2.5 py-2 text-xs font-medium';
    const estiloOk = 'border-success-line bg-success-soft text-success-ink';
    const estiloErro = 'border-danger-line bg-danger-soft text-danger-ink';
    const ROTULOS_CAMPO = {
        entrada: 'Entrada',
        saida_intervalo: 'Saída para intervalo',
        retorno_intervalo: 'Retorno do intervalo',
        saida: 'Saída',
    };
    let requisicao = 0;

    const mostrar = (mensagem, erro = false) => {
        if (!status) {
            return;
        }

        status.textContent = mensagem;
        status.className = `${estiloBase} ${erro ? estiloErro : estiloOk}`;
    };

    const formatarData = (iso) => {
        const partes = String(iso || '').split('-');
        return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : iso;
    };

    const atualizarDataNaTela = (iso) => {
        const dataTexto = document.getElementById('data-selecionada-texto');
        const diaSemana = document.getElementById('dia-semana-selecionado');
        const rotulo = document.getElementById('rotulo-data-selecionada');
        const linkAnterior = document.getElementById('link-dia-anterior');
        const linkProximo = document.getElementById('link-proximo-dia');
        const linkMeuMes = document.getElementById('link-meu-mes-data');
        const partes = String(iso || '').split('-').map(Number);

        if (partes.length !== 3 || partes.some((n) => !Number.isFinite(n))) {
            return;
        }

        const data = new Date(partes[0], partes[1] - 1, partes[2], 12, 0, 0);
        if (Number.isNaN(data.getTime())) {
            return;
        }

        if (dataTexto) {
            dataTexto.textContent = formatarData(iso);
        }

        if (diaSemana) {
            const nome = new Intl.DateTimeFormat('pt-BR', { weekday: 'long' }).format(data);
            diaSemana.textContent = nome.charAt(0).toUpperCase() + nome.slice(1);
        }

        if (rotulo) {
            rotulo.textContent = 'DATA DETECTADA';
        }

        const isoDe = (d) => {
            const ano = d.getFullYear();
            const mes = String(d.getMonth() + 1).padStart(2, '0');
            const dia = String(d.getDate()).padStart(2, '0');
            return `${ano}-${mes}-${dia}`;
        };

        if (linkAnterior) {
            const anterior = new Date(data);
            anterior.setDate(anterior.getDate() - 1);
            linkAnterior.href = `/registrar?data=${isoDe(anterior)}`;
        }

        if (linkProximo) {
            const proximo = new Date(data);
            proximo.setDate(proximo.getDate() + 1);
            linkProximo.href = `/registrar?data=${isoDe(proximo)}`;
        }

        if (linkMeuMes) {
            linkMeuMes.href = `/jornada?mes=${iso.slice(0, 7)}`;
        }

        if (window.history && typeof window.history.replaceState === 'function') {
            window.history.replaceState(null, '', `/registrar?data=${iso}`);
        }

        document.dispatchEvent(new CustomEvent('registrar-data-detectada', {
            detail: { data: iso },
        }));
    };

    input.addEventListener('comprovante-otimizado', async (evento) => {
        const arquivo = evento.detail && evento.detail.arquivo
            ? evento.detail.arquivo
            : (input.files && input.files[0]);

        if (!arquivo || !dataInput || !horaInput || !csrf) {
            return;
        }

        const atual = ++requisicao;
        mostrar('Lendo data e horário do comprovante...');

        const dados = new FormData();
        dados.append('_csrf', csrf.value);
        dados.append('foto', arquivo, arquivo.name);

        try {
            const resposta = await fetch('/ia/comprovante', {
                method: 'POST',
                body: dados,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            let json;
            try {
                json = await resposta.json();
            } catch {
                throw new Error('Resposta inválida do servidor.');
            }

            if (atual !== requisicao) {
                return;
            }

            if (!resposta.ok || !json.ok) {
                throw new Error(json.erro || 'Não foi possível ler o comprovante.');
            }

            dataInput.value = json.data;
            horaInput.value = json.hora;
            atualizarDataNaTela(json.data);

            if (form && json.campo_sugerido && ROTULOS_CAMPO[json.campo_sugerido]) {
                const selectCampo = form.querySelector('select[name="campo"]');
                const opcao = selectCampo
                    ? selectCampo.querySelector(`option[value="${json.campo_sugerido}"]`)
                    : null;

                if (selectCampo && opcao && !opcao.disabled) {
                    selectCampo.value = json.campo_sugerido;
                }
            }

            let mensagem = `IA encontrou ${formatarData(json.data)} às ${json.hora}.`;
            if (json.campo_sugerido && ROTULOS_CAMPO[json.campo_sugerido]) {
                mensagem += ` Sugestão: ${ROTULOS_CAMPO[json.campo_sugerido]}`;
                if (json.sugestao_motivo) {
                    mensagem += ` (${json.sugestao_motivo})`;
                }
                mensagem += '.';
            }
            mensagem += ' Confira antes de bater o ponto.';
            if (dataInput.value !== dataOriginal) {
                mensagem += ' A data do lançamento será atualizada ao salvar.';
            }

            if (Array.isArray(json.avisos) && json.avisos.length > 0) {
                mensagem += ' ' + json.avisos.join(' ');
            }

            mostrar(mensagem);
        } catch (erro) {
            if (atual !== requisicao) {
                return;
            }

            const mensagemErro = erro instanceof Error
                ? erro.message
                : 'Não foi possível ler o comprovante.';
            mostrar(mensagemErro + ' Informe a data e o horário manualmente.', true);
        }
    });
})();
