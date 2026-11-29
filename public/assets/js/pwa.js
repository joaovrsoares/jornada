/*
 * Registro do PWA e conteúdo de instalação por plataforma.
 * O service worker também é registrado nas telas de login/cadastro.
 */
(() => {
    const secao = document.getElementById('pwa-instalacao');
    const instaladoEl = document.getElementById('pwa-instalado');
    const naoInstaladoEl = document.getElementById('pwa-nao-instalado');
    const botao = document.getElementById('pwa-instalar');
    const descricao = document.getElementById('pwa-descricao');
    const tutorial = document.getElementById('pwa-tutorial');
    const tutorialTitulo = document.getElementById('pwa-tutorial-titulo');
    const tutorialDescricao = document.getElementById('pwa-tutorial-descricao');
    const tutorialPassos = document.getElementById('pwa-tutorial-passos');
    const guia = document.getElementById('pwa-guia');
    const status = document.getElementById('pwa-status');

    const estaInstalado = () =>
        window.matchMedia('(display-mode: standalone)').matches ||
        window.navigator.standalone === true;

    let eventoInstalacao = null;
    let modoInstalado = estaInstalado();

    if (modoInstalado) {
        document.documentElement.classList.add('pwa-standalone');
    }

    const ocultar = (elemento) => {
        if (!elemento) return;
        elemento.classList.add('hidden');
        elemento.style.display = 'none';
    };

    const exibir = (elemento, display = 'block') => {
        if (!elemento) return;
        elemento.classList.remove('hidden');
        elemento.style.display = display;
    };

    const detectarPlataforma = () => {
        const ua = navigator.userAgent || '';
        const toques = navigator.maxTouchPoints || 0;
        const mac = /Macintosh|Mac OS X/i.test(ua);
        const safari = /Safari/i.test(ua) && !/Chrome|CriOS|Chromium|Edg|OPR|Firefox|FxiOS/i.test(ua);

        if (/Android/i.test(ua)) return 'android';
        if (/iPhone|iPad|iPod/i.test(ua) || (mac && toques > 1)) return 'ios';
        if (/Windows/i.test(ua)) return 'windows';
        if (mac && toques <= 1) return safari ? 'macos-safari' : 'macos';
        if (/Linux/i.test(ua)) return 'linux';

        return 'desconhecido';
    };

    const plataforma = detectarPlataforma();

    const mostrarStatus = (texto) => {
        if (!status) return;
        status.textContent = texto;
        exibir(status);
    };

    const atualizarTutorial = (tipo) => {
        const ios = tipo === 'ios';

        if (tutorialTitulo) {
            tutorialTitulo.textContent = ios ? 'Adicionar à Tela de Início' : 'Adicionar ao Dock';
        }
        if (tutorialDescricao) {
            tutorialDescricao.textContent = ios
                ? 'Toque no ícone de Compartilhar e escolha Adicionar à Tela de Início.'
                : 'Clique no ícone de Compartilhar e escolha Adicionar ao Dock.';
        }
        if (tutorialPassos) {
            const passos = ios
                ? [
                    'Abra o menu de compartilhamento do navegador.',
                    'Escolha “Adicionar à Tela de Início”.',
                    'Confirme o nome e toque em “Adicionar”.',
                ]
                : [
                    'Abra o menu Compartilhar do navegador.',
                    'Escolha “Adicionar ao Dock”.',
                    'Confirme o nome e clique em “Adicionar”.',
                ];
            tutorialPassos.replaceChildren(...passos.map((texto) => {
                const item = document.createElement('li');
                item.textContent = texto;
                return item;
            }));
        }
    };

    const plataformaInstalavel = ['android', 'linux', 'macos', 'windows', 'desconhecido'].includes(plataforma);

    const aplicar = () => {
        if (!secao) return;

        modoInstalado = estaInstalado();

        if (modoInstalado) {
            document.documentElement.classList.add('pwa-standalone');
            exibir(instaladoEl, 'flex');
            ocultar(naoInstaladoEl);
            return;
        }

        ocultar(instaladoEl);
        exibir(naoInstaladoEl);

        if (plataforma === 'ios' || plataforma === 'macos-safari') {
            const ehIos = plataforma === 'ios';
            if (descricao) {
                descricao.textContent = ehIos
                    ? 'Adicione o Jornada à Tela de Início para abrir como aplicativo.'
                    : 'Adicione o Jornada ao Dock para abrir como aplicativo.';
            }
            atualizarTutorial(plataforma);
            ocultar(botao);
            exibir(tutorial);
            ocultar(guia);
            return;
        }

        if (plataforma === 'desconhecido') {
            if (descricao) {
                descricao.textContent = 'Siga as instruções abaixo para instalar o Jornada como aplicativo.';
            }
            exibir(botao, 'inline-flex');
            ocultar(tutorial);
            exibir(guia, 'grid');
            console.warn('[PWA] Plataforma não identificada. userAgent:', navigator.userAgent);
            return;
        }

        if (descricao) {
            descricao.textContent = 'Instale o Jornada como aplicativo para abrir mais rápido e ter acesso pela tela inicial.';
        }
        if (plataformaInstalavel) {
            exibir(botao, 'inline-flex');
        } else {
            ocultar(botao);
        }
        ocultar(tutorial);
        ocultar(guia);
    };

    aplicar();

    window.addEventListener('beforeinstallprompt', (evento) => {
        evento.preventDefault();
        eventoInstalacao = evento;

        if (plataforma !== 'ios' && plataforma !== 'macos-safari' && !modoInstalado) {
            exibir(botao, 'inline-flex');
            if (botao) botao.disabled = false;
        }
    });

    if (botao) {
        botao.addEventListener('click', async () => {
            if (!eventoInstalacao) {
                mostrarStatus('Use o menu do navegador para instalar o Jornada.');
                return;
            }

            botao.disabled = true;
            eventoInstalacao.prompt();

            try {
                const escolha = await eventoInstalacao.userChoice;

                if (escolha.outcome === 'accepted') {
                    mostrarStatus('Instalação iniciada. O Jornada vai aparecer junto com seus aplicativos.');
                } else {
                    mostrarStatus('Instalação cancelada. Você pode instalar depois pelo menu do navegador.');
                }
            } catch (erro) {
                mostrarStatus('Não foi possível abrir a instalação. Use o menu do navegador.');
            } finally {
                eventoInstalacao = null;
                botao.disabled = false;
            }
        });
    }

    window.addEventListener('appinstalled', () => {
        modoInstalado = true;
        aplicar();
        mostrarStatus('Jornada instalado com sucesso.');
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).catch((erro) => {
                console.warn('Service worker do Jornada não registrado:', erro);
            });
        }, { once: true });
    }
})();
