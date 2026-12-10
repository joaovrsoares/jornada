'use strict';

/* Impressão do relatório (substitui o antigo onclick inline, bloqueado pela CSP). */
document.querySelectorAll('[data-imprimir]').forEach((botao) => {
    botao.addEventListener('click', () => window.print());
});

const btnAgora = document.getElementById('btn-agora');
const inputHora = document.getElementById('input-hora');

if (btnAgora && inputHora) {
    btnAgora.addEventListener('click', () => {
        const agora = new Date();
        const h = String(agora.getHours()).padStart(2, '0');
        const m = String(agora.getMinutes()).padStart(2, '0');
        inputHora.value = `${h}:${m}`;
    });
}

/* Widget de Calendário do Sistema (presente em /jornada e /registrar) */
const widgetCalendario = document.getElementById('widget-calendario');
if (widgetCalendario) {
    const btnToggle = document.getElementById('btn-calendario');
    const painel = document.getElementById('painel-calendario');
    const seta = document.getElementById('icone-calendario-seta');
    const tituloMes = document.getElementById('cal-titulo');
    const gradeMeses = document.getElementById('cal-grade-meses');
    const grade = document.getElementById('cal-grade');
    const dica = document.getElementById('cal-dica');
    const btnMesAnt = document.getElementById('cal-mes-anterior');
    const btnProxMes = document.getElementById('cal-proximo-mes');
    const btnIrHoje = document.getElementById('cal-ir-hoje');

    const escopo = widgetCalendario.dataset.escopo || 'dia';
    const rotaBase = widgetCalendario.dataset.rotaBase || '/registrar';
    // O Painel é somente do mês corrente: selecionar um mês leva ao Espelho.
    const rotaMes = widgetCalendario.dataset.rotaMes || rotaBase;
    let dataSelecionada = widgetCalendario.dataset.dataSelecionada || '';
    let mesSelecionado = widgetCalendario.dataset.mesSelecionado || dataSelecionada.slice(0, 7);
    const hojeIso = widgetCalendario.dataset.hoje || '';

    let mapaRegistros = {};
    try {
        mapaRegistros = JSON.parse(widgetCalendario.dataset.registros || '{}');
    } catch {
        mapaRegistros = {};
    }

    const nomesMeses = [
        'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];
    const nomesMesesCurtos = [
        'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun',
        'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez',
    ];

    const classesPontoStatus = {
        concluido: 'size-1.5 rounded-full bg-emerald-400',
        andamento: 'size-1.5 rounded-full bg-amber-400',
        ocorrencia: 'size-1.5 rounded-full bg-sky-400',
        falta: 'size-1.5 rounded-full bg-red-400',
    };

    const rotulosPontoStatus = {
        concluido: 'dia completo',
        andamento: 'em aberto',
        ocorrencia: 'folga, feriado ou atestado',
        falta: 'falta',
    };

    const refInicial = (escopo === 'dia' && dataSelecionada) ? dataSelecionada : `${mesSelecionado}-01`;
    const partesIniciais = refInicial.split('-').map(Number);
    let anoVisivel = partesIniciais[0] || new Date().getFullYear();
    let mesVisivel = (partesIniciais[1] || (new Date().getMonth() + 1)) - 1;

    if (btnIrHoje) {
        btnIrHoje.textContent = escopo === 'mes' ? 'Mês atual' : 'Ir para hoje';
    }
    if (dica) {
        dica.textContent = escopo === 'mes'
            ? 'Selecione um mês acima para filtrar ou toque em um dia para abrir o registro'
            : 'Toque em qualquer dia para carregar as batidas';
    }

    const irParaData = (iso) => {
        window.location.href = `${rotaBase}?data=${encodeURIComponent(iso)}`;
    };

    const irParaMes = (anoMes) => {
        window.location.href = `${rotaMes}?mes=${encodeURIComponent(anoMes)}`;
    };

    const renderizarCalendario = () => {
        if (!grade || !tituloMes) return;
        tituloMes.textContent = `${nomesMeses[mesVisivel]} de ${anoVisivel}`;

        if (gradeMeses) {
            gradeMeses.innerHTML = '';
            nomesMesesCurtos.forEach((rotuloCurto, idx) => {
                const mStr = String(idx + 1).padStart(2, '0');
                const anoMesCand = `${anoVisivel}-${mStr}`;
                const ativo = idx === mesVisivel;
                const ehMesSelecionado = anoMesCand === mesSelecionado;

                const btnMes = document.createElement('button');
                btnMes.type = 'button';

                const baseMes = 'cursor-pointer rounded-lg py-1.5 font-mono text-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500';
                let varMes = 'text-zinc-400 hover:bg-zinc-800 hover:text-white';
                if (ativo) {
                    varMes = 'bg-teal-600 font-bold text-white shadow-2xs';
                } else if (ehMesSelecionado) {
                    varMes = 'border border-teal-500/50 bg-zinc-900 font-semibold text-teal-300';
                }

                btnMes.className = `${baseMes} ${varMes}`;
                btnMes.textContent = rotuloCurto;
                btnMes.tabIndex = ativo ? 0 : -1;
                btnMes.addEventListener('click', (evento) => {
                    if (escopo === 'mes') {
                        irParaMes(anoMesCand);
                    } else {
                        mesVisivel = idx;
                        renderizarCalendario();

                        // Veio do teclado: continua a navegação na grade de dias.
                        if (evento.detail === 0) {
                            focarDiaAtivo();
                        }
                    }
                });
                gradeMeses.appendChild(btnMes);
            });
        }

        grade.innerHTML = '';

        const primeiroDiaSemana = new Date(anoVisivel, mesVisivel, 1).getDay();
        const totalDiasMes = new Date(anoVisivel, mesVisivel + 1, 0).getDate();

        for (let i = 0; i < primeiroDiaSemana; i++) {
            const vazio = document.createElement('span');
            vazio.className = 'h-10';
            grade.appendChild(vazio);
        }

        const mesStr = String(mesVisivel + 1).padStart(2, '0');
        const mesVisivelIso = `${anoVisivel}-${mesStr}`;
        const diaAtivo = escopo === 'dia' && dataSelecionada.startsWith(mesVisivelIso)
            ? Number(dataSelecionada.slice(8, 10))
            : (hojeIso.startsWith(mesVisivelIso) ? Number(hojeIso.slice(8, 10)) : 1);

        for (let dia = 1; dia <= totalDiasMes; dia++) {
            const diaStr = String(dia).padStart(2, '0');
            const iso = `${anoVisivel}-${mesStr}-${diaStr}`;
            const diaSemana = new Date(anoVisivel, mesVisivel, dia).getDay();
            const fimDeSemana = diaSemana === 0 || diaSemana === 6;
            const selecionado = escopo === 'dia' && iso === dataSelecionada;
            const ehHoje = iso === hojeIso;
            const status = mapaRegistros[iso] || null;

            const btnDia = document.createElement('button');
            btnDia.type = 'button';
            btnDia.dataset.dia = String(dia);
            btnDia.dataset.coluna = String((primeiroDiaSemana + dia - 1) % 7);

            const baseBtn = 'flex h-10 cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl font-mono text-xs tabular-nums transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500';
            let varianteBtn = 'text-zinc-200 hover:bg-zinc-800 hover:text-white';

            if (selecionado) {
                varianteBtn = 'bg-teal-600 font-bold text-white ring-2 ring-teal-400/50';
            } else if (ehHoje) {
                varianteBtn = 'border border-teal-500/60 bg-zinc-800/90 font-bold text-teal-300 hover:bg-zinc-800';
            } else if (fimDeSemana) {
                varianteBtn = 'bg-zinc-900/50 text-zinc-400 hover:bg-zinc-800 hover:text-zinc-200';
            }

            btnDia.className = `${baseBtn} ${varianteBtn}`;
            btnDia.tabIndex = dia === diaAtivo ? 0 : -1;

            const partesRotulo = [`${diaStr}/${mesStr}/${anoVisivel}`];
            if (ehHoje) partesRotulo.push('hoje');
            if (status && rotulosPontoStatus[status]) partesRotulo.push(rotulosPontoStatus[status]);
            btnDia.setAttribute('aria-label', partesRotulo.join(', '));
            if (selecionado) {
                btnDia.setAttribute('aria-current', 'date');
            }

            const numEl = document.createElement('span');
            numEl.textContent = String(dia);
            btnDia.appendChild(numEl);

            const dotEl = document.createElement('span');
            if (status && classesPontoStatus[status]) {
                dotEl.className = selecionado ? 'size-1.5 rounded-full bg-white' : classesPontoStatus[status];
            } else {
                dotEl.className = 'size-1.5 rounded-full bg-transparent';
            }
            btnDia.appendChild(dotEl);

            btnDia.addEventListener('click', () => irParaData(iso));
            grade.appendChild(btnDia);
        }
    };

    const alternarPainel = (forcarEstado) => {
        if (!painel || !btnToggle) return;
        const abrir = typeof forcarEstado === 'boolean' ? forcarEstado : painel.classList.contains('hidden');
        painel.classList.toggle('hidden', !abrir);
        btnToggle.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        if (seta) {
            seta.classList.toggle('rotate-180', abrir);
        }
        if (abrir) {
            renderizarCalendario();
        }
    };

    if (btnToggle) {
        btnToggle.addEventListener('click', () => alternarPainel());
    }

    const mudarMes = (delta) => {
        mesVisivel += delta;
        if (mesVisivel < 0) {
            mesVisivel = 11;
            anoVisivel--;
        } else if (mesVisivel > 11) {
            mesVisivel = 0;
            anoVisivel++;
        }
        renderizarCalendario();
    };

    const focarDiaAtivo = () => {
        const alvo = grade?.querySelector('button[tabindex="0"]') || grade?.querySelector('button');

        if (alvo) {
            alvo.focus();
        }
    };

    const mudarMesComFoco = (delta, diaReferencia) => {
        mudarMes(delta);

        const botoes = grade ? Array.from(grade.querySelectorAll('button')) : [];
        if (botoes.length === 0) {
            return;
        }

        const alvo = botoes[Math.min(Math.max(diaReferencia - 1, 0), botoes.length - 1)];
        botoes.forEach((botao) => {
            botao.tabIndex = -1;
        });
        alvo.tabIndex = 0;
        alvo.focus();
    };

    if (gradeMeses) {
        gradeMeses.addEventListener('keydown', (evento) => {
            const botoes = Array.from(gradeMeses.querySelectorAll('button'));
            const indice = botoes.indexOf(document.activeElement);

            if (indice < 0) {
                return;
            }

            let destino = null;
            switch (evento.key) {
                case 'ArrowRight': destino = indice + 1; break;
                case 'ArrowLeft': destino = indice - 1; break;
                case 'ArrowDown': destino = indice + 6; break;
                case 'ArrowUp': destino = indice - 6; break;
                case 'Home': destino = 0; break;
                case 'End': destino = botoes.length - 1; break;
                default: return;
            }

            evento.preventDefault();
            destino = Math.max(0, Math.min(botoes.length - 1, destino));
            botoes.forEach((botao) => {
                botao.tabIndex = -1;
            });
            botoes[destino].tabIndex = 0;
            botoes[destino].focus();
        });
    }

    if (grade) {
        grade.addEventListener('keydown', (evento) => {
            const botoes = Array.from(grade.querySelectorAll('button'));
            const indice = botoes.indexOf(document.activeElement);

            if (indice < 0) {
                return;
            }

            const dia = Number(botoes[indice].dataset.dia || '1');
            const coluna = Number(botoes[indice].dataset.coluna || '0');
            let destino = null;

            switch (evento.key) {
                case 'ArrowRight': destino = indice + 1; break;
                case 'ArrowLeft': destino = indice - 1; break;
                case 'ArrowDown': destino = indice + 7; break;
                case 'ArrowUp': destino = indice - 7; break;
                case 'Home': destino = indice - coluna; break;
                case 'End': destino = indice + (6 - coluna); break;
                case 'PageUp':
                    evento.preventDefault();
                    mudarMesComFoco(-1, dia);
                    return;
                case 'PageDown':
                    evento.preventDefault();
                    mudarMesComFoco(1, dia);
                    return;
                default: return;
            }

            evento.preventDefault();
            destino = Math.max(0, Math.min(botoes.length - 1, destino));
            botoes.forEach((botao) => {
                botao.tabIndex = -1;
            });
            botoes[destino].tabIndex = 0;
            botoes[destino].focus();
        });
    }

    if (btnMesAnt) {
        btnMesAnt.addEventListener('click', () => mudarMes(-1));
    }

    if (btnProxMes) {
        btnProxMes.addEventListener('click', () => mudarMes(1));
    }

    if (btnIrHoje && hojeIso) {
        btnIrHoje.addEventListener('click', () => {
            if (escopo === 'mes') {
                irParaMes(hojeIso.slice(0, 7));
            } else {
                irParaData(hojeIso);
            }
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && painel && !painel.classList.contains('hidden')) {
            alternarPainel(false);

            // Devolve o foco ao botão que abriu o calendário.
            if (btnToggle) {
                btnToggle.focus();
            }
        }
    });

    if (new URLSearchParams(window.location.search).get('calendario') === '1') {
        alternarPainel(true);
    }

    document.addEventListener('registrar-data-detectada', (evento) => {
        const iso = evento.detail && evento.detail.data ? String(evento.detail.data) : '';
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
            return;
        }

        dataSelecionada = iso;
        mesSelecionado = iso.slice(0, 7);
        const [ano, mes] = iso.split('-').map(Number);
        anoVisivel = ano;
        mesVisivel = mes - 1;
        widgetCalendario.dataset.dataSelecionada = iso;
        widgetCalendario.dataset.mesSelecionado = mesSelecionado;
        renderizarCalendario();
    });
}

/* Padronização nativa da foto do comprovante (Canvas -> WebP máx 1200px, qualidade 0.78) */
const decodificarImagem = async (arquivo) => {
    try {
        return await createImageBitmap(arquivo);
    } catch {
        // Fallback via <img>: navegadores como o Safari decodificam HEIC pelo sistema
        // mesmo quando createImageBitmap não aceita o formato.
        return await new Promise((resolve, reject) => {
            const url = URL.createObjectURL(arquivo);
            const imagem = new Image();

            imagem.onload = () => {
                URL.revokeObjectURL(url);
                resolve(imagem);
            };
            imagem.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error('Formato de imagem não suportado pelo navegador.'));
            };
            imagem.src = url;
        });
    }
};

const comprimirImagem = async (arquivo) => {
    const bitmap = await decodificarImagem(arquivo);
    const maxLado = 1200;
    let width = bitmap.naturalWidth || bitmap.width;
    let height = bitmap.naturalHeight || bitmap.height;

    if (width > maxLado || height > maxLado) {
        if (width >= height) {
            height = Math.round((height * maxLado) / width);
            width = maxLado;
        } else {
            width = Math.round((width * maxLado) / height);
            height = maxLado;
        }
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(bitmap, 0, 0, width, height);
    if (typeof bitmap.close === 'function') {
        bitmap.close();
    }

    let blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.78));
    let ext = 'webp';

    if (!blob || blob.type !== 'image/webp') {
        blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
        ext = 'jpg';
    }

    const nomeBase = arquivo.name.replace(/\.[^.]+$/, '') || 'comprovante';
    return new File([blob], `${nomeBase}.${ext}`, {
        type: blob.type,
        lastModified: Date.now(),
    });
};

const ehArquivoHeic = (arquivo) => /\.(heic|heif)$/i.test(arquivo.name || '')
    || /^image\/hei[cf]$/i.test(arquivo.type || '');

document.querySelectorAll('input[type="file"][data-comprimir]').forEach((input) => {
    input.addEventListener('change', async () => {
        const arquivo = input.files && input.files[0];
        if (!arquivo) return;

        const statusEl = input.closest('[data-foto-campo]')?.querySelector('[data-status-foto]')
            || input.closest('form')?.querySelector('[data-status-foto]')
            || input.parentElement.querySelector('[data-status-foto]');
        const form = input.closest('form');
        const btnSubmit = form ? form.querySelector('button[type="submit"]') : null;

        const definirStatus = (mensagem, erro = false) => {
            if (!statusEl) return;
            statusEl.textContent = mensagem;
            statusEl.classList.toggle('text-danger-ink', erro);
            statusEl.classList.toggle('text-muted', !erro);
        };

        try {
            definirStatus('Preparando foto...');
            if (btnSubmit) btnSubmit.disabled = true;

            const otimizado = await comprimirImagem(arquivo);
            const dt = new DataTransfer();
            dt.items.add(otimizado);
            input.files = dt.files;

            definirStatus('✓ Foto anexada.');

            if (input.matches('[data-ia-comprovante]')) {
                input.dispatchEvent(new CustomEvent('comprovante-otimizado', {
                    bubbles: true,
                    detail: { arquivo: otimizado },
                }));
            }
        } catch {
            // Enviar o arquivo original só produziria erro no servidor (HEIC não é
            // decodificado pelo PHP): limpa a seleção e orienta o usuário.
            input.value = '';
            definirStatus(
                ehArquivoHeic(arquivo)
                    ? 'Não foi possível usar esta foto. Tire a foto novamente ou escolha uma imagem JPG ou PNG.'
                    : 'Não foi possível usar esta imagem. Escolha uma foto JPG ou PNG.',
                true
            );
        } finally {
            if (btnSubmit) btnSubmit.disabled = false;
        }
    });
});

/* Sobreposição de arrastar e soltar nos campos de upload */
(() => {
    const zonas = new Map();

    document.querySelectorAll('input[type="file"]').forEach((input) => {
        const zona = input.closest('[data-drop-zone]');
        if (!zona || zonas.has(zona)) return;

        const overlay = document.createElement('span');
        overlay.className = 'file-drop-overlay';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.innerHTML = '<strong>Solte o arquivo aqui</strong><span>Ele será anexado a este campo.</span>';
        zona.append(overlay);
        zona.classList.add('file-drop-zone');

        let profundidade = 0;
        const temArquivos = (evento) => Boolean(
            evento.dataTransfer
            && Array.from(evento.dataTransfer.types || []).includes('Files')
        );
        const esconder = () => {
            profundidade = 0;
            zona.classList.remove('is-dragging');
        };
        const anexar = (arquivos) => {
            if (!arquivos || arquivos.length === 0) return;

            try {
                const transferencia = new DataTransfer();
                Array.from(arquivos).forEach((arquivo) => transferencia.items.add(arquivo));
                input.files = transferencia.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            } catch {
                // Navegadores sem suporte a DataTransfer mantêm o fluxo normal
                // de escolha pelo clique no campo.
            }
        };

        zona.addEventListener('dragenter', (evento) => {
            if (!temArquivos(evento)) return;
            evento.preventDefault();
            profundidade += 1;
            zona.classList.add('is-dragging');
        });

        zona.addEventListener('dragover', (evento) => {
            if (!temArquivos(evento)) return;
            evento.preventDefault();
            evento.dataTransfer.dropEffect = 'copy';
            zona.classList.add('is-dragging');
        });

        zona.addEventListener('dragleave', () => {
            profundidade -= 1;
            if (profundidade <= 0) esconder();
        });

        zona.addEventListener('drop', (evento) => {
            evento.preventDefault();
            esconder();
            anexar(evento.dataTransfer ? evento.dataTransfer.files : null);
        });

        zonas.set(zona, input);
    });

    document.addEventListener('dragend', () => {
        zonas.forEach((_, zona) => zona.classList.remove('is-dragging'));
    });
})();

/* Seletor Câmera vs Galeria para Android nos campos de foto do comprovante.
   No iOS o <input type="file"> já abre o menu nativo com câmera e fototeca;
   no Android moderno o Chrome abre a galeria (Photo Picker) direto quando
   não há atributo capture. */
(() => {
    const ehAndroid = /Android/i.test(navigator.userAgent || '');
    const dialogoFoto = document.getElementById('dialogo-origem-foto');
    if (!ehAndroid || !dialogoFoto || typeof dialogoFoto.showModal !== 'function') {
        return;
    }

    const btnCamera = document.getElementById('origem-foto-camera');
    const btnGaleria = document.getElementById('origem-foto-galeria');
    const btnCancelar = document.getElementById('origem-foto-cancelar');
    if (!btnCamera || !btnGaleria || !btnCancelar) {
        return;
    }

    let inputAlvo = null;
    let liberandoInput = null;

    const restaurarInput = (input) => {
        if (!input) return;
        input.removeAttribute('capture');
        if (input.dataset.acceptOriginal) {
            input.setAttribute('accept', input.dataset.acceptOriginal);
        }
    };

    const fecharDialogo = () => {
        inputAlvo = null;
        if (dialogoFoto.open) {
            dialogoFoto.close();
        }
    };

    const abrirDialogo = (input) => {
        if (input.disabled) return;
        if (!input.dataset.acceptOriginal && input.hasAttribute('accept')) {
            input.dataset.acceptOriginal = input.getAttribute('accept') || '';
        }
        inputAlvo = input;
        dialogoFoto.showModal();
    };

    const acionarInput = (modoCamera) => {
        const alvo = inputAlvo;
        fecharDialogo();
        if (!alvo) return;

        if (modoCamera) {
            alvo.setAttribute('accept', 'image/*');
            alvo.setAttribute('capture', 'environment');
        } else {
            restaurarInput(alvo);
        }

        liberandoInput = alvo;
        try {
            alvo.click();
        } finally {
            liberandoInput = null;
        }
    };

    btnCamera.addEventListener('click', () => acionarInput(true));
    btnGaleria.addEventListener('click', () => acionarInput(false));
    btnCancelar.addEventListener('click', fecharDialogo);

    dialogoFoto.addEventListener('cancel', () => {
        inputAlvo = null;
    });

    dialogoFoto.addEventListener('click', (evento) => {
        if (evento.target === dialogoFoto) {
            fecharDialogo();
        }
    });

    document.querySelectorAll('input[type="file"][data-comprimir]').forEach((input) => {
        const label = input.closest('label');
        if (label) {
            label.addEventListener('click', (evento) => {
                if (evento.target === input) return;
                evento.preventDefault();
                abrirDialogo(input);
            });
        }

        input.addEventListener('click', (evento) => {
            if (liberandoInput === input) return;
            evento.preventDefault();
            abrirDialogo(input);
        });

        input.addEventListener('change', () => restaurarInput(input));
        input.addEventListener('cancel', () => restaurarInput(input));
    });
})();

/* Modal nativo <dialog> para visualizar comprovante */
const modal = document.getElementById('modal-comprovante');
const modalImg = document.getElementById('modal-imagem');
const modalTitulo = document.getElementById('modal-titulo');
const modalDownload = document.getElementById('modal-download');
const modalFechar = document.getElementById('modal-fechar');

if (modal && modalImg) {
    document.addEventListener('click', (e) => {
        const gatilho = e.target.closest('[data-comprovante-url]');
        if (!gatilho) return;

        e.preventDefault();
        const url = gatilho.getAttribute('data-comprovante-url');
        const titulo = gatilho.getAttribute('data-comprovante-titulo') || 'Comprovante de ponto';

        modalTitulo.textContent = titulo;
        modalImg.removeAttribute('src');
        modalImg.src = url;
        if (modalDownload) {
            modalDownload.href = `${url}&download=1`;
        }
        modal.showModal();
    });

    modal.addEventListener('close', () => {
        modalImg.removeAttribute('src');
    });

    if (modalFechar) {
        modalFechar.addEventListener('click', () => modal.close());
    }

    modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.close();
    });
}

/* Diálogo de confirmação reutilizável (substitui os confirm() do navegador)
   Uso: no <form> ou link, data-confirmar="mensagem" e, opcionalmente,
   data-confirmar-titulo, data-confirmar-acao e data-confirmar-tom (perigo|padrao). */
const dialogoConfirmacao = document.getElementById('dialogo-confirmacao');

if (dialogoConfirmacao) {
    const tituloConfirmacao = document.getElementById('confirmacao-titulo');
    const mensagemConfirmacao = document.getElementById('confirmacao-mensagem');
    const iconeConfirmacao = document.getElementById('confirmacao-icone');
    const btnCancelarConfirmacao = document.getElementById('confirmacao-cancelar');
    const btnAceitarConfirmacao = document.getElementById('confirmacao-aceitar');

    const tonsConfirmacao = {
        perigo: {
            icone: 'bg-red-500/15 text-red-300 ring-1 ring-inset ring-red-400/30',
            botao: 'bg-red-600 hover:bg-red-700 focus-visible:ring-red-500',
        },
        padrao: {
            icone: 'bg-teal-500/15 text-teal-300 ring-1 ring-inset ring-teal-400/30',
            botao: 'bg-teal-700 hover:bg-teal-800 focus-visible:ring-teal-600',
        },
    };

    const classeIconeConfirmacao = 'mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl';
    const classeBotaoConfirmacao = 'inline-flex w-full cursor-pointer items-center justify-center rounded-xl px-4 py-2.5 text-sm font-bold text-white shadow-xs transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-zinc-900 sm:w-auto';

    let acaoConfirmada = null;

    const fecharConfirmacao = () => {
        acaoConfirmada = null;
        dialogoConfirmacao.close();
    };

    const abrirConfirmacao = (gatilho, acao) => {
        const tom = tonsConfirmacao[gatilho.dataset.confirmarTom] || tonsConfirmacao.perigo;

        tituloConfirmacao.textContent = gatilho.dataset.confirmarTitulo || 'Confirmar ação';
        mensagemConfirmacao.textContent = gatilho.dataset.confirmar || '';
        btnAceitarConfirmacao.textContent = gatilho.dataset.confirmarAcao || 'Confirmar';
        iconeConfirmacao.className = `${classeIconeConfirmacao} ${tom.icone}`;
        btnAceitarConfirmacao.className = `${classeBotaoConfirmacao} ${tom.botao}`;

        acaoConfirmada = acao;
        dialogoConfirmacao.showModal();
    };

    btnCancelarConfirmacao.addEventListener('click', fecharConfirmacao);

    // Esc fecha o diálogo nativamente; zera a ação pendente.
    dialogoConfirmacao.addEventListener('cancel', () => {
        acaoConfirmada = null;
    });

    dialogoConfirmacao.addEventListener('click', (e) => {
        if (e.target === dialogoConfirmacao) fecharConfirmacao();
    });

    btnAceitarConfirmacao.addEventListener('click', () => {
        const acao = acaoConfirmada;
        fecharConfirmacao();
        if (typeof acao === 'function') acao();
    });

    const enviarFormularioConfirmado = (form) => {
        form.dataset.confirmacaoAceita = 'true';
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    };

    document.querySelectorAll('form[data-confirmar]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (form.dataset.confirmacaoAceita === 'true') {
                delete form.dataset.confirmacaoAceita;
                return;
            }

            e.preventDefault();
            abrirConfirmacao(form, () => enviarFormularioConfirmado(form));
        });
    });

    document.addEventListener('click', (e) => {
        const gatilho = e.target.closest('a[data-confirmar]');
        if (!gatilho) return;

        e.preventDefault();
        abrirConfirmacao(gatilho, () => {
            window.location.href = gatilho.href;
        });
    });
}

/* Simulador de confronto em /relatorios */
const painelConfronto = document.getElementById('painel-confronto');
if (painelConfronto) {
    const lerMinutos = (texto) => {
        const limpo = texto.trim();
        const m = limpo.match(/^([+-])?\s*(\d{1,4})(?::(\d{1,2}))?$/);
        if (!m) return null;
        const sinal = m[1] === '-' ? -1 : 1;
        const horas = parseInt(m[2], 10);
        const mins = m[3] ? parseInt(m[3], 10) : 0;
        if (mins >= 60) return null;
        return sinal * ((horas * 60) + mins);
    };

    const formatarMin = (min) => {
        const abs = Math.abs(min);
        const h = String(Math.floor(abs / 60)).padStart(2, '0');
        const m = String(abs % 60).padStart(2, '0');
        return `${h}h ${m}min`;
    };

    const classeBaseResultado = 'mt-2 block min-h-5 font-mono text-xs font-semibold tabular-nums';

    const atualizarComparacao = (inputEl, saidaEl, valorMeu) => {
        const valorEmpresa = lerMinutos(inputEl.value);
        if (inputEl.value.trim() === '') {
            saidaEl.textContent = '';
            saidaEl.className = `${classeBaseResultado} text-muted`;
            return;
        }
        if (valorEmpresa === null) {
            saidaEl.textContent = 'Formato inválido (use HH:MM, ex.: 160:00 ou -01:15)';
            saidaEl.className = `${classeBaseResultado} text-danger-ink`;
            return;
        }

        const dif = valorEmpresa - valorMeu;
        if (dif === 0) {
            saidaEl.textContent = '✓ Confere exatamente com o seu controle';
            saidaEl.className = `${classeBaseResultado} text-success-ink`;
        } else if (dif < 0) {
            saidaEl.textContent = `Divergência: empresa contou ${formatarMin(dif)} a menos que o seu registro`;
            saidaEl.className = `${classeBaseResultado} text-danger-ink`;
        } else {
            saidaEl.textContent = `Divergência: empresa contou ${formatarMin(dif)} a mais que o seu registro`;
            saidaEl.className = `${classeBaseResultado} text-success-ink`;
        }
    };

    const meuTrabalhado = parseInt(painelConfronto.dataset.trabalhado || '0', 10);
    const meuSaldo = parseInt(painelConfronto.dataset.saldo || '0', 10);

    const inTrab = document.getElementById('empresa-trabalhado');
    const resTrab = document.getElementById('res-trabalhado');
    const inSaldo = document.getElementById('empresa-saldo');
    const resSaldo = document.getElementById('res-saldo');

    if (inTrab && resTrab) {
        inTrab.addEventListener('input', () => atualizarComparacao(inTrab, resTrab, meuTrabalhado));
    }
    if (inSaldo && resSaldo) {
        inSaldo.addEventListener('input', () => atualizarComparacao(inSaldo, resSaldo, meuSaldo));
    }
}
