'use strict';

/*
 * Move o foco para o primeiro alerta da página (erro de formulário ou de
 * validação do servidor) para que leitores de tela o anunciem ao carregar.
 */
(() => {
    const alerta = document.querySelector('[role="alert"]');

    if (!alerta) {
        return;
    }

    alerta.setAttribute('tabindex', '-1');
    alerta.focus();
})();
