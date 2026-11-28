/*
 * Revisão da folha de ponto: adicionar/remover dias, loading e confirmação
 * de substituição. Sem framework.
 */
(() => {
    const tbody = document.querySelector('[data-linhas-dias]');
    const modelo = document.getElementById('modelo-dia-revisao');
    const botaoAdicionar = document.querySelector('[data-adicionar-dia]');

    if (tbody && modelo && botaoAdicionar) {
        botaoAdicionar.addEventListener('click', () => {
            const indice = Number(tbody.dataset.proximoIndice || '0');
            const html = modelo.innerHTML.replaceAll('__INDICE__', String(indice));
            tbody.insertAdjacentHTML('beforeend', html);
            tbody.dataset.proximoIndice = String(indice + 1);

            const ultimaLinha = tbody.lastElementChild;
            const primeiroCampo = ultimaLinha ? ultimaLinha.querySelector('input') : null;
            if (primeiroCampo) {
                primeiroCampo.focus();
            }
        });

        tbody.addEventListener('click', (evento) => {
            const botao = evento.target instanceof Element
                ? evento.target.closest('[data-remover-dia]')
                : null;

            if (!botao) {
                return;
            }

            const linha = botao.closest('tr[data-linha-dia]');
            if (linha) {
                linha.remove();
            }
        });
    }

    const formulario = document.getElementById('form-ia-revisao');

    if (formulario) {
        formulario.addEventListener('submit', (evento) => {
            const submitter = evento.submitter;
            const acao = submitter && submitter.hasAttribute('formaction')
                ? submitter.getAttribute('formaction')
                : formulario.getAttribute('action');

            if (!acao || !acao.endsWith('/ia/incluir')) {
                return;
            }

            const confirmacao = formulario.querySelector('input[name="confirmar_substituicao"]');

            if (confirmacao && !confirmacao.checked) {
                evento.preventDefault();
                confirmacao.focus();
                confirmacao.setCustomValidity('Confirme a substituição dos dias existentes para continuar.');
                confirmacao.reportValidity();

                if (!confirmacao.dataset.avisoInstalado) {
                    confirmacao.dataset.avisoInstalado = '1';
                    confirmacao.addEventListener('change', () => {
                        confirmacao.setCustomValidity('');
                    }, { once: true });
                }

                return;
            }

            const botao = submitter;
            if (botao) {
                botao.disabled = true;
                botao.textContent = 'Incluindo...';
            }
        });
    }

    const campoArquivo = document.querySelector('[data-ia-file]');
    const nomeArquivo = document.querySelector('[data-ia-file-nome]');

    if (campoArquivo && nomeArquivo) {
        campoArquivo.addEventListener('change', () => {
            const arquivo = campoArquivo.files && campoArquivo.files[0];
            nomeArquivo.textContent = arquivo ? arquivo.name : 'Escolher arquivo';
        });
    }

    const formularioUpload = document.querySelector('[data-ia-upload]');

    if (formularioUpload) {
        formularioUpload.addEventListener('submit', () => {
            const botao = formularioUpload.querySelector('button[type="submit"]');
            const texto = formularioUpload.querySelector('[data-ia-texto]');

            if (botao) {
                botao.disabled = true;
            }

            if (texto) {
                texto.textContent = 'Lendo folha...';
            }
        });
    }
})();
