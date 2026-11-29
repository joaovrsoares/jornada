'use strict';

(() => {
    const tema = window.JornadaTema;
    if (!tema) {
        return;
    }

    const seguirSistema = () => {
        if (tema.preferencia === 'sistema') {
            tema.aplicar('sistema');
        }
    };

    if (typeof tema.sistema.addEventListener === 'function') {
        tema.sistema.addEventListener('change', seguirSistema);
    } else if (typeof tema.sistema.addListener === 'function') {
        tema.sistema.addListener(seguirSistema);
    }

    const opcoes = document.querySelectorAll('[data-tema-opcao]');
    opcoes.forEach((opcao) => {
        opcao.addEventListener('change', () => {
            if (opcao.checked) {
                tema.definirPreferencia(opcao.value);

                const formulario = opcao.closest('[data-tema-form]');
                if (formulario) {
                    formulario.requestSubmit();
                }
            }
        });
    });
})();
