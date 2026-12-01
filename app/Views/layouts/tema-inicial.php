<?php
/** @var string $tema */
$tema = \App\Services\Tema::normalizar($tema ?? null);
$nonceCsp = \App\Core\Security::nonce();
?>
<script nonce="<?= htmlspecialchars($nonceCsp, ENT_QUOTES, 'UTF-8') ?>">
(() => {
    const raiz = document.documentElement;
    const sistema = window.matchMedia('(prefers-color-scheme: dark)');
    let preferencia = <?= json_encode($tema) ?>;

    const aplicar = (valor) => {
        const escuro = valor === 'escuro' || (valor === 'sistema' && sistema.matches);
        raiz.classList.toggle('dark', escuro);
        raiz.dataset.tema = valor;
        raiz.style.colorScheme = escuro ? 'dark' : 'light';

        document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
            meta.setAttribute('content', escuro ? '#09090b' : '#f5f5f4');
        });
    };

    aplicar(preferencia);

    window.JornadaTema = {
        aplicar,
        sistema,
        get preferencia() {
            return preferencia;
        },
        definirPreferencia(valor) {
            preferencia = ['sistema', 'claro', 'escuro'].includes(valor) ? valor : 'sistema';
            aplicar(preferencia);
        },
    };
})();
</script>
